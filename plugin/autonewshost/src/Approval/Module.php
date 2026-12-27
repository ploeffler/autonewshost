<?php
/**
 * Wires production and approval into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Approval;

defined( 'ABSPATH' ) || exit;

/**
 * Every tick starts a background run of its own, so the tick itself stays short.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'anh_ticked', array( self::class, 'on_tick' ) );
		add_action( Producer::HOOK, array( self::class, 'produce' ), 10, 0 );
	}

	/**
	 * Schedules the run. Jobs that wait are picked up by a later tick.
	 */
	public static function on_tick(): void {
		if ( ! wp_next_scheduled( Producer::HOOK ) ) {
			wp_schedule_single_event( time(), Producer::HOOK );
		}
	}

	/**
	 * Works off due jobs.
	 */
	public static function produce(): void {
		Producer::create()?->run();
	}
}
