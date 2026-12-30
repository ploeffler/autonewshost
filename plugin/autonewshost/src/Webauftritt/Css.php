<?php
/**
 * Colours and typefaces in stylesheets.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Webauftritt;

use Autonewshost\Design\Color;

defined( 'ABSPATH' ) || exit;

/**
 * Reads declarations only: no import is followed and nothing is loaded.
 */
final class Css {

	private const MAX_COLORS = 5;
	private const MAX_FONTS  = 3;

	/**
	 * Below this distance from grey a colour counts as neutral.
	 */
	private const NEUTRAL = 24;

	/**
	 * Colours nearer to each other than this count as one.
	 */
	private const NEAR = 40;

	/**
	 * How often a colour without a telling name must appear.
	 */
	private const MIN_COUNT = 2;

	/**
	 * Presets that WordPress prints on every website, whatever it looks like.
	 */
	private const PRESETS = '/^--wp--preset--(?:gradient|shadow|duotone)|^--wp--preset--color--(?:black|white|cyan-bluish-gray|pale-pink|vivid-red|luminous-vivid-orange|luminous-vivid-amber|light-green-cyan|vivid-green-cyan|pale-cyan-blue|vivid-cyan-blue|vivid-purple)$|^--wp-admin/';

	/**
	 * First families of a stack that say nothing about the look.
	 */
	private const NO_FONTS = '/^(?:inherit|initial|unset|revert|serif|sans-serif|monospace|cursive|fantasy|system-ui|ui-[a-z-]+|-apple-system|blinkmacsystemfont|segoe ui|emoji|math|var\(.*|.*(?:icon|awesome|glyph|symbols|swiper|slick|emoji|dashicons|fontello).*)$/i';

	/**
	 * The colours that stand out: named ones first, then the most frequent.
	 *
	 * @param array<string,string> $sheets Styles by address.
	 * @param string               $theme  Content of the meta element theme-color.
	 * @param string               $page   Address of the page with that element.
	 * @return array{value:string[],place:string,url:string}|null Null if nothing was found.
	 */
	public static function colors( array $sheets, string $theme = '', string $page = '' ): ?array {
		$found = array();
		foreach ( $sheets as $url => $css ) {
			foreach ( self::declarations( $css ) as list( $property, $value ) ) {
				if ( ! preg_match( '/^--|color|background|border|fill|stroke|outline|shadow/', $property ) || preg_match( self::PRESETS, $property ) ) {
					continue;
				}
				foreach ( self::parse( $value ) as $color ) {
					$found[ $color ] ??= array( 3, 0, 'CSS', $url );
					++$found[ $color ][1];
					$rank = self::rank( $property );
					if ( $rank < $found[ $color ][0] ) {
						$found[ $color ] = array( $rank, $found[ $color ][1], $property, $url );
					}
				}
			}
		}
		$theme = self::parse( $theme )[0] ?? '';
		if ( '' !== $theme ) {
			$found[ $theme ] = array( 0, $found[ $theme ][1] ?? 1, 'theme-color', $page );
		}
		uasort( $found, static fn( array $a, array $b ): int => array( $a[0], -$a[1] ) <=> array( $b[0], -$b[1] ) );

		$picked = array();
		$dark   = '';
		foreach ( $found as $color => $entry ) {
			$light = Color::luminance( $color );
			if ( Color::chroma( $color ) < self::NEUTRAL ) {
				// Greys are the frame of nearly every website; the most frequent dark one may be needed as base.
				if ( $light < 0.1 && ( '' === $dark || $entry[1] > $found[ $dark ][1] ) ) {
					$dark = $color;
				}
				continue;
			}
			if ( $light > 0.85 || ( 3 === $entry[0] && $entry[1] < self::MIN_COUNT ) || self::near( $color, $picked ) ) {
				continue;
			}
			$picked[] = $color;
			if ( count( $picked ) >= self::MAX_COLORS ) {
				break;
			}
		}
		if ( '' !== $dark && ! array_filter( $picked, static fn( string $color ): bool => Color::luminance( $color ) < 0.1 ) ) {
			$picked   = array_slice( $picked, 0, self::MAX_COLORS - 1 );
			$picked[] = $dark;
		}
		if ( ! $picked ) {
			return null;
		}
		$places = array_unique( array_map( static fn( string $color ): string => $found[ $color ][2], $picked ) );
		return Proposal::item( $picked, implode( ', ', $places ), $found[ $picked[0] ][3] );
	}

	/**
	 * Names of the typefaces, the most frequent first.
	 *
	 * @param array<string,string> $sheets Styles by address.
	 * @param string[]             $linked Names from links to a font service.
	 * @param string               $page   Address of the page with these links.
	 * @return array{value:string,place:string,url:string}|null Null if nothing was found.
	 */
	public static function fonts( array $sheets, array $linked = array(), string $page = '' ): ?array {
		$count = array();
		$where = array();
		foreach ( $sheets as $url => $css ) {
			foreach ( self::declarations( $css ) as list( $property, $value ) ) {
				if ( 'font-family' !== $property && ! preg_match( '/^--.*font-?family/', $property ) ) {
					continue;
				}
				$name = self::font( explode( ',', $value )[0] );
				if ( '' !== $name ) {
					$count[ $name ]   = ( $count[ $name ] ?? 0 ) + 1;
					$where[ $name ] ??= array( $property, $url );
				}
			}
		}
		arsort( $count );
		foreach ( $linked as $name ) {
			$name = self::font( $name );
			if ( '' !== $name && ! isset( $count[ $name ] ) ) {
				$count[ $name ] = 0;
				$where[ $name ] = array( '<link>', $page );
			}
		}
		$names = array_slice( array_map( 'strval', array_keys( $count ) ), 0, self::MAX_FONTS );
		return $names ? Proposal::item( implode( ', ', $names ), $where[ $names[0] ][0], $where[ $names[0] ][1] ) : null;
	}

	/**
	 * Name of a typeface, empty for one that says nothing.
	 *
	 * @param string $name Raw name.
	 */
	private static function font( string $name ): string {
		$name = trim( (string) preg_replace( '/\s*!important|["\']/', '', $name ) );
		return preg_match( '/^[\p{L}\p{N} ._-]{2,40}$/u', $name ) && ! preg_match( self::NO_FONTS, $name ) ? $name : '';
	}

	/**
	 * Properties and values of a stylesheet.
	 *
	 * @param string $css Styles.
	 * @return array<int,array{0:string,1:string}>
	 */
	private static function declarations( string $css ): array {
		// Comments and addresses, also pictures written into the stylesheet, may look like colours.
		$css = (string) preg_replace( array( '#/\*.*?\*/#s', '/url\(\s*(?:"[^"]*"|\'[^\']*\'|[^)]*)\s*\)/i' ), ' ', $css );
		preg_match_all( '/(?<![\w-])(-{0,2}[a-z][\w-]*+)\s*+:\s*+([^;{}]++)(?=[;}]|$)/i', $css, $found, PREG_SET_ORDER );
		return array_map( static fn( array $row ): array => array( strtolower( $row[1] ), trim( $row[2] ) ), $found );
	}

	/**
	 * How telling the name of a property is, 1 to 3.
	 *
	 * @param string $property Name.
	 */
	private static function rank( string $property ): int {
		if ( ! str_starts_with( $property, '--' ) || preg_match( '/error|success|warning|danger|info|text|background|border|hover/', $property ) ) {
			return 3;
		}
		if ( preg_match( '/primary|brand/', $property ) ) {
			return 1;
		}
		return preg_match( '/accent|secondary|highlight|palette-color/', $property ) ? 2 : 3;
	}

	/**
	 * Colours in a value as #rrggbb, without see-through ones.
	 *
	 * @param string $value Value.
	 * @return string[]
	 */
	private static function parse( string $value ): array {
		$colors = array();
		preg_match_all( '/#([0-9a-f]{3,8})(?![\w-])|(rgb|hsl)a?\(([^()]*)\)/i', $value, $found, PREG_SET_ORDER );
		foreach ( $found as $match ) {
			$color = isset( $match[2] ) ? self::from_function( strtolower( $match[2] ), $match[3] ) : self::from_hex( $match[1] );
			if ( '' !== $color ) {
				$colors[] = $color;
			}
		}
		return $colors;
	}

	/**
	 * #rgb, #rgba, #rrggbb or #rrggbbaa.
	 *
	 * @param string $digits Digits.
	 */
	private static function from_hex( string $digits ): string {
		if ( strlen( $digits ) < 5 ) {
			$digits = (string) preg_replace( '/./', '$0$0', $digits );
		}
		if ( 8 === strlen( $digits ) && hexdec( substr( $digits, 6 ) ) < 128 ) {
			return '';
		}
		return in_array( strlen( $digits ), array( 6, 8 ), true ) ? Color::hex( '#' . substr( $digits, 0, 6 ) ) : '';
	}

	/**
	 * What rgb() or hsl() describes.
	 *
	 * @param string $name      rgb or hsl.
	 * @param string $arguments Arguments.
	 */
	private static function from_function( string $name, string $arguments ): string {
		$parts = (array) preg_split( '#[\s,/]+#', trim( $arguments ) );
		if ( count( $parts ) < 3 || preg_grep( '/^[+-]?(?:\d+\.?\d*|\.\d+)(?:%|deg)?$/', $parts, PREG_GREP_INVERT ) ) {
			return '';
		}
		$share = static fn( string $part, float $whole ): float => str_ends_with( $part, '%' ) ? (float) $part / 100 : (float) $part / $whole;
		if ( isset( $parts[3] ) && $share( $parts[3], 1 ) < 0.5 ) {
			return '';
		}
		if ( 'rgb' === $name ) {
			$rgb = array( $share( $parts[0], 255 ), $share( $parts[1], 255 ), $share( $parts[2], 255 ) );
		} else {
			$hue        = fmod( fmod( (float) $parts[0], 360 ) + 360, 360 ) / 30;
			$saturation = $share( $parts[1], 100 );
			$light      = $share( $parts[2], 100 );
			$rgb        = array();
			foreach ( array( 0, 8, 4 ) as $offset ) {
				$k     = fmod( $offset + $hue, 12 );
				$rgb[] = $light - $saturation * min( $light, 1 - $light ) * max( -1, min( $k - 3, 9 - $k, 1 ) );
			}
		}
		return sprintf( '#%02x%02x%02x', ...array_map( static fn( float $part ): int => (int) round( 255 * max( 0, min( 1, $part ) ) ), $rgb ) );
	}

	/**
	 * Whether a colour looks like one of the others.
	 *
	 * @param string   $color  Colour.
	 * @param string[] $others Colours.
	 */
	private static function near( string $color, array $others ): bool {
		$rgb = Color::rgb( $color );
		foreach ( $others as $other ) {
			$distance = 0;
			foreach ( Color::rgb( $other ) as $i => $part ) {
				$distance += ( $part - $rgb[ $i ] ) ** 2;
			}
			if ( $distance < self::NEAR ** 2 ) {
				return true;
			}
		}
		return false;
	}
}
