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
	 * Hooks the Factchecker actions. Runs after Factchecker's own handlers, so a new post already exists.
	 */
	public static function register(): void {
		add_action( 'factchecker_event_checked', array( self::class, 'on_checked' ), 20, 2 );
		add_action( 'factchecker_breaking', array( self::class, 'on_breaking' ), 20, 2 );
		add_action( 'factchecker_stage_publish', array( self::class, 'on_stage_publish' ), 30, 0 );
	}

	/**
	 * A check ended. Held back, pending and failed checks are not ready.
	 *
	 * @param int                 $event_id Event id.
	 * @param array<string,mixed> $result   Checker result.
	 */
	public static function on_checked( $event_id, $result = array() ): void {
		$status = (string) ( is_array( $result ) ? ( $result['status'] ?? '' ) : '' );
		if ( in_array( $status, array( 'error', 'held', 'pending' ), true ) ) {
			return;
		}
		/**
		 * Fires when an event was checked.
		 *
		 * @param int $event_id Event id.
		 */
		do_action( 'anh_event_ready', (int) $event_id );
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
