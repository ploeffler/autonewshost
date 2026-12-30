<?php
/**
 * The font of the website.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Design;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the font of running text for the workspace, which does not load the theme. Only files of
 * this website are used: a font the theme fetches from another server appears where it is
 * installed on the device, else the system font takes its place.
 */
final class Fonts {

	/**
	 * Theme mod of Blocksy (seen in 2.1.67) and its value for the font of the device.
	 */
	private const BLOCKSY        = 'rootTypography';
	private const BLOCKSY_SYSTEM = 'System Default';

	/**
	 * Font of the website with the system font behind it, safe to print in a style element.
	 *
	 * @return string Empty if the theme does not tell its font.
	 */
	public static function family(): string {
		$family = self::clean( Palette::available() ? self::blocksy() : self::theme_json() );
		return '' === $family ? '' : $family . ', ' . Output::FONT;
	}

	/**
	 * Font faces of that font whose files are on this website.
	 *
	 * @return array<int,array<int,array<string,mixed>>> For wp_print_font_faces().
	 */
	public static function faces(): array {
		$name = self::name( self::family() );
		if ( '' === $name || ! class_exists( \WP_Font_Face_Resolver::class ) ) {
			return array();
		}
		$own   = wp_parse_url( home_url(), PHP_URL_HOST );
		$fonts = array();
		foreach ( \WP_Font_Face_Resolver::get_fonts_from_theme_json() as $faces ) {
			$kept = array();
			foreach ( (array) $faces as $face ) {
				if ( strtolower( self::name( (string) ( $face['font-family'] ?? '' ) ) ) !== strtolower( $name ) ) {
					continue;
				}
				$face['src'] = array_values(
					array_filter(
						(array) ( $face['src'] ?? array() ),
						static fn( $url ): bool => is_string( $url ) && wp_parse_url( $url, PHP_URL_HOST ) === $own
					)
				);
				if ( $face['src'] ) {
					$kept[] = $face;
				}
			}
			if ( $kept ) {
				$fonts[] = $kept;
			}
		}
		return $fonts;
	}

	/**
	 * Font chosen in Blocksy.
	 */
	private static function blocksy(): string {
		$stored = get_theme_mod( self::BLOCKSY );
		$family = is_array( $stored ) ? ( $stored['family'] ?? '' ) : '';
		// Names with this prefix stand for fonts that extensions load by themselves.
		return is_string( $family ) && self::BLOCKSY_SYSTEM !== $family && ! str_starts_with( $family, 'ct_' ) ? $family : '';
	}

	/**
	 * Font of the body in theme.json and in the site editor.
	 */
	private static function theme_json(): string {
		$family = wp_get_global_styles( array( 'typography', 'fontFamily' ) );
		if ( ! is_string( $family ) ) {
			return '';
		}
		if ( ! preg_match( '/^var(?::preset\|font-family\||\(--wp--preset--font-family--)([a-z0-9-]+)\)?$/D', $family, $preset ) ) {
			return $family;
		}
		$found = '';
		// Origins in the order default, theme, custom: the last one counts.
		foreach ( (array) wp_get_global_settings( array( 'typography', 'fontFamilies' ) ) as $fonts ) {
			foreach ( is_array( $fonts ) ? $fonts : array() as $font ) {
				if ( is_array( $font ) && ( $font['slug'] ?? '' ) === $preset[1] && is_string( $font['fontFamily'] ?? null ) ) {
					$found = $font['fontFamily'];
				}
			}
		}
		return $found;
	}

	/**
	 * A list of font names with quotes around each name, except for the generic ones.
	 *
	 * @param string $family Input.
	 * @return string Empty if anything but names is in it.
	 */
	private static function clean( string $family ): string {
		$names = array();
		foreach ( explode( ',', $family ) as $name ) {
			$name = trim( $name, " \t\n\r\"'" );
			if ( ! preg_match( '/^[\p{L}\p{N}][\p{L}\p{N} ._-]{0,80}$/uD', $name ) && ! str_starts_with( $name, '-apple-system' ) ) {
				return '';
			}
			if ( str_starts_with( $name, '-' ) ) {
				$name = '-apple-system';
			}
			$names[] = preg_match( '/^(-apple-system|BlinkMacSystemFont|serif|sans-serif|monospace|cursive|fantasy|system-ui|ui-[a-z-]+)$/D', $name ) ? $name : '"' . $name . '"';
		}
		return implode( ', ', $names );
	}

	/**
	 * First name of a list, without quotes.
	 *
	 * @param string $family List of font names.
	 */
	private static function name( string $family ): string {
		return trim( explode( ',', $family )[0], " \"'" );
	}
}
