<?php
/**
 * Wires the clips of single stories into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Clip;

defined( 'ABSPATH' ) || exit;

/**
 * The background run. Clips are only made when someone orders them; nothing is published here.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'anh_ticked', array( self::class, 'schedule' ), 10, 0 );
		add_action( Runner::HOOK, array( self::class, 'run' ), 10, 0 );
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
