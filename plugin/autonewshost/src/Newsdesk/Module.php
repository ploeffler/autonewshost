<?php
/**
 * Starts the newsdesk: sources, events, checks and posts, taken over from the plugin
 * Cross-Source Fact Check (see bin/newsdesk-copy.py).
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk;

use Autonewshost\Migration\Renamed;
use Autonewshost\Migration\Takeover;
use Autonewshost\Migration\TakeoverPage;
use Autonewshost\Newsdesk\Display\SourceArchive;
use Autonewshost\Newsdesk\Focus\Focus;
use Autonewshost\Redaktion\Setup;

defined( 'ABSPATH' ) || exit;

/**
 * The newsdesk and Cross-Source Fact Check never run at the same time: both would fetch the
 * same feeds, publish the same posts and pay for the same AI calls.
 */
final class Module {

	/**
	 * Starts the newsdesk unless Cross-Source Fact Check is active or its data has not been taken
	 * over yet. Call on plugins_loaded or later.
	 */
	public static function register(): void {
		TakeoverPage::register();
		if ( self::blocked() ) {
			self::pause();
			return;
		}
		if ( Takeover::waiting() ) {
			Takeover::offer();
			self::pause();
			return;
		}
		Takeover::started();
		if ( Takeover::copied() ) {
			Renamed::register();
		}
		Plugin::boot();
	}

	/**
	 * Whether Cross-Source Fact Check is active, in any version.
	 */
	public static function blocked(): bool {
		return defined( 'FACTCHECKER_VERSION' );
	}

	/**
	 * Whether the newsdesk works on this site. It also rests while it waits for the takeover.
	 */
	public static function running(): bool {
		return ! self::blocked() && ! Takeover::waiting();
	}

	/**
	 * Plugin activation: creates the tables and lets the next request rebuild the addresses.
	 *
	 * @param bool $network_wide Activated for a whole network.
	 */
	public static function activate( $network_wide = false ): void {
		Setup::activated( (bool) $network_wide );
		if ( ! self::running() ) {
			return;
		}
		Plugin::activate();
		self::forget_addresses();
	}

	/**
	 * Plugin deactivation: no planned run stays behind.
	 */
	public static function deactivate(): void {
		self::unschedule();
		Plugin::deactivate();
	}

	/**
	 * The newsdesk rests. Removes the planned runs, once; the data stays.
	 */
	private static function pause(): void {
		if ( false === get_option( SourceArchive::BASE_OPTION ) ) {
			return;
		}
		self::unschedule();
		self::forget_addresses();
	}

	/**
	 * The taxonomies rebuild the rewrite rules on init when these options are missing.
	 */
	private static function forget_addresses(): void {
		delete_option( SourceArchive::BASE_OPTION );
		delete_option( Focus::BASE_OPTION );
	}

	/**
	 * Removes every planned run of the newsdesk.
	 */
	private static function unschedule(): void {
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( str_starts_with( (string) $hook, 'anh_nd_' ) ) {
					wp_unschedule_hook( (string) $hook );
				}
			}
		}
	}
}
