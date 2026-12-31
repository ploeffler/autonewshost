<?php
/**
 * The editions: made, released or discarded.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsletter;

use Autonewshost\Data\Log;
use Autonewshost\Disclosure\Label;
use Autonewshost\Newsdesk\Lang\Target;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\StaffId;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * An edition is a post of the type `anh_newsletter` under its newsroom: a draft while it waits
 * or once it is discarded, published once released. Its name holds newsroom and week, so there
 * is never a second one. The AI notice is added here and there is no way to leave it out.
 *
 * Callers check the rights.
 */
final class Editions {

	public const POST_TYPE = 'anh_newsletter';

	public const WAITING   = 'waiting';
	public const RELEASED  = 'released';
	public const DISCARDED = 'discarded';

	/**
	 * Meta: state, data of the content, week.
	 */
	public const META_STATE = '_anh_newsletter_state';
	public const META_DATA  = '_anh_newsletter';
	public const META_WEEK  = '_anh_newsletter_week';

	/**
	 * Meta of the newsroom: the week that had too few stories.
	 */
	public const META_SKIPPED = 'anh_newsletter_skipped';

	/**
	 * Error code: the edition is not the one that was looked at, or does not wait any more.
	 */
	public const STALE = 'anh_newsletter_stale';

	private const LOCK = 'anh_newsletter_';

	/**
	 * Registers the post type. Released editions are public pages with addresses that need no
	 * rewrite rules; they are managed in the workspace only.
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Newsletter editions', 'autonewshost' ),
					'singular_name' => __( 'Newsletter edition', 'autonewshost' ),
				),
				'public'              => true,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false,
				'rewrite'             => false,
				'query_var'           => true,
				'supports'            => array( 'title', 'editor' ),
				'capability_type'     => 'page',
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Makes the edition that is due, if there is none for its week yet.
	 *
	 * @param int                     $newsroom Newsroom id.
	 * @param \DateTimeImmutable|null $now      Now; tests pass their own.
	 * @return int Id of the new edition, 0 if none was made.
	 */
	public static function make( int $newsroom, ?\DateTimeImmutable $now = null ): int {
		$settings = Settings::get( $newsroom );
		if ( ! $settings['enabled'] || ! Repository::find( $newsroom ) ) {
			return 0;
		}
		$slot = Week::slot( ( $now ?? new \DateTimeImmutable() )->setTimezone( wp_timezone() ), $settings['weekday'], $settings['time'] );
		$week = Week::key( $slot );
		if ( $slot->getTimestamp() < $settings['since'] || ( self::skipped( $newsroom )['week'] ?? '' ) === $week || self::of_week( $newsroom, $week ) ) {
			return 0;
		}
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! \WP_Upgrader::create_lock( self::LOCK . $newsroom, 300 ) ) {
			return 0;
		}
		try {
			return self::of_week( $newsroom, $week ) ? 0 : self::create( $newsroom, $slot );
		} finally {
			\WP_Upgrader::release_lock( self::LOCK . $newsroom );
		}
	}

	/**
	 * Writes the edition of a time, or notes that there is too little to tell.
	 *
	 * @param int                $newsroom Newsroom id.
	 * @param \DateTimeImmutable $slot     Time of the schedule.
	 */
	private static function create( int $newsroom, \DateTimeImmutable $slot ): int {
		$settings = Settings::get( $newsroom );
		$week     = Week::key( $slot );
		$from     = $slot->modify( '-7 days' );
		$events   = Content::events( $newsroom, $from, $slot, $settings['max_stories'] );
		if ( count( $events ) < $settings['min_stories'] ) {
			update_post_meta(
				$newsroom,
				self::META_SKIPPED,
				array(
					'week'    => $week,
					'stories' => count( $events ),
					'needed'  => $settings['min_stories'],
				)
			);
			return 0;
		}
		delete_post_meta( $newsroom, self::META_SKIPPED );
		$data                 = array(
			'language' => Settings::language( $newsroom ),
			'events'   => $events,
			'episodes' => Content::episodes( $newsroom, $from, $slot ),
		);
		list( $title, $body ) = self::write( $newsroom, $slot, $data );

		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => self::POST_TYPE,
					'post_status'  => 'draft',
					'post_parent'  => $newsroom,
					'post_name'    => 'newsletter-' . $newsroom . '-' . strtolower( $week ),
					'post_title'   => $title,
					'post_content' => $body,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		update_post_meta( $id, self::META_STATE, self::WAITING );
		update_post_meta( $id, self::META_WEEK, $week );
		update_post_meta( $id, self::META_DATA, $data + array( 'slot' => $slot->getTimestamp() ) );
		Log::add( 'newsroom', $newsroom, 'newsletter_made', 'system', 0, array( 'edition' => $id ) );

		$member = $settings['virtual'] ? self::virtual_approver( $newsroom ) : null;
		if ( $member ) {
			self::release( $id, $member );
		}
		return $id;
	}

	/**
	 * Title and body in the language of the edition.
	 *
	 * @param int                 $newsroom Newsroom id.
	 * @param \DateTimeImmutable  $slot     Time of the schedule.
	 * @param array<string,mixed> $data     language, events, episodes.
	 * @return array{0:string,1:string}
	 */
	private static function write( int $newsroom, \DateTimeImmutable $slot, array $data ): array {
		$locale   = Target::locales()[ $data['language'] ] ?? get_locale();
		$switched = determine_locale() !== $locale && switch_to_locale( $locale );
		try {
			return array(
				sprintf(
					/* translators: 1: name of the newsroom, 2: date. */
					__( '%1$s: the week up to %2$s', 'autonewshost' ),
					(string) Repository::find( $newsroom )?->name,
					wp_date( get_option( 'date_format' ), $slot->getTimestamp() )
				),
				Content::html( $data['events'], $data['episodes'] ),
			);
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * Releases a waiting edition: it becomes a public page and part of the feed. A story that
	 * cannot be told any more is taken out first, and the release has to be asked for again.
	 *
	 * @param int    $id      Edition.
	 * @param Actor  $actor   Who releases.
	 * @param string $version Version that was looked at, see data(); empty for none.
	 * @return true|\WP_Error
	 */
	public static function release( int $id, Actor $actor, string $version = '' ) {
		$post = self::waiting( $id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$newsroom = (int) $post->post_parent;
		if ( ! Matrix::allowed( $actor, Capabilities::MANAGE_NEWSLETTER, $newsroom ) || ( $actor->is_virtual() && ! Settings::get( $newsroom )['virtual'] ) ) {
			return new \WP_Error( 'anh_forbidden', __( 'You are not allowed to do this.', 'autonewshost' ) );
		}
		if ( '' !== $version && self::version( $post ) !== $version ) {
			return self::changed();
		}
		$data  = (array) get_post_meta( $id, self::META_DATA, true );
		$stand = array_values( array_filter( $data['events'], array( Content::class, 'stands' ) ) );
		if ( $stand !== $data['events'] ) {
			$needed = Settings::get( $newsroom )['min_stories'];
			if ( count( $stand ) < $needed ) {
				return new \WP_Error( self::STALE, __( 'Too few stories of this edition are still published. Discard it.', 'autonewshost' ) );
			}
			$data['events']       = $stand;
			list( $title, $body ) = self::write( $newsroom, ( new \DateTimeImmutable( '@' . $data['slot'] ) )->setTimezone( wp_timezone() ), $data );
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $id,
						'post_content' => $body,
					)
				)
			);
			update_post_meta( $id, self::META_DATA, $data );
			return self::changed();
		}
		update_post_meta( $id, self::META_STATE, self::RELEASED );
		wp_update_post(
			wp_slash(
				array(
					'ID'            => $id,
					'post_status'   => 'publish',
					'post_content'  => $post->post_content . self::notice( $data['language'], $actor->is_virtual() ),
					'post_date'     => current_time( 'mysql' ),
					'post_date_gmt' => current_time( 'mysql', true ),
					'edit_date'     => true,
				)
			)
		);
		Log::add( 'newsroom', $newsroom, 'newsletter_released', $actor->type, $actor->id, array( 'edition' => $id ) );
		/**
		 * An edition has been released. Newsletter plugins take it from output().
		 *
		 * @param int $id       Edition.
		 * @param int $newsroom Newsroom.
		 */
		do_action( 'anh_newsletter_released', $id, $newsroom );
		return true;
	}

	/**
	 * Discards a waiting edition. Its week gets no other one.
	 *
	 * @param int   $id    Edition.
	 * @param Actor $actor Who discards; a person.
	 * @return true|\WP_Error
	 */
	public static function discard( int $id, Actor $actor ) {
		$post = self::waiting( $id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$newsroom = (int) $post->post_parent;
		if ( $actor->is_virtual() || ! Matrix::allowed( $actor, Capabilities::MANAGE_NEWSLETTER, $newsroom ) ) {
			return new \WP_Error( 'anh_forbidden', __( 'You are not allowed to do this.', 'autonewshost' ) );
		}
		update_post_meta( $id, self::META_STATE, self::DISCARDED );
		Log::add( 'newsroom', $newsroom, 'newsletter_discarded', $actor->type, $actor->id, array( 'edition' => $id ) );
		return true;
	}

	/**
	 * A released edition as it goes out: the hand-over to newsletter plugins and the feed.
	 *
	 * @param int $id Edition.
	 * @return array{id:int,newsroom_id:int,week:string,subject:string,html:string,url:string}|null Null unless released.
	 */
	public static function output( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		return array(
			'id'          => $id,
			'newsroom_id' => (int) $post->post_parent,
			'week'        => (string) get_post_meta( $id, self::META_WEEK, true ),
			'subject'     => $post->post_title,
			'html'        => $post->post_content,
			'url'         => (string) get_permalink( $post ),
		);
	}

	/**
	 * The newest editions of a newsroom.
	 *
	 * @param int    $newsroom Newsroom id.
	 * @param int    $most     Most editions.
	 * @param string $status   Post status, or "any".
	 * @return \WP_Post[]
	 */
	public static function recent( int $newsroom, int $most = 5, string $status = 'any' ): array {
		return get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'any' === $status ? array( 'publish', 'draft' ) : $status,
				'post_parent' => $newsroom,
				'numberposts' => $most,
				'orderby'     => 'ID',
				'order'       => 'DESC',
			)
		);
	}

	/**
	 * One edition for the workspace. The content of a waiting one is shown as it would go out.
	 *
	 * @param \WP_Post $post Edition.
	 * @return array{id:int,week:string,title:string,state:string,html:string,version:string,url:string}
	 */
	public static function data( \WP_Post $post ): array {
		$state = (string) get_post_meta( $post->ID, self::META_STATE, true );
		$data  = (array) get_post_meta( $post->ID, self::META_DATA, true );
		return array(
			'id'      => (int) $post->ID,
			'week'    => (string) get_post_meta( $post->ID, self::META_WEEK, true ),
			'title'   => $post->post_title,
			'state'   => $state,
			'html'    => $post->post_content . ( self::RELEASED === $state ? '' : self::notice( (string) ( $data['language'] ?? '' ), false ) ),
			'version' => self::version( $post ),
			'url'     => self::RELEASED === $state && 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
		);
	}

	/**
	 * Note about a week that had too few stories.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return array{week:string,stories:int,needed:int}|null
	 */
	public static function skipped( int $newsroom ): ?array {
		$value = get_post_meta( $newsroom, self::META_SKIPPED, true );
		return is_array( $value ) ? $value : null;
	}

	/**
	 * Action `deleted_post`: editions nobody has released go with their newsroom. Released ones
	 * are published pages and stay.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post.
	 */
	public static function newsroom_deleted( $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || \Autonewshost\Newsroom\PostTypes::NEWSROOM !== $post->post_type ) {
			return;
		}
		foreach ( self::recent( (int) $post_id, -1, 'draft' ) as $edition ) {
			wp_delete_post( $edition->ID, true );
		}
	}

	/**
	 * The member of the team that releases when the newsroom lets virtual staff do it.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	private static function virtual_approver( int $newsroom ): ?Actor {
		foreach ( array( Roles::EDITOR_IN_CHIEF, Roles::EDITOR ) as $role ) {
			$member = Repository::staff( $newsroom, $role )[0] ?? null;
			if ( $member ) {
				try {
					$actor = Actor::acting_as( new StaffId( $member->id ) );
				} catch ( \RuntimeException $error ) {
					return null;
				}
				Actor::reset();
				return $actor;
			}
		}
		return null;
	}

	/**
	 * Whether there is an edition for a week.
	 *
	 * @param int    $newsroom Newsroom id.
	 * @param string $week     See Week::key().
	 */
	private static function of_week( int $newsroom, string $week ): bool {
		return (bool) get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => array( 'publish', 'draft', 'trash', 'private', 'pending', 'future' ),
				'post_parent' => $newsroom,
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => self::META_WEEK, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => $week, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
	}

	/**
	 * A waiting edition.
	 *
	 * @param int $id Edition.
	 * @return \WP_Post|\WP_Error
	 */
	private static function waiting( int $id ) {
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return new \WP_Error( 'anh_not_found', __( 'Not found.', 'autonewshost' ) );
		}
		if ( self::WAITING !== get_post_meta( $id, self::META_STATE, true ) ) {
			return new \WP_Error( self::STALE, __( 'This edition does not wait any more.', 'autonewshost' ) );
		}
		return $post;
	}

	/**
	 * Error for an edition that is not the one that was looked at.
	 */
	private static function changed(): \WP_Error {
		return new \WP_Error( self::STALE, __( 'The edition has changed. Please read it again and then release it.', 'autonewshost' ) );
	}

	/**
	 * Version of the content of an edition.
	 *
	 * @param \WP_Post $post Edition.
	 */
	private static function version( \WP_Post $post ): string {
		return md5( $post->post_content );
	}

	/**
	 * The AI notice.
	 *
	 * @param string $language Language of the edition.
	 * @param bool   $auto     Whether no person released it.
	 */
	private static function notice( string $language, bool $auto ): string {
		$label = Label::for(
			Label::KIND_POST,
			array(
				'language'      => $language,
				'auto_approved' => $auto,
			)
		);
		return '<p><em>' . esc_html( $label['description'] ) . "</em></p>\n";
	}
}
