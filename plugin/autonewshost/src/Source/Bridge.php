<?php
/**
 * Translates the actions of the newsdesk into those the shows listen to.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

use Autonewshost\Newsdesk\Module as Newsdesk;

defined( 'ABSPATH' ) || exit;

/**
 * Shows and episodes listen to anh_event_ready, anh_breaking and anh_tick_hint only.
 */
final class Bridge {

	/**
	 * Events announced in this request, as "id:checked:modified".
	 *
	 * @var array<string,bool>
	 */
	private static array $announced = array();

	/**
	 * Hooks the actions of the own newsdesk, or those of Cross-Source Fact Check while it is
	 * active. Runs after the handlers there, so a new post already exists.
	 */
	public static function register(): void {
		$prefix = Newsdesk::blocked() ? 'factchecker_' : 'anh_nd_';
		add_action( $prefix . 'event_published', array( self::class, 'on_public' ), 20, 1 );
		add_action( $prefix . 'event_updated', array( self::class, 'on_public' ), 20, 1 );
		add_action( $prefix . 'event_checked', array( self::class, 'on_checked' ), 20, 2 );
		add_action( $prefix . 'breaking', array( self::class, 'on_breaking' ), 20, 2 );
		add_action( $prefix . 'stage_publish', array( self::class, 'on_stage_publish' ), 30, 0 );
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
	 * The newsdesk has published: a good moment to look for due work.
	 */
	public static function on_stage_publish(): void {
		/**
		 * Fires after the publish stage of the newsdesk.
		 */
		do_action( 'anh_tick_hint' );
	}
}
