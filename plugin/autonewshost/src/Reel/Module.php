<?php
/**
 * Wires the reels into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Reel;

defined( 'ABSPATH' ) || exit;

/**
 * Menu entry, the request form and the background run. Short videos are only made when
 * someone asks for them.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'anh_ticked', array( self::class, 'schedule' ), 10, 0 );
		add_action( Runner::HOOK, array( self::class, 'run' ), 10, 0 );
		Dispatch::register();
	}

	/**
	 * Schedules a background run.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( Runner::HOOK ) ) {
			wp_schedule_single_event( time(), Runner::HOOK );
		}
	}

	/**
	 * Works off due jobs.
	 */
	public static function run(): void {
		Runner::create()?->run();
	}
}
