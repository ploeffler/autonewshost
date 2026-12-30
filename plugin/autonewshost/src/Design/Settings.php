<?php
/**
 * The chosen look of the website.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Design;

defined( 'ABSPATH' ) || exit;

/**
 * One option for all choices. Without it, or with its defaults, the website looks as the theme
 * wants it. An option instead of theme mods: the choice survives a change of the theme, and the
 * workspace, which does not load the theme, can read it.
 */
final class Settings {

	public const OPTION = 'anh_design';

	/**
	 * Values of style, episode and shows.
	 */
	public const THEME        = 'blocksy';
	public const AUTONEWSHOST = 'autonewshost';

	/**
	 * What a new website starts with. `newsroom` is the choice "use in the workspace, too",
	 * `font` the font there: its own one, or with THEME the one of the website.
	 */
	public const DEFAULTS = array(
		'style'    => self::THEME,
		'scheme'   => Schemes::THEME,
		'base'     => '#0b1b2c',
		'accent'   => '#1fd0ea',
		'episode'  => self::THEME,
		'shows'    => self::THEME,
		'newsroom' => false,
		'font'     => self::AUTONEWSHOST,
	);

	/**
	 * All choices, with valid values only.
	 *
	 * @return array{style:string,scheme:string,base:string,accent:string,episode:string,shows:string,newsroom:bool,font:string}
	 */
	public static function get(): array {
		return self::sanitize( get_option( self::OPTION, array() ) );
	}

	/**
	 * Sets some or all choices, for example style and scheme from the setup assistant.
	 * Callers check capability and nonce.
	 *
	 * @param array<string,mixed> $values Keys as in DEFAULTS; missing ones stay as they are.
	 * @return array<string,mixed> All choices as they were before. Passed to this function again,
	 *                             they bring the former look back.
	 */
	public static function apply( array $values ): array {
		$before = self::get();
		update_option( self::OPTION, self::sanitize( $values + $before ) );
		return $before;
	}

	/**
	 * Valid values for all choices. Anything else becomes the default.
	 *
	 * @param mixed $values Input.
	 * @return array{style:string,scheme:string,base:string,accent:string,episode:string,shows:string,newsroom:bool,font:string}
	 */
	public static function sanitize( $values ): array {
		$values = is_array( $values ) ? $values : array();
		$clean  = array();
		foreach ( self::DEFAULTS as $key => $fallback ) {
			$clean[ $key ] = self::sanitize_value( $key, $values[ $key ] ?? $fallback );
		}
		return $clean;
	}

	/**
	 * One valid value.
	 *
	 * @param string $key   Key of DEFAULTS.
	 * @param mixed  $value Input.
	 * @return string|bool
	 */
	public static function sanitize_value( string $key, $value ) {
		switch ( $key ) {
			case 'newsroom':
				return in_array( $value, array( true, 1, '1' ), true );
			case 'font':
				return self::THEME === $value ? self::THEME : self::AUTONEWSHOST;
			case 'base':
			case 'accent':
				return Color::hex( $value, self::DEFAULTS[ $key ] );
			case 'scheme':
				return is_string( $value ) && in_array( $value, Schemes::NAMES, true ) ? $value : Schemes::THEME;
			default:
				return self::AUTONEWSHOST === $value ? self::AUTONEWSHOST : self::THEME;
		}
	}
}
