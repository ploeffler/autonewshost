<?php
/**
 * Arithmetic with colours.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Design;

defined( 'ABSPATH' ) || exit;

/**
 * Colours are strings like #0b1b2c. Contrast follows WCAG 2.
 */
final class Color {

	/**
	 * Lowest contrast of text (WCAG AA).
	 */
	public const TEXT = 4.5;

	/**
	 * A colour in the form #rrggbb, or the fallback for anything else.
	 *
	 * @param mixed  $value    Input, also #rgb.
	 * @param string $fallback Returned for wrong input.
	 */
	public static function hex( $value, string $fallback = '' ): string {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/D', $value, $m ) ) {
			return "#$m[1]$m[1]$m[2]$m[2]$m[3]$m[3]";
		}
		return preg_match( '/^#[0-9a-f]{6}$/D', $value ) ? $value : $fallback;
	}

	/**
	 * Contrast of two colours, 1 to 21.
	 *
	 * @param string $one   Colour.
	 * @param string $other Colour.
	 */
	public static function contrast( string $one, string $other ): float {
		$a = self::luminance( $one );
		$b = self::luminance( $other );
		return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
	}

	/**
	 * Relative luminance, 0 (black) to 1 (white).
	 *
	 * @param string $color Colour.
	 */
	public static function luminance( string $color ): float {
		$parts = array_map(
			static function ( int $part ): float {
				$part /= 255;
				return $part <= 0.04045 ? $part / 12.92 : ( ( $part + 0.055 ) / 1.055 ) ** 2.4;
			},
			self::rgb( $color )
		);
		return 0.2126 * $parts[0] + 0.7152 * $parts[1] + 0.0722 * $parts[2];
	}

	/**
	 * How far a colour is from grey, 0 to 255.
	 *
	 * @param string $color Colour.
	 */
	public static function chroma( string $color ): int {
		$rgb = self::rgb( $color );
		return max( $rgb ) - min( $rgb );
	}

	/**
	 * A mix of two colours.
	 *
	 * @param string $one   Colour.
	 * @param string $other Colour.
	 * @param float  $share Share of the second one, 0 to 1.
	 */
	public static function mix( string $one, string $other, float $share ): string {
		$from = self::rgb( $one );
		$to   = self::rgb( $other );
		$hex  = '#';
		foreach ( $from as $i => $part ) {
			$hex .= sprintf( '%02x', (int) round( $part + ( $to[ $i ] - $part ) * $share ) );
		}
		return $hex;
	}

	/**
	 * The colour itself if it can be read on all backgrounds, else the nearest darker or lighter
	 * shade that can.
	 *
	 * @param string   $color       Colour of the text.
	 * @param string[] $backgrounds Colours behind it, all light or all dark.
	 * @param float    $contrast    Lowest contrast.
	 */
	public static function readable( string $color, array $backgrounds, float $contrast = self::TEXT ): string {
		$lowest = static fn( string $shade ): float => min( array_map( static fn( string $background ): float => self::contrast( $shade, $background ), $backgrounds ) );
		$target = $lowest( '#000000' ) >= $lowest( '#ffffff' ) ? '#000000' : '#ffffff';
		for ( $step = 0; $step < 50; $step++ ) {
			$shade = self::mix( $color, $target, $step / 50 );
			if ( $lowest( $shade ) >= $contrast ) {
				return $shade;
			}
		}
		return $target;
	}

	/**
	 * Red, green and blue.
	 *
	 * @param string $color Colour as #rrggbb.
	 * @return int[]
	 */
	public static function rgb( string $color ): array {
		return array_map( 'hexdec', str_split( substr( $color, 1 ), 2 ) );
	}
}
