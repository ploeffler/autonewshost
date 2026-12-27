<?php
/**
 * Wires the channel drivers into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Drivers;

use Autonewshost\Social\Core\Channel;
use Autonewshost\Social\Core\Channels;
use Autonewshost\Social\Core\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the drivers and hands the planned posts to the channel module.
 */
final class Module {

	public const HOOK = 'anh_social_feed';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_filter( 'anh_social_channels', array( self::class, 'channels' ) );
		add_filter( 'anh_social_planned_networks', array( self::class, 'networks' ) );
		add_action( 'anh_ticked', array( self::class, 'schedule' ), 20, 0 );
		add_action( 'anh_episode_published', array( self::class, 'schedule' ), 20, 0 );
		add_action( self::HOOK, array( Feeder::class, 'run' ), 10, 0 );
		add_action( 'anh_social_sent', array( Feeder::class, 'sent' ), 10, 2 );
	}

	/**
	 * Adds the drivers.
	 *
	 * @param Channel[] $channels Drivers of other components.
	 * @return Channel[]
	 */
	public static function channels( array $channels ): array {
		$channels[] = new Mastodon();
		$channels[] = new YouTube();
		return $channels;
	}

	/**
	 * Posts are planned only for channels that are switched on and set up.
	 *
	 * @param string[] $networks Network ids.
	 * @return string[]
	 */
	public static function networks( array $networks ): array {
		foreach ( Channels::all() as $id => $channel ) {
			if ( Config::of( $id )['enabled'] && Config::complete( $channel ) ) {
				$networks[] = $id;
			}
		}
		return array_values( array_unique( $networks ) );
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
