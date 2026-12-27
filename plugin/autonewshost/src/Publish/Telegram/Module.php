<?php
/**
 * Wires the Telegram distribution into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

defined( 'ABSPATH' ) || exit;

/**
 * Every tick and every rendered episode schedule a background run; nothing is sent inside
 * the request that rendered.
 */
final class Module {

	public const HOOK = 'anh_telegram';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'anh_episode_rendered', array( self::class, 'schedule' ), 20, 0 );
		add_action( 'anh_episode_published', array( self::class, 'schedule' ), 10, 0 );
		add_action( 'anh_ticked', array( self::class, 'schedule' ), 10, 0 );
		add_action( self::HOOK, array( self::class, 'run' ), 10, 0 );
		add_filter( 'anh_admin_pages', array( Page::class, 'pages' ) );
		add_action( 'admin_post_' . Page::SAVE, array( Page::class, 'handle' ) );
		add_action( 'admin_post_' . Page::RETRY, array( Page::class, 'handle' ) );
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
	 * Sends what is due and deletes what has to go.
	 */
	public static function run(): void {
		Sender::create()?->run();
	}
}
