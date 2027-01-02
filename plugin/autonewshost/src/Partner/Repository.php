<?php
/**
 * Reads and writes the partners of a newsroom and the sources that belong to them.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Partner;

use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsdesk\Sources\SourcePostType;
use Autonewshost\Newsroom\Repository as Newsroom;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * A partner is a post of its own, so that a newsroom may add, change and switch off partners without
 * a table of its own. A source (a feed) names the partner it comes from, and the other way round.
 *
 * Data access. Callers check capability and nonce before writing.
 */
final class Repository {

	/**
	 * Post type of a partner.
	 */
	public const POST_TYPE = 'anh_partner';

	/**
	 * Newsroom the partner belongs to.
	 */
	public const META_NEWSROOM = '_anh_partner_newsroom';

	/**
	 * Meta keys of the fields of Partner::defaults().
	 */
	public const META_SITE         = '_anh_partner_site';
	public const META_CONTACT      = '_anh_partner_contact';
	public const META_USE          = '_anh_partner_use';
	public const META_NOTE         = '_anh_partner_note';
	public const META_ACTIVE       = '_anh_partner_active';
	public const META_CONFIRMS     = '_anh_partner_confirms';
	public const META_IMAGES       = '_anh_partner_images';
	public const META_IMAGE_CREDIT = '_anh_partner_image_credit';
	public const META_UNTIL        = '_anh_partner_until';

	/**
	 * On a source post: the partner the source comes from.
	 */
	public const META_SOURCE = '_anh_partner';

	/**
	 * Registers the post type. Partners are made in the workspace of the newsroom, not in the
	 * backend, so the type has no screen of its own and no route of WordPress.
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Partners', 'autonewshost' ),
					'singular_name' => __( 'Partner', 'autonewshost' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * All partners of a newsroom, by name.
	 *
	 * @param int  $newsroom_id Newsroom post id.
	 * @param bool $active_only Leave out switched-off partners.
	 * @return array<int,array<string,mixed>> Partner id => partner.
	 */
	public static function all( int $newsroom_id, bool $active_only = false ): array {
		if ( $newsroom_id <= 0 ) {
			return array();
		}
		$posts    = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- one lookup of our own marker.
					array(
						'key'   => self::META_NEWSROOM,
						'value' => $newsroom_id,
					),
				),
			)
		);
		$partners = array();
		foreach ( $posts as $post ) {
			$partner = self::of( $post );
			if ( ! $active_only || $partner['active'] ) {
				$partners[ (int) $post->ID ] = $partner;
			}
		}
		return $partners;
	}

	/**
	 * One partner, null when there is none of that id.
	 *
	 * @param int $id Partner post id.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		$post = $id > 0 ? get_post( $id ) : null;
		return $post && self::POST_TYPE === $post->post_type ? self::of( $post ) : null;
	}

	/**
	 * Creates or changes a partner and hands back its id.
	 *
	 * @param array<string,mixed> $data Fields, raw.
	 * @return int|\WP_Error
	 */
	public static function save( array $data ) {
		$partner = Partner::clean( $data );
		$id      = (int) $partner['id'];
		$room    = $id > 0 ? (int) get_post_meta( $id, self::META_NEWSROOM, true ) : (int) $partner['newsroom_id'];

		if ( $id > 0 && ! self::get( $id ) ) {
			return new \WP_Error( 'anh_partner_missing', __( 'This partner does not exist.', 'autonewshost' ) );
		}
		if ( $id <= 0 ) {
			if ( $room <= 0 || ! Newsroom::find( $room ) ) {
				return new \WP_Error( 'anh_partner_newsroom', __( 'This newsroom does not exist.', 'autonewshost' ) );
			}
		}
		if ( '' === $partner['name'] ) {
			return new \WP_Error( 'anh_partner_name', __( 'A partner needs a name.', 'autonewshost' ) );
		}

		$post = array(
			'post_type'   => self::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => $partner['name'],
		);
		if ( $id > 0 ) {
			$post['ID'] = $id;
			$saved      = wp_update_post( $post, true );
		} else {
			$saved = wp_insert_post( $post, true );
		}
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$id = (int) $saved;

		update_post_meta( $id, self::META_NEWSROOM, $room );
		update_post_meta( $id, self::META_SITE, $partner['site'] );
		update_post_meta( $id, self::META_CONTACT, $partner['contact'] );
		update_post_meta( $id, self::META_USE, $partner['use'] );
		update_post_meta( $id, self::META_NOTE, $partner['note'] );
		update_post_meta( $id, self::META_ACTIVE, $partner['active'] ? 1 : 0 );
		update_post_meta( $id, self::META_CONFIRMS, $partner['confirms'] ? 1 : 0 );
		update_post_meta( $id, self::META_IMAGES, $partner['images'] ? 1 : 0 );
		update_post_meta( $id, self::META_IMAGE_CREDIT, $partner['image_credit'] );
		update_post_meta( $id, self::META_UNTIL, (int) $partner['agreement_until'] );

		return $id;
	}

	/**
	 * Switches a partner on or off. A switched-off partner is only linked.
	 *
	 * @param int  $id     Partner post id.
	 * @param bool $active Whether the newsroom may use its texts.
	 * @return true|\WP_Error
	 */
	public static function set_active( int $id, bool $active ) {
		if ( ! self::get( $id ) ) {
			return new \WP_Error( 'anh_partner_missing', __( 'This partner does not exist.', 'autonewshost' ) );
		}
		update_post_meta( $id, self::META_ACTIVE, $active ? 1 : 0 );
		return true;
	}

	/**
	 * The partner a source comes from, null when the source belongs to no partner.
	 *
	 * @param int $source_id Source post id.
	 * @return array<string,mixed>|null
	 */
	public static function of_source( int $source_id ): ?array {
		if ( $source_id <= 0 ) {
			return null;
		}
		return self::get( (int) get_post_meta( $source_id, self::META_SOURCE, true ) );
	}

	/**
	 * The sources that belong to a partner.
	 *
	 * @param int $partner_id Partner post id.
	 * @return int[] Source post ids.
	 */
	public static function sources_of( int $partner_id ): array {
		if ( $partner_id <= 0 ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'   => SourcePostType::NAME,
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- one lookup of our own marker.
					array(
						'key'   => self::META_SOURCE,
						'value' => $partner_id,
					),
				),
			)
		);
		return array_map( 'intval', $posts );
	}

	/**
	 * Sets which sources of the newsroom come from a partner. A source of another newsroom is
	 * refused: the texts of a partner never cross the border of a newsroom (issue #635).
	 *
	 * @param int   $partner_id Partner post id.
	 * @param int[] $source_ids Source post ids, raw.
	 * @return int[]|\WP_Error The sources that now belong to the partner.
	 */
	public static function assign_sources( int $partner_id, array $source_ids ) {
		$partner = self::get( $partner_id );
		if ( ! $partner ) {
			return new \WP_Error( 'anh_partner_missing', __( 'This partner does not exist.', 'autonewshost' ) );
		}
		$room   = (int) $partner['newsroom_id'];
		$wanted = array();
		foreach ( $source_ids as $source_id ) {
			$source_id = absint( $source_id );
			$source    = $source_id > 0 ? get_post( $source_id ) : null;
			if ( ! $source || SourcePostType::NAME !== $source->post_type ) {
				return new \WP_Error( 'anh_partner_source', __( 'This source does not exist.', 'autonewshost' ) );
			}
			if ( Feeds::newsroom_of( $source_id ) !== $room ) {
				return new \WP_Error( 'anh_partner_source_newsroom', __( 'This source belongs to another newsroom.', 'autonewshost' ) );
			}
			$wanted[] = $source_id;
		}
		foreach ( self::sources_of( $partner_id ) as $source_id ) {
			if ( ! in_array( $source_id, $wanted, true ) ) {
				delete_post_meta( $source_id, self::META_SOURCE );
			}
		}
		foreach ( $wanted as $source_id ) {
			update_post_meta( $source_id, self::META_SOURCE, $partner_id );
		}
		return $wanted;
	}

	/**
	 * Whether the actor may change the partners of a newsroom.
	 *
	 * @param \Autonewshost\Newsroom\Actor $actor   Who asks.
	 * @param int                          $newsroom Newsroom post id.
	 */
	public static function may_manage( $actor, int $newsroom ): bool {
		return \Autonewshost\Roles\Matrix::allowed( $actor, Capabilities::MANAGE_STAFF, $newsroom );
	}

	/**
	 * A partner as the pages get it.
	 *
	 * @param \WP_Post $post Post of type anh_partner.
	 * @return array<string,mixed>
	 */
	private static function of( \WP_Post $post ): array {
		$id = (int) $post->ID;
		return Partner::clean(
			array(
				'id'              => $id,
				'newsroom_id'     => (int) get_post_meta( $id, self::META_NEWSROOM, true ),
				'name'            => $post->post_title,
				'site'            => (string) get_post_meta( $id, self::META_SITE, true ),
				'contact'         => (string) get_post_meta( $id, self::META_CONTACT, true ),
				'use'             => (string) get_post_meta( $id, self::META_USE, true ),
				'note'            => (string) get_post_meta( $id, self::META_NOTE, true ),
				'active'          => (bool) get_post_meta( $id, self::META_ACTIVE, true ),
				'confirms'        => (bool) get_post_meta( $id, self::META_CONFIRMS, true ),
				'images'          => (bool) get_post_meta( $id, self::META_IMAGES, true ),
				'image_credit'    => (string) get_post_meta( $id, self::META_IMAGE_CREDIT, true ),
				'agreement_until' => (int) get_post_meta( $id, self::META_UNTIL, true ),
			)
		);
	}
}
