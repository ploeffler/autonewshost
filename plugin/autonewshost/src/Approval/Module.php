<?php
/**
 * Wires production and approval into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Approval;

use Autonewshost\Ai\Provider as Ai;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Every tick starts a background run of its own, so the tick itself stays short.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		Videos::register();
		add_action( 'anh_ticked', array( self::class, 'on_tick' ) );
		add_action( Producer::HOOK, array( self::class, 'produce' ), 10, 0 );
		// Before the runner hands anything to a renderer.
		add_action( Runner::HOOK, array( self::class, 'recast' ), 5, 0 );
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

	/**
	 * Replaces presenters who have been deactivated since the approval, and leaves out videos
	 * that cannot be used any more.
	 */
	public static function recast(): void {
		$source  = Provider::get();
		$gateway = Ai::get();
		if ( $source && $gateway ) {
			( new Engine( $source, $gateway ) )->recast_waiting();
		}
	}
}
