<?php
/**
 * Wires the social channels into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Publishing and deleting happen in a background run only.
 */
final class Module {

	public const HOOK = 'anh_social';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'anh_ticked', array( self::class, 'schedule' ), 10, 0 );
		add_action( 'anh_episode_approved', array( self::class, 'schedule' ), 30, 0 );
		add_action( 'anh_episode_published', array( self::class, 'schedule' ), 30, 0 );
		add_action( self::HOOK, array( self::class, 'run' ), 10, 0 );
		add_filter( 'anh_admin_pages', array( Page::class, 'pages' ) );
		foreach ( array( Page::SAVE, Page::TEST, Page::DECIDE ) as $action ) {
			add_action( 'admin_post_' . $action, array( Page::class, 'handle' ) );
		}
	}

	/**
	 * Schedules a background run.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}
	}

	/**
	 * Withdraws and publishes what is due.
	 */
	public static function run(): void {
		Publisher::create()?->run();
	}
}
