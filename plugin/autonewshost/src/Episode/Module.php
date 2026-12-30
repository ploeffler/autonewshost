<?php
/**
 * Wires the episode pages into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

defined( 'ABSPATH' ) || exit;

/**
 * A rendered episode becomes a post; every tick lets a background run keep the posts in step
 * with the approvals.
 */
final class Module {

	public const HOOK = 'anh_publish';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		if ( did_action( 'init' ) ) {
			self::init();
		} else {
			add_action( 'init', array( self::class, 'init' ) );
		}
		add_action( 'anh_episode_rendered', array( self::class, 'on_rendered' ) );
		add_action( 'anh_episode_as_text', array( self::class, 'schedule' ), 10, 0 );
		add_action( 'anh_ticked', array( self::class, 'schedule' ), 10, 0 );
		add_action( self::HOOK, array( self::class, 'run' ), 10, 0 );

		// The publication lock: every way of publishing passes one of these two.
		add_filter( 'wp_insert_post_data', array( PublishGuard::class, 'filter_data' ), 99, 2 );
		add_action( 'transition_post_status', array( PublishGuard::class, 'on_transition' ), 99, 3 );
		add_filter( 'map_meta_cap', array( PostType::class, 'map_meta_cap' ), 10, 4 );

		// Late, so that the player is not reformatted and no block of the text can drop it.
		add_filter( 'the_content', array( View::class, 'filter_content' ), 20 );
		add_filter( 'get_the_excerpt', array( View::class, 'filter_excerpt' ), 20, 2 );
		add_action( 'wp_head', array( StructuredData::class, 'output' ) );
		PreviewImage::register();
		Mentions::register();
		Playlist::register();
		add_action( 'rest_api_init', array( Api::class, 'routes' ) );
	}

	/**
	 * Post type, assets, blocks and shortcodes.
	 */
	public static function init(): void {
		PostType::register();
		Blocks::register();
	}

	/**
	 * The media of an episode are in the library. A failure here must not count against
	 * the renderer; the next run tries again.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function on_rendered( $episode_id ): void {
		try {
			Publisher::create()?->publish( (int) $episode_id );
		} catch ( \Throwable $error ) {
			self::schedule();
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
	 * Catches up missing posts and takes back those that lost their approval.
	 */
	public static function run(): void {
		Publisher::create()?->sync();
		Mentions::backfill();
	}
}
