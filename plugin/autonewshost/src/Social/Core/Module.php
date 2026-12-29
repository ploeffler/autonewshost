<?php
/**
 * Wires the social channels into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Publishing and deleting happen in a background run only.
 */
final class Module {

	public const HOOK = 'anh_social';

	/**
	 * Area of the workspace with the settings of a newsroom.
	 */
	public const AREA = 'kanaele';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'anh_ticked', array( self::class, 'schedule' ), 10, 0 );
		add_action( 'anh_episode_approved', array( self::class, 'schedule' ), 30, 0 );
		add_action( 'anh_episode_published', array( self::class, 'schedule' ), 30, 0 );
		add_action( self::HOOK, array( self::class, 'run' ), 10, 0 );
		add_action( 'deleted_post', array( self::class, 'forget_newsroom' ), 10, 2 );
		add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
		foreach ( array( Page::SAVE, Page::TEST ) as $action ) {
			add_action( 'admin_post_' . $action, array( Page::class, 'handle' ) );
		}
	}

	/**
	 * Adds the area "Social channels" to the workspace, without an entry in the navigation.
	 *
	 * @param mixed $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		return (array) $areas + array(
			self::AREA => array(
				'title'      => __( 'Social channels', 'autonewshost' ),
				'capability' => Capabilities::MANAGE_DISTRIBUTION,
				'nav'        => false,
			),
		);
	}

	/**
	 * Forgets what a deleted newsroom has set. Its connections are looked after by
	 * Services::forget_newsroom().
	 *
	 * @param int      $post_id Post.
	 * @param \WP_Post $post    Post.
	 */
	public static function forget_newsroom( $post_id, $post ): void {
		if ( PostTypes::NEWSROOM === $post->post_type ) {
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
	 * Withdraws and publishes what is due.
	 */
	public static function run(): void {
		Publisher::create()?->run();
	}
}
