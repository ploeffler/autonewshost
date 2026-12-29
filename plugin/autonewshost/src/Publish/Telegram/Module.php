<?php
/**
 * Wires the Telegram distribution into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsroom\PostTypes;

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
		add_action( 'admin_post_' . Page::SAVE, array( Page::class, 'handle' ) );
		add_action( 'deleted_post', array( self::class, 'forget_newsroom' ), 10, 2 );
	}

	/**
	 * Takes a deleted newsroom out of the connections and forgets its chat.
	 *
	 * @param int      $post_id Post.
	 * @param \WP_Post $post    Post.
	 */
	public static function forget_newsroom( $post_id, $post ): void {
		if ( PostTypes::NEWSROOM === $post->post_type ) {
			Services::forget_newsroom( (int) $post_id );
			Config::forget_newsroom( (int) $post_id );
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
	 * Sends what is due and deletes what has to go.
	 */
	public static function run(): void {
		Sender::create()?->run();
	}
}
