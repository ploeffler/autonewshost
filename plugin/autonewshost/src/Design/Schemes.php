<?php
/**
 * Colour schemes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Design;

use Autonewshost\Style\Store;

defined( 'ABSPATH' ) || exit;

/**
 * A scheme is a dark base colour and an accent. All other colours are derived from the two, so
 * that text can be read on every surface. The colours of ratings and of breaking news are not
 * part of a scheme.
 */
final class Schemes {

	public const THEME        = 'blocksy';
	public const AUTONEWSHOST = 'autonewshost';
	public const STATION      = 'station';
	public const CUSTOM       = 'custom';

	/**
	 * All schemes, in the order of the Customizer.
	 */
	public const NAMES = array( self::AUTONEWSHOST, self::THEME, 'red', 'green', 'violet', 'neutral', self::STATION, self::CUSTOM );

	/**
	 * Base colour and accent of the finished schemes.
	 */
	private const PAIRS = array(
		self::AUTONEWSHOST => array( '#0b1b2c', '#1fd0ea' ),
		'red'              => array( '#3a0d12', '#d92d3a' ),
		'green'            => array( '#0f2a1d', '#35b36b' ),
		'violet'           => array( '#1f1238', '#9b6bff' ),
		'neutral'          => array( '#1d1f23', '#8a9099' ),
	);

	/**
	 * Colours of the workspace that are not derived.
	 */
	private const WORKSPACE = array(
		'line'    => '#d5dde5',
		'surface' => '#edf1f5',
		'active'  => '#cfeff5',
		'muted'   => '#4b5d70',
		'link'    => '#07647a',
	);

	/**
	 * Names of the schemes that can be chosen now.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		$labels = array(
			self::AUTONEWSHOST => __( 'Autonewshost', 'autonewshost' ),
			self::THEME        => __( 'From Blocksy', 'autonewshost' ),
			'red'              => __( 'Red', 'autonewshost' ),
			'green'            => __( 'Green', 'autonewshost' ),
			'violet'           => __( 'Violet', 'autonewshost' ),
			'neutral'          => __( 'Neutral', 'autonewshost' ),
			self::STATION      => __( 'Colours of the station', 'autonewshost' ),
			self::CUSTOM       => __( 'Own colours', 'autonewshost' ),
		);
		if ( ! self::station() ) {
			unset( $labels[ self::STATION ] );
		}
		return $labels;
	}

	/**
	 * The colours of a scheme.
	 *
	 * @param array<string,mixed> $settings Result of Settings::get().
	 * @return array<string,string> See derive().
	 */
	public static function colors( array $settings ): array {
		$scheme = $settings['scheme'];
		if ( self::STATION === $scheme && self::station() ) {
			return self::derive( ...self::station() );
		}
		if ( self::CUSTOM === $scheme ) {
			return self::derive( $settings['base'], $settings['accent'] );
		}
		if ( self::THEME === $scheme && Palette::available() ) {
			$palette = Palette::current();
			return self::derive( $palette['color4'], $palette['color1'], $palette['color8'] );
		}
		// Other themes, and a station whose colours were removed.
		if ( ! isset( self::PAIRS[ $scheme ] ) ) {
			$scheme = self::AUTONEWSHOST;
		}
		$colors = self::derive( ...self::PAIRS[ $scheme ] );
		return self::AUTONEWSHOST === $scheme ? array_merge( $colors, self::WORKSPACE ) : $colors;
	}

	/**
	 * What had to be changed in own colours so that text can be read, as sentences.
	 *
	 * @param string $base   Base colour.
	 * @param string $accent Accent.
	 * @return array{base?:string,accent?:string}
	 */
	public static function warnings( string $base, string $accent ): array {
		$colors = self::derive( $base, $accent );
		$notes  = array();
		if ( $colors['base'] !== $base ) {
			/* translators: %s: colour such as #13243a. */
			$notes['base'] = sprintf( __( 'White text is hard to read on this colour. The darker shade %s is used instead.', 'autonewshost' ), $colors['base'] );
		}
		if ( $colors['link'] !== $accent ) {
			/* translators: %s: colour such as #13243a. */
			$notes['accent'] = sprintf( __( 'This colour is hard to read as text. Links use the darker shade %s.', 'autonewshost' ), $colors['link'] );
		}
		return $notes;
	}

	/**
	 * All colours from a pair.
	 *
	 * @param string $base       Base colour: filled areas and text.
	 * @param string $accent     Accent: marks and small filled areas.
	 * @param string $background Colour of the page.
	 * @return array<string,string> Keys base, on-base, accent, on-accent, background, surface,
	 *                              active, line, text, muted, link.
	 */
	public static function derive( string $base, string $accent, string $background = '#ffffff' ): array {
		$ink     = Color::readable( $base, array( $background ) );
		$surface = Color::mix( $background, $ink, 0.06 );
		$active  = Color::mix( $background, $accent, 0.18 );
		$papers  = array( $background, $surface, $active );
		$filled  = Color::readable( $base, array( '#ffffff' ) );
		return array(
			'base'       => $filled,
			'on-base'    => '#ffffff',
			'accent'     => $accent,
			'on-accent'  => Color::contrast( $filled, $accent ) >= Color::TEXT ? $filled : Color::readable( '#ffffff', array( $accent ) ),
			'background' => $background,
			'surface'    => $surface,
			'active'     => $active,
			'line'       => Color::mix( $background, $ink, 0.17 ),
			'text'       => Color::readable( $base, $papers ),
			'muted'      => Color::readable( Color::mix( $ink, $background, 0.28 ), $papers ),
			'link'       => Color::readable( $accent, $papers ),
		);
	}

	/**
	 * Base colour and accent from the station style.
	 *
	 * @return string[] Empty without a station style with colours.
	 */
	private static function station(): array {
		return self::pair( (array) Store::active()['colors'] );
	}

	/**
	 * Base colour and accent from a list: its darkest colour and the strongest other one.
	 *
	 * @param mixed[] $colors Colours.
	 * @return string[] Empty with fewer than two colours.
	 */
	public static function pair( array $colors ): array {
		$colors = array_values( array_filter( array_map( array( Color::class, 'hex' ), $colors ) ) );
		if ( count( $colors ) < 2 ) {
			return array();
		}
		usort( $colors, static fn( string $a, string $b ): int => Color::luminance( $a ) <=> Color::luminance( $b ) );
		$base = array_shift( $colors );
		usort( $colors, static fn( string $a, string $b ): int => Color::chroma( $b ) <=> Color::chroma( $a ) );
		return array( $base, $colors[0] );
	}
}
