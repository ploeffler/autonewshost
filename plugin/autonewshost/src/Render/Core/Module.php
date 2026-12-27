<?php
/**
 * Wires the render core into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * An approval creates a job; every tick lets a background run look after the jobs.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'anh_episode_approved', array( self::class, 'on_approved' ) );
		add_action( 'anh_ticked', array( self::class, 'schedule' ), 10, 0 );
		add_action( Runner::HOOK, array( self::class, 'run' ), 10, 0 );
		add_action( 'rest_api_init', array( Upload::class, 'register_route' ) );
	}

	/**
	 * A new approval.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function on_approved( $episode_id ): void {
		if ( Queue::add( (int) $episode_id ) ) {
			self::schedule();
		}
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
