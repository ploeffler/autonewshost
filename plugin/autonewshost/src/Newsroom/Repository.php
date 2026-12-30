<?php
/**
 * Reads and writes newsrooms and their staff.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Show\PostType as ShowPostType;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Data access. Callers check capability and nonce before writing.
 */
final class Repository {

	public const META_KEY      = 'anh_key';
	public const META_RESSORTS = 'anh_ressorts';
	public const META_LANGUAGE = 'anh_language';
	public const META_STYLE    = 'anh_style';
	public const META_ROLE     = 'anh_role';
	public const META_VOICE    = 'anh_voice';
	public const META_IMAGES   = 'anh_images';
	public const META_DUTIES   = 'anh_duties';
	public const META_ACTIVE   = 'anh_active';

	/**
	 * Expression and movement of a presenter in videos of an avatar service, in English.
	 */
	public const META_MOTION = 'anh_motion_prompt';

	/**
	 * Highest number of characters of it.
	 */
	public const MAX_MOTION = 600;

	/**
	 * Fields of the station style and the orientation, with their highest number of characters.
	 *
	 * Topics are one per line. `knowledge` is empty or one of KNOWLEDGE. `tone_confirmed` is "1"
	 * once the profile has been saved with its tone: one stored before version 1.2 had no
	 * effect and must not change running shows by itself.
	 */
	public const STYLE_FIELDS = array(
		'station_name'   => 200,
		'tone'           => 300,
		'greeting'       => 300,
		'sign_off'       => 300,
		'audience'       => 300,
		'region'         => 200,
		'topics_first'   => 1000,
		'topics_never'   => 1000,
		'knowledge'      => 10,
		'tone_confirmed' => 1,
	);

	/**
	 * How much the audience knows about the topics.
	 */
	public const KNOWLEDGE = array( 'little', 'medium', 'much' );

	/**
	 * All newsrooms, ordered by name.
	 *
	 * @return Newsroom[]
	 */
	public static function all(): array {
		$posts = get_posts(
			array(
				'post_type'   => PostTypes::NEWSROOM,
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		return array_map( array( self::class, 'to_newsroom' ), $posts );
	}

	/**
	 * One newsroom by post id or stable key.
	 *
	 * @param int|string $id Post id or key such as "allgemein".
	 */
	public static function find( int|string $id ): ?Newsroom {
		if ( is_int( $id ) ) {
			$post = get_post( $id );
		} else {
			$posts = get_posts(
				array(
					'post_type'   => PostTypes::NEWSROOM,
					'post_status' => 'publish',
					'numberposts' => 1,
					'meta_key'    => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'  => $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);
			$post  = $posts[0] ?? null;
		}
		if ( ! $post || PostTypes::NEWSROOM !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		return self::to_newsroom( $post );
	}

	/**
	 * Staff of a newsroom, oldest first.
	 *
	 * @param int         $newsroom_id Newsroom post id.
	 * @param string|null $role        Only this role; null for all.
	 * @param bool        $active_only Leave out deactivated members (the default for selections).
	 * @return StaffMember[]
	 */
	public static function staff( int $newsroom_id, ?string $role = null, bool $active_only = true ): array {
		if ( $newsroom_id <= 0 ) {
			return array();
		}
		$posts  = get_posts(
			array(
				'post_type'   => PostTypes::STAFF,
				'post_status' => 'publish',
				'post_parent' => $newsroom_id,
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		$result = array();
		foreach ( $posts as $post ) {
			$member = self::to_staff( $post );
			if ( ( null !== $role && $member->role !== $role ) || ( $active_only && ! $member->active ) ) {
				continue;
			}
			$result[] = $member;
		}
		return $result;
	}

	/**
	 * One staff member, active or not.
	 *
	 * @param int $id Staff post id.
	 */
	public static function member( int $id ): ?StaffMember {
		$post = get_post( $id );
		if ( ! $post || PostTypes::STAFF !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		return self::to_staff( $post );
	}

	/**
	 * Creates a newsroom, or updates it when `id` is given. Missing fields of an
	 * update stay as they are.
	 *
	 * @param array<string,mixed> $data id, key, name, description, ressorts, language, style.
	 * @return int Post id, 0 on failure.
	 */
	public static function save_newsroom( array $data ): int {
		$id = self::save_post( PostTypes::NEWSROOM, $data, 'description', 0 );
		if ( ! $id ) {
			return 0;
		}
		if ( isset( $data['key'] ) ) {
			self::set_meta( $id, self::META_KEY, sanitize_key( (string) $data['key'] ) );
		}
		if ( isset( $data['ressorts'] ) ) {
			self::set_meta( $id, self::META_RESSORTS, self::text_list( $data['ressorts'] ) );
		}
		if ( isset( $data['language'] ) ) {
			self::set_meta( $id, self::META_LANGUAGE, sanitize_key( (string) $data['language'] ) );
		}
		if ( isset( $data['style'] ) ) {
			// A field that is left out stays.
			$stored = (array) get_post_meta( $id, self::META_STYLE, true );
			$style  = array();
			foreach ( self::STYLE_FIELDS as $field => $limit ) {
				$style[ $field ] = isset( $data['style'][ $field ] )
					? self::style_value( $field, $data['style'][ $field ], $limit )
					: (string) ( $stored[ $field ] ?? '' );
			}
			if ( ! isset( $data['style']['tone_confirmed'] ) && ( $stored['tone'] ?? '' ) !== $style['tone'] ) {
				$style['tone_confirmed'] = ''; // From a file of an older version.
			}
			self::set_meta( $id, self::META_STYLE, $style );
		}
		return $id;
	}

	/**
	 * One field of the style as it is stored.
	 *
	 * @param string $field Field.
	 * @param mixed  $value Raw value.
	 * @param int    $limit Highest number of characters.
	 */
	private static function style_value( string $field, mixed $value, int $limit ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		switch ( $field ) {
			case 'knowledge':
				return in_array( $value, self::KNOWLEDGE, true ) ? $value : '';
			case 'tone_confirmed':
				return $value ? '1' : '';
			case 'topics_first':
			case 'topics_never':
				$value = implode( "\n", self::text_list( preg_split( '/\R/', $value ) ) );
				break;
			default:
				$value = sanitize_text_field( $value );
		}
		return trim( mb_substr( $value, 0, $limit ) );
	}

	/**
	 * Shows of a newsroom, deactivated ones included.
	 *
	 * @param int $id Newsroom id.
	 * @return int[]
	 */
	public static function shows( int $id ): array {
		$shows = get_posts(
			array(
				'post_type'   => ShowPostType::NAME,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		return array_values( array_filter( $shows, static fn( int $show ): bool => (int) ( Template::get( $show )['newsroom_id'] ?? 0 ) === $id ) );
	}

	/**
	 * Deletes a newsroom with its virtual staff. Its sources go to the default newsroom first.
	 * The service account stays, because it is the author of finished episodes.
	 *
	 * @param int $id Newsroom id.
	 * @return bool False for the default newsroom, one that still has shows, or an unknown id.
	 */
	public static function delete_newsroom( int $id ): bool {
		if ( PostTypes::NEWSROOM !== get_post_type( $id ) || Seeder::DEFAULT_KEY === get_post_meta( $id, self::META_KEY, true ) || self::shows( $id ) ) {
			return false;
		}
		if ( Feeds::ready() && Feeds::sources_of( $id ) ) {
			$default = Feeds::default_newsroom();
			if ( ! $default || $default === $id ) {
				return false;
			}
			Feeds::move_all( $id, $default );
		}
		foreach ( self::staff( $id, null, false ) as $member ) {
			wp_delete_post( $member->id, true );
		}
		return (bool) wp_delete_post( $id, true );
	}

	/**
	 * Creates a staff member, or updates it when `id` is given. A new member
	 * needs an existing newsroom and a known role and is active.
	 *
	 * @param array<string,mixed> $data id, newsroom_id, name, role, biography, voice, images, duties, active.
	 * @return int Post id, 0 on failure.
	 */
	public static function save_staff( array $data ): int {
		$is_new   = empty( $data['id'] );
		$newsroom = (int) ( $data['newsroom_id'] ?? 0 );
		if ( ( $is_new || isset( $data['newsroom_id'] ) ) && ! self::find( $newsroom ) ) {
			return 0;
		}
		if ( ( $is_new || isset( $data['role'] ) ) && ! Roles::exists( (string) ( $data['role'] ?? '' ) ) ) {
			return 0;
		}
		$id = self::save_post( PostTypes::STAFF, $data, 'biography', $newsroom );
		if ( ! $id ) {
			return 0;
		}
		if ( isset( $data['role'] ) ) {
			self::set_meta( $id, self::META_ROLE, (string) $data['role'] );
		}
		if ( isset( $data['voice'] ) ) {
			self::set_meta( $id, self::META_VOICE, sanitize_text_field( (string) $data['voice'] ) );
		}
		if ( isset( $data['images'] ) ) {
			self::set_meta( $id, self::META_IMAGES, array_values( array_filter( array_map( 'absint', (array) $data['images'] ) ) ) );
		}
		if ( isset( $data['duties'] ) ) {
			self::set_meta( $id, self::META_DUTIES, self::text_list( $data['duties'] ) );
		}
		if ( $is_new || isset( $data['active'] ) ) {
			self::set_meta( $id, self::META_ACTIVE, ( $data['active'] ?? true ) ? '1' : '0' );
		}
		return $id;
	}

	/**
	 * Expression and movement of a presenter in videos; empty for the general sentences of
	 * Render\Avatar\Motion.
	 *
	 * @param int $id Staff post id.
	 */
	public static function motion_prompt( int $id ): string {
		return $id > 0 ? (string) get_post_meta( $id, self::META_MOTION, true ) : '';
	}

	/**
	 * Stores expression and movement.
	 *
	 * @param int    $id     Staff post id.
	 * @param string $prompt English text.
	 */
	public static function save_motion_prompt( int $id, string $prompt ): void {
		self::set_meta( $id, self::META_MOTION, trim( mb_substr( sanitize_text_field( $prompt ), 0, self::MAX_MOTION ) ) );
	}

	/**
	 * Activates or deactivates a staff member. Nothing is deleted.
	 *
	 * @param int  $id     Staff post id.
	 * @param bool $active New state.
	 */
	public static function set_active( int $id, bool $active ): bool {
		if ( ! self::member( $id ) ) {
			return false;
		}
		self::set_meta( $id, self::META_ACTIVE, $active ? '1' : '0' );
		return true;
	}

	/**
	 * Inserts or updates the post behind a newsroom or staff member.
	 *
	 * @param string              $type        Post type.
	 * @param array<string,mixed> $data        Input.
	 * @param string              $content_key Input key stored as post content.
	 * @param int                 $post_parent Newsroom id for staff, else 0.
	 * @return int Post id, 0 on failure.
	 */
	private static function save_post( string $type, array $data, string $content_key, int $post_parent ): int {
		$id   = (int) ( $data['id'] ?? 0 );
		$post = array();
		if ( isset( $data['name'] ) ) {
			$post['post_title'] = sanitize_text_field( (string) $data['name'] );
			if ( '' === $post['post_title'] ) {
				return 0;
			}
		}
		if ( isset( $data[ $content_key ] ) ) {
			$post['post_content'] = sanitize_textarea_field( (string) $data[ $content_key ] );
		}
		if ( $post_parent ) {
			$post['post_parent'] = $post_parent;
		}
		if ( $id ) {
			if ( get_post_type( $id ) !== $type ) {
				return 0;
			}
			$result = $post ? wp_update_post( wp_slash( array( 'ID' => $id ) + $post ) ) : $id;
		} else {
			if ( empty( $post['post_title'] ) ) {
				return 0;
			}
			$result = wp_insert_post(
				wp_slash(
					$post + array(
						'post_type'   => $type,
						'post_status' => 'publish',
					)
				)
			);
		}
		return is_wp_error( $result ) ? 0 : (int) $result;
	}

	/**
	 * Stores post meta; update_post_meta() expects slashed values.
	 *
	 * @param int    $id    Post id.
	 * @param string $key   Meta key.
	 * @param mixed  $value Sanitised value.
	 */
	private static function set_meta( int $id, string $key, mixed $value ): void {
		update_post_meta( $id, $key, wp_slash( $value ) );
	}

	/**
	 * Sanitised list of non-empty, unique strings.
	 *
	 * @param mixed $values Raw list.
	 * @return string[]
	 */
	private static function text_list( mixed $values ): array {
		$values = array_map( static fn( $v ): string => sanitize_text_field( (string) $v ), (array) $values );
		return array_values( array_unique( array_filter( $values, static fn( string $v ): bool => '' !== $v ) ) );
	}

	/**
	 * Post to value object.
	 *
	 * @param \WP_Post $post Post of type `anh_newsroom`.
	 */
	private static function to_newsroom( $post ): Newsroom {
		$id    = (int) $post->ID;
		$style = get_post_meta( $id, self::META_STYLE, true );
		$list  = get_post_meta( $id, self::META_RESSORTS, true );
		return new Newsroom(
			$id,
			(string) get_post_meta( $id, self::META_KEY, true ),
			(string) $post->post_title,
			(string) $post->post_content,
			is_array( $list ) ? $list : array(),
			(string) get_post_meta( $id, self::META_LANGUAGE, true ),
			array_merge( array_fill_keys( array_keys( self::STYLE_FIELDS ), '' ), is_array( $style ) ? $style : array() )
		);
	}

	/**
	 * Post to value object.
	 *
	 * @param \WP_Post $post Post of type `anh_staff`.
	 */
	private static function to_staff( $post ): StaffMember {
		$id     = (int) $post->ID;
		$images = get_post_meta( $id, self::META_IMAGES, true );
		$duties = get_post_meta( $id, self::META_DUTIES, true );
		return new StaffMember(
			$id,
			(int) $post->post_parent,
			(string) $post->post_title,
			(string) get_post_meta( $id, self::META_ROLE, true ),
			(string) $post->post_content,
			(string) get_post_meta( $id, self::META_VOICE, true ),
			is_array( $images ) ? array_map( 'intval', $images ) : array(),
			is_array( $duties ) ? $duties : array(),
			'1' === (string) get_post_meta( $id, self::META_ACTIVE, true )
		);
	}
}
