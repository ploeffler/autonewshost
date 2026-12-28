<?php
/**
 * Stored AI settings: anh_nd_ai_provider and anh_nd_ai_{provider}_{field}.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Reads provider settings with defaults.
 */
final class Settings {

	/**
	 * Option name of one provider field.
	 *
	 * @param string $provider Provider id.
	 * @param string $field    Field key.
	 */
	public static function option( string $provider, string $field ): string {
		return 'anh_nd_ai_' . $provider . '_' . $field;
	}

	/**
	 * Value of a provider field, falling back to the provider's default.
	 *
	 * @param class-string<Provider> $provider_class Provider class.
	 * @param string                 $field          Field key.
	 */
	public static function get( string $provider_class, string $field ): string {
		$fields  = $provider_class::fields();
		$default = $fields[ $field ][2] ?? '';
		$value   = (string) get_option( self::option( $provider_class::id(), $field ), '' );
		return '' === $value ? $default : $value;
	}
}
