<?php
/**
 * Wires the clips of single stories into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Clip;

defined( 'ABSPATH' ) || exit;

/**
 * The background runs: clips are only made when someone orders them, and only published after a
 * person has released them.
 */
final class Module {

	public const SEND = 'anh_clip_send';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'anh_ticked', array( self::class, 'schedule' ), 10, 0 );
		add_action( Runner::HOOK, array( self::class, 'run' ), 10, 0 );
		add_action( 'anh_ticked', array( self::class, 'send_soon' ), 10, 0 );
		add_action( self::SEND, array( Outlets::class, 'run' ), 10, 0 );
		add_filter( 'the_content', array( Release::class, 'on_content' ), 23 );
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
	 * Schedules the run that publishes and takes back posts.
	 */
	public static function send_soon(): void {
		if ( ! wp_next_scheduled( self::SEND ) ) {
			wp_schedule_single_event( time(), self::SEND );
		}
	}

	/**
	 * Works off due jobs.
	 */
	public static function run(): void {
		Runner::create()?->run();
	}
}
