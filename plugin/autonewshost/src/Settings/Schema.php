<?php
/**
 * Settings schema: keys, defaults and sanitising.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Describes every key of the option `anh_settings`.
 */
final class Schema {

	/**
	 * Name of the option that holds all settings.
	 */
	public const OPTION = 'anh_settings';

	/**
	 * Default value of every setting.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * Keeps only known keys and casts them to the type of their default.
	 *
	 * @param mixed $input Raw value, e.g. from a form.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input  = is_array( $input ) ? $input : array();
		$result = self::defaults();
		foreach ( $result as $key => $default ) {
			if ( ! array_key_exists( $key, $input ) ) {
				// Unchecked checkboxes are not submitted.
				$result[ $key ] = is_bool( $default ) ? false : $default;
				continue;
			}
			$value = $input[ $key ];
			if ( is_bool( $default ) ) {
				$result[ $key ] = filter_var( $value, FILTER_VALIDATE_BOOLEAN );
			} elseif ( is_int( $default ) ) {
				$result[ $key ] = (int) $value;
			} else {
				$result[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $result;
	}
}
