<?php
/**
 * Transfers to fal in the background.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal\Shelf;

use Autonewshost\Fal\RelayError;
use Autonewshost\Maintenance\Module as Maintenance;
use Autonewshost\Newsroom\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Saving only marks the post as due; WP-Cron does the rest, so nothing here ever waits for fal.
 * The mark has a new value every time: a post saved while it is being transferred stays due.
 */
final class Queue {

	public const HOOK = 'anh_fal_shelf';

	private const DUE   = '_anh_fal_shelf_due';
	private const TRIES = '_anh_fal_shelf_tries';
	private const LOCK  = 'anh_fal_shelf';

	/**
	 * Seconds until the next attempt, by number of failed ones. After the last one nothing
	 * happens until the post is saved again or somebody asks for it.
	 */
	private const DELAYS = array( 60, 300, 1800, 7200, 43200 );

	/**
	 * Answers that stay the same however often one asks.
	 */
	private const FINAL = array( 400, 401, 402, 403, 404, 409, 413, 422 );

	/**
	 * Seconds after which a run leaves the rest to the next one, and after which its lock ends.
	 */
	private const BUDGET   = 50;
	private const LOCK_FOR = 900;

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_action( Maintenance::HOOK, array( self::class, 'look' ), 20, 0 );
	}

	/**
	 * Handlers by post type.
	 *
	 * @return array<string,class-string<Handler>>
	 */
	private static function handlers(): array {
		/**
		 * Filters what is kept at fal.
		 *
		 * @param array<string,class-string<Handler>> $handlers Post type => class.
		 */
		return (array) apply_filters(
			'anh_fal_shelf_handlers',
			array(
				PostTypes::NEWSROOM => Rooms::class,
				PostTypes::STAFF    => People::class,
			)
		);
	}

	/**
	 * Marks a post as due. Does nothing while the shelf is off.
	 *
	 * @param int $id Post.
	 */
	public static function add( int $id ): void {
		if ( Shelf::connection() ) {
			delete_post_meta( $id, self::TRIES );
			update_post_meta( $id, self::DUE, self::stamp( time() ) );
			self::schedule( time() );
		}
	}

	/**
	 * Whether a post waits for its transfer, without a failed attempt.
	 *
	 * @param int $id Post.
	 */
	public static function waits( int $id ): bool {
		return '' !== (string) get_post_meta( $id, self::DUE, true ) && ! (int) get_post_meta( $id, self::TRIES, true );
	}

	/**
	 * Once a day: looks whether something was changed or deleted at fal.
	 */
	public static function look(): void {
		$c = Shelf::connection();
		if ( ! $c ) {
			return;
		}
		$handlers = self::handlers();
		foreach ( Shelf::posts( array_keys( $handlers ) ) as $id ) {
			if ( in_array( $handlers[ get_post_type( $id ) ]::state( $id, $c ), array( Shelf::STORED, Shelf::CHANGED, Shelf::GONE ), true ) && '' === (string) get_post_meta( $id, self::DUE, true ) ) {
				self::add( $id );
			}
		}
	}

	/**
	 * Transfers what is due.
	 */
	public static function run(): void {
		Shelf::reset(); // Each run greets the server anew.
		$c = Shelf::connection();
		if ( ! $c ) {
			delete_post_meta_by_key( self::DUE );
			delete_post_meta_by_key( self::TRIES );
			return;
		}
		if ( ! self::lock() ) {
			self::schedule( time() + 60 );
			return;
		}
		// Should this run be cut off, the next one goes on.
		self::schedule( time() + self::LOCK_FOR );
		$end = time() + self::BUDGET;
		try {
			foreach ( self::due() as $id => $due ) {
				if ( time() < $due['at'] || time() >= $end ) {
					break;
				}
				self::transfer( $id, $c->id );
			}
		} finally {
			self::unlock();
		}
		wp_clear_scheduled_hook( self::HOOK );
		$due = self::due();
		if ( $due ) {
			self::schedule( max( time(), reset( $due )['at'] ) );
		}
	}

	/**
	 * Whether an error stays the same however often one tries.
	 *
	 * @param RelayError $e Error.
	 */
	public static function is_final( RelayError $e ): bool {
		return in_array( $e->status, self::FINAL, true );
	}

	/**
	 * Transfers one post.
	 *
	 * @param int    $id         Post.
	 * @param string $connection Connection id at the start of the run.
	 */
	private static function transfer( int $id, string $connection ): void {
		wp_cache_delete( $id, 'post_meta' ); // Another request may have changed it.
		clean_post_cache( $id );
		$c       = Shelf::connection();
		$stamp   = (string) get_post_meta( $id, self::DUE, true );
		$handler = self::handlers()[ get_post_type( $id ) ] ?? null;
		if ( '' === $stamp || ! $c || $c->id !== $connection ) {
			return;
		}
		if ( ! $handler ) {
			delete_post_meta( $id, self::DUE );
			return;
		}
		// Counted before, so that a post that breaks off every run is not tried for ever.
		$tries = (int) get_post_meta( $id, self::TRIES, true ) + 1;
		if ( $tries > count( self::DELAYS ) + 1 ) {
			delete_post_meta( $id, self::DUE, $stamp );
			$handler::failed( $id, $c, __( 'The transfer broke off several times.', 'autonewshost' ), 0 );
			return;
		}
		update_post_meta( $id, self::TRIES, $tries );
		try {
			$handler::process( $id, $c );
			if ( delete_post_meta( $id, self::DUE, $stamp ) ) {
				delete_post_meta( $id, self::TRIES );
			}
		} catch ( RelayError $e ) {
			$delay = self::is_final( $e ) ? 0 : ( self::DELAYS[ $tries - 1 ] ?? 0 );
			$again = $delay ? time() + $delay : 0;
			$handler::failed( $id, $c, $e->getMessage(), $again );
			// Only if it was not saved again in the meantime.
			if ( $again ) {
				update_post_meta( $id, self::DUE, self::stamp( $again ), $stamp );
			} else {
				delete_post_meta( $id, self::DUE, $stamp );
			}
		}
	}

	/**
	 * Posts that wait: those that are due, then the others by their time.
	 *
	 * @return array<int,array{at:int}> By post id.
	 */
	private static function due(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", self::DUE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- must not come from a cache.
		$due  = array();
		foreach ( (array) $rows as $row ) {
			$due[ (int) $row->post_id ] = array( 'at' => (int) $row->meta_value );
		}
		// Newsrooms first, because the pictures of their people go into their collection.
		// Whatever is due counts as equally old, so a studio saved a second earlier does not go before its newsroom.
		$now  = time();
		$rank = static fn( int $id ): array => array( max( $now, $due[ $id ]['at'] ), (int) ( PostTypes::NEWSROOM !== get_post_type( $id ) ), $id );
		uksort( $due, static fn( int $a, int $b ): int => $rank( $a ) <=> $rank( $b ) );
		return $due;
	}

	/**
	 * A new value of the mark.
	 *
	 * @param int $at When it is due.
	 */
	private static function stamp( int $at ): string {
		return $at . '-' . wp_generate_password( 12, false ); // Not a dot: "5.3e7…" would be read as a number.
	}

	/**
	 * Plans the next run, unless there is an earlier one.
	 *
	 * @param int $at When.
	 */
	private static function schedule( int $at ): void {
		$next = wp_next_scheduled( self::HOOK );
		if ( $next && $next <= $at ) {
			return;
		}
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( $at, self::HOOK );
	}

	/**
	 * Takes the lock of all transfers.
	 */
	public static function lock(): bool {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		return \WP_Upgrader::create_lock( self::LOCK, self::LOCK_FOR );
	}

	/**
	 * Gives the lock back.
	 */
	public static function unlock(): void {
		\WP_Upgrader::release_lock( self::LOCK );
	}
}
