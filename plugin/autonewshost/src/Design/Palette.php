<?php
/**
 * The colour palette of Blocksy.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Design;

defined( 'ABSPATH' ) || exit;

/**
 * Blocksy keeps its palette in the theme mod `colorPalette`, which is also a Customizer setting
 * with a check of its own (seen in 2.1.66). This class only reads it. New colours are set in the
 * Customizer, by assets/newsdesk/design-customizer.js: so they are previewed, checked by Blocksy
 * and stored together with the backup, or not at all.
 */
final class Palette {

	public const SETTING = 'colorPalette';

	/**
	 * Option with the former palette for each theme it was replaced in.
	 */
	public const BACKUP = 'anh_design_palette';

	/**
	 * Palette of a new Blocksy.
	 */
	private const DEFAULTS = array(
		'color1' => '#2872fa',
		'color2' => '#1559ed',
		'color3' => '#3a4f66',
		'color4' => '#192a3d',
		'color5' => '#e1e8ed',
		'color6' => '#f2f5f7',
		'color7' => '#fafbfc',
		'color8' => '#ffffff',
	);

	/**
	 * Whether the theme is Blocksy or a child of it.
	 */
	public static function available(): bool {
		return 'blocksy' === get_template();
	}

	/**
	 * The current palette. Colours that are not written as #rrggbb are replaced by the default.
	 *
	 * @return array<string,string> Keys color1 to color8.
	 */
	public static function current(): array {
		$stored = get_theme_mod( self::SETTING );
		$colors = array();
		foreach ( self::DEFAULTS as $key => $fallback ) {
			$colors[ $key ] = Color::hex( is_array( $stored ) ? ( $stored[ $key ]['color'] ?? '' ) : '', $fallback );
		}
		return $colors;
	}

	/**
	 * A scheme as a palette.
	 *
	 * @param array<string,string> $colors Result of Schemes::colors().
	 * @return array<string,string> Keys color1 to color8.
	 */
	public static function from( array $colors ): array {
		return array(
			'color1' => $colors['link'],
			'color2' => $colors['base'],
			'color3' => $colors['muted'],
			'color4' => $colors['text'],
			'color5' => $colors['line'],
			'color6' => $colors['surface'],
			'color7' => Color::mix( $colors['background'], $colors['surface'], 0.3 ),
			'color8' => $colors['background'],
		);
	}

	/**
	 * A backup in the shape Blocksy stores: a list of colours, some with a name of their own.
	 *
	 * @param mixed $value Input.
	 * @return array<string,array<string,string>>|string Empty string without a backup.
	 */
	public static function sanitize_backup( $value ) {
		$clean = array();
		foreach ( is_array( $value ) ? $value : array() as $key => $entry ) {
			if ( ! preg_match( '/^color\d{1,3}$/D', (string) $key ) || ! is_array( $entry ) ) {
				continue;
			}
			foreach ( array( 'color', 'title', 'variable' ) as $part ) {
				if ( is_string( $entry[ $part ] ?? null ) ) {
					$clean[ $key ][ $part ] = mb_substr( sanitize_text_field( $entry[ $part ] ), 0, 200 );
				}
			}
		}
		return $clean ? $clean : '';
	}
}
