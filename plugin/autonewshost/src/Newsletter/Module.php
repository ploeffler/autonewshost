<?php
/**
 * Wires the newsletter into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsletter;

use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Post type, feed and the hourly look for editions that are due. Without a newsroom that has
 * switched the newsletter on, nothing happens.
 */
final class Module {

	public const HOOK = 'anh_newsletter';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		if ( did_action( 'init' ) ) {
			self::init();
		} else {
			add_action( 'init', array( self::class, 'init' ) );
		}
		add_action( self::HOOK, array( self::class, 'run' ), 10, 0 );
		add_action( 'deleted_post', array( Editions::class, 'newsroom_deleted' ), 10, 2 );
		Handover::register();
	}

	/**
	 * Post type, feed and schedule.
	 */
	public static function init(): void {
		Editions::register();
		Feed::register();
		register_deactivation_hook( ANH_FILE, array( self::class, 'unschedule' ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::HOOK );
		}
	}

	/**
	 * Removes the hourly run.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Makes the editions that are due. It needs the own newsdesk.
	 */
	public static function run(): void {
		if ( ! Newsdesk::running() || ! Feeds::ready() ) {
			return;
		}
		foreach ( Repository::all() as $newsroom ) {
			Editions::make( $newsroom->id );
		}
	}
}
