<?php
/**
 * State of a background run in one option. A person can cancel or start a run while a step of
 * it works, so no change may overwrite another one.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Focus;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- compare and swap, past the cache of options.

/**
 * Reads the stored value, never the cached one.
 */
final class RunState {

	private const TRIES = 10;

	/**
	 * The state now, empty if there is none.
	 *
	 * @param string $option Option name.
	 * @return array<string,mixed>
	 */
	public static function read( string $option ): array {
		$raw = self::raw( $option );
		return null === $raw ? array() : (array) maybe_unserialize( $raw );
	}

	/**
	 * Changes the state. The change is worked out again if somebody else was faster.
	 *
	 * @param string   $option Option name.
	 * @param callable $change Takes the state, returns the new one or null to leave it.
	 * @return bool Whether the change was stored.
	 */
	public static function change( string $option, callable $change ): bool {
		global $wpdb;
		for ( $try = 0; $try < self::TRIES; $try++ ) {
			$raw = self::raw( $option );
			$new = $change( null === $raw ? array() : (array) maybe_unserialize( $raw ) );
			if ( null === $new ) {
				return false;
			}
			$value = maybe_serialize( $new );
			if ( $value === $raw ) {
				return true;
			}
			if ( null === $raw ) {
				$done = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $wpdb->options, $option, $value, 'off' ) );
			} else {
				$done = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %s WHERE option_name = %s AND BINARY option_value = %s', $wpdb->options, $value, $option, $raw ) );
			}
			self::forget( $option );
			if ( 1 === $done ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Stored value, null if there is none.
	 *
	 * @param string $option Option name.
	 */
	private static function raw( string $option ): ?string {
		global $wpdb;
		self::forget( $option );
		return $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $option ) );
	}

	/**
	 * Lets get_option() read the option again.
	 *
	 * @param string $option Option name.
	 */
	private static function forget( string $option ): void {
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}
}
