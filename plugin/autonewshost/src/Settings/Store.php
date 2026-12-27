<?php
/**
 * Read access to the plugin settings.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads `anh_settings` and fills in defaults.
 */
final class Store {

	/**
	 * All settings, saved values over defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		$saved = get_option( Schema::OPTION, array() );
		return array_merge( Schema::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Setting key from Schema::defaults().
	 * @param mixed  $fallback Returned when the key is unknown.
	 * @return mixed
	 */
	public static function get( string $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}
}
