<?php
/**
 * Translates Cross-Source Fact Check actions into Autonewshost actions.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Other components listen to anh_* only.
 */
final class Bridge {

	/**
	 * Events announced in this request, as "id:checked:modified".
	 *
	 * @var array<string,bool>
	 */
	private static array $announced = array();

	/**
	 * Hooks the Factchecker actions. Runs after Factchecker's own handlers, so a new post already exists.
	 */
	public static function register(): void {
		add_action( 'factchecker_event_published', array( self::class, 'on_public' ), 20, 1 );
		add_action( 'factchecker_event_updated', array( self::class, 'on_public' ), 20, 1 );
		add_action( 'factchecker_event_checked', array( self::class, 'on_checked' ), 20, 2 );
		add_action( 'factchecker_breaking', array( self::class, 'on_breaking' ), 20, 2 );
		add_action( 'factchecker_stage_publish', array( self::class, 'on_stage_publish' ), 30, 0 );
	}

	/**
	 * A check ended. Held back, pending and failed checks change nothing for Autonewshost.
	 *
	 * @param int                 $event_id Event id.
	 * @param array<string,mixed> $result   Checker result.
	 */
	public static function on_checked( $event_id, $result = array() ): void {
		$status = (string) ( is_array( $result ) ? ( $result['status'] ?? '' ) : '' );
		if ( ! in_array( $status, array( 'error', 'held', 'pending' ), true ) ) {
			self::on_public( $event_id );
		}
	}

	/**
	 * The post of an event may have become public or changed, or the event was checked.
	 *
	 * @param int $event_id Event id.
	 */
	public static function on_public( $event_id ): void {
		$source = Provider::get();
		$event  = $source ? $source->event( (int) $event_id ) : null;
		if ( ! $event || ! $event->post_id || 'checked' !== $event->status ) {
			return;
		}
		$key = "{$event->id}:{$event->checked_at}:{$event->modified_at}";
		if ( isset( self::$announced[ $key ] ) ) {
			return;
		}
		self::$announced[ $key ] = true;
		/**
		 * Fires when a checked event with a published post is new or changed.
		 *
		 * @param int $event_id Event id.
		 */
		do_action( 'anh_event_ready', $event->id );
	}

	/**
	 * An event became breaking news.
	 *
	 * @param int    $event_id Event id.
	 * @param string $reason   marked, severe, office or regional.
	 */
	public static function on_breaking( $event_id, $reason = '' ): void {
		/**
		 * Fires when an event became breaking news.
		 *
		 * @param int    $event_id Event id.
		 * @param string $reason   Reason.
		 */
		do_action( 'anh_breaking', (int) $event_id, (string) $reason );
	}

	/**
	 * Factchecker has published: a good moment to look for due work.
	 */
	public static function on_stage_publish(): void {
		/**
		 * Fires after Factchecker's publish stage.
		 */
		do_action( 'anh_tick_hint' );
	}
}
