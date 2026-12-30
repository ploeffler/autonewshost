<?php
/**
 * Brings the chosen look to the newsroom workspace.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Design;

defined( 'ABSPATH' ) || exit;

/**
 * Values for the variables of assets/redaktion/redaktion.css (docs/website-stil.md). Nothing is
 * printed until "use in the newsroom, too" is chosen, and the fallback of each variable is the
 * colour the workspace has always had. The colours of ratings, warnings and errors are fixed.
 */
final class Workspace {

	/**
	 * Fixed colours of warnings and errors that stand directly on the page.
	 */
	public const FIXED_TEXT = array( '#a3160d', '#8a4b00' );

	/**
	 * Surfaces of the workspace that stay when the website is dark.
	 */
	private const PAPERS = array( '#ffffff', '#edf1f5', '#f3f6f9', '#cfeff5' );

	/**
	 * Lowest contrast of marks and frames (WCAG 2, 1.4.11).
	 */
	private const MARK = 3.0;

	/**
	 * Whether the workspace follows the website.
	 */
	public static function active(): bool {
		return Settings::get()['newsroom'];
	}

	/**
	 * CSS for the page of the workspace, empty while it does not follow the website.
	 */
	public static function css(): string {
		$css = '';
		foreach ( self::variables() as $name => $value ) {
			$css .= "$name:$value;";
		}
		return '' === $css ? '' : ".anh-r{{$css}}";
	}

	/**
	 * The variables that differ from the stylesheet.
	 *
	 * @return array<string,string> Name of the variable => value, safe to print.
	 */
	public static function variables(): array {
		$settings = Settings::get();
		if ( ! $settings['newsroom'] ) {
			return array();
		}
		$variables = array();
		$colors    = Schemes::colors( $settings );
		// The scheme "Autonewshost" is the stylesheet itself.
		if ( Schemes::colors( array( 'scheme' => Schemes::AUTONEWSHOST ) + $settings ) !== $colors ) {
			$variables = self::colors( $colors );
		}
		$font = Settings::THEME === $settings['font'] ? Fonts::family() : '';
		if ( '' !== $font ) {
			$variables['--font'] = $font;
		}
		return $variables;
	}

	/**
	 * Colours of the workspace from those of the website.
	 *
	 * @param array<string,string> $colors Result of Schemes::colors().
	 * @return array<string,string> Name of the variable => colour.
	 */
	public static function colors( array $colors ): array {
		$paper = $colors['background'];
		if ( self::light( $paper ) ) {
			$soft      = $colors['surface'];
			$active    = $colors['active'];
			$base      = $colors['base'];
			$link      = $colors['link'];
			$papers    = array( $paper, $soft, $active );
			$variables = array(
				'--ink'        => $colors['text'],
				'--ink-soft'   => $colors['muted'],
				'--line'       => $colors['line'],
				'--field'      => Color::readable( Color::mix( $colors['muted'], $paper, 0.28 ), $papers, self::MARK ),
				'--paper'      => $paper,
				'--surface'    => $paper,
				'--active'     => $active,
				'--active-ink' => $colors['text'],
				'--soft'       => $soft,
				'--soft-ink'   => $colors['muted'],
				'--hover'      => Color::mix( $paper, $soft, 0.7 ),
			);
		} else {
			// A dark website: the page stays light, only navigation, accent and links follow.
			$base      = Color::readable( $paper, array( '#ffffff' ) );
			$link      = Color::readable( $colors['accent'], self::PAPERS );
			$variables = array();
		}

		$accent = Color::readable( $colors['accent'], array( $base ), self::MARK );
		$hover  = self::shade( $base, 0.08 );
		$menu   = self::shade( $base, 0.16 );
		return $variables + array(
			'--base'                           => $base,
			'--side-ink'                       => Color::readable( Color::mix( '#ffffff', $base, 0.15 ), array( $base, $hover, $menu ) ),
			'--side-hover'                     => $hover,
			'--side-menu-hover'                => $menu,
			'--side-line'                      => Color::mix( $base, '#ffffff', 0.16 ),
			'--accent'                         => $accent,
			'--on-accent'                      => Color::contrast( $base, $accent ) >= Color::TEXT ? $base : Color::readable( '#ffffff', array( $accent ) ),
			'--link'                           => $link,
			'--focus'                          => $link,
			'--wp-admin-theme-color'           => $link,
			'--wp-admin-theme-color--rgb'      => implode( ', ', Color::rgb( $link ) ),
			'--wp-admin-theme-color-darker-10' => Color::mix( $link, '#000000', 0.2 ),
			'--wp-admin-theme-color-darker-20' => Color::mix( $link, '#000000', 0.4 ),
		);
	}

	/**
	 * Whether the fixed colours can be read on a background.
	 *
	 * @param string $background Colour.
	 */
	private static function light( string $background ): bool {
		foreach ( self::FIXED_TEXT as $text ) {
			if ( Color::contrast( $text, $background ) < Color::TEXT || Color::luminance( $background ) < Color::luminance( $text ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A shade of the navigation that keeps white text readable: lighter, or darker where the
	 * colour itself is already light.
	 *
	 * @param string $base  Colour of the navigation.
	 * @param float  $share How far it differs.
	 */
	private static function shade( string $base, float $share ): string {
		$lighter = Color::mix( $base, '#ffffff', $share );
		return Color::contrast( '#ffffff', $lighter ) >= Color::TEXT ? $lighter : Color::mix( $base, '#000000', 2 * $share );
	}
}
