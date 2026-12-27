<?php
/**
 * Wires the planning of social posts into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Plans after every tick and every published episode, in a background run.
 */
final class Module {

	public const HOOK = 'anh_social_plan';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'anh_episode_published', array( self::class, 'schedule' ), 10, 0 );
		add_action( 'anh_episode_approved', array( self::class, 'schedule' ), 10, 0 );
		add_action( 'anh_ticked', array( self::class, 'schedule' ), 10, 0 );
		add_action( self::HOOK, array( Planner::class, 'cron' ), 10, 0 );
	}

	/**
	 * Schedules a background run.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}
	}
}
