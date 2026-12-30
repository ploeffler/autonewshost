<?php
/**
 * Brings the chosen look to the website.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Design;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the shared variables (docs/website-stil.md) and the stylesheet that uses them. With the
 * defaults nothing is printed, and the fallback of each variable keeps the look of the theme.
 */
final class Output {

	public const ASSET = 'anh-design';

	/**
	 * Body class while the variables are set.
	 */
	public const COLORS = 'anh-colors';

	/**
	 * Body class of the style "Autonewshost".
	 */
	public const STYLE = 'anh-style';

	private const RADIUS = '14px';

	/**
	 * Font of the device, as in the workspace.
	 */
	public const FONT = 'system-ui, -apple-system, "Segoe UI", Roboto, Ubuntu, sans-serif';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
		add_filter( 'body_class', array( self::class, 'body_class' ) );
	}

	/**
	 * The shared variables, empty while the website follows the theme.
	 *
	 * @return array<string,string> Name of the variable => value, safe to print.
	 */
	public static function variables(): array {
		$settings = Settings::get();
		if ( ! self::active( $settings ) ) {
			return array();
		}
		$variables = array();
		foreach ( Schemes::colors( $settings ) as $name => $color ) {
			$variables[ '--anh-' . $name ] = $color;
		}
		if ( Settings::AUTONEWSHOST === $settings['style'] ) {
			$variables['--anh-radius'] = self::RADIUS;
			$variables['--anh-font']   = self::FONT;
		}
		return $variables;
	}

	/**
	 * Action `wp_enqueue_scripts`.
	 */
	public static function enqueue(): void {
		$variables = self::variables();
		if ( ! $variables ) {
			return;
		}
		$css = '';
		foreach ( $variables as $name => $value ) {
			$css .= "$name:$value;";
		}
		wp_enqueue_style( self::ASSET, plugins_url( 'assets/newsdesk/design.css', ANH_FILE ), array(), ANH_VERSION );
		wp_add_inline_style( self::ASSET, ":root{{$css}}" );
	}

	/**
	 * Filter `body_class`.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public static function body_class( $classes ): array {
		$classes  = (array) $classes;
		$settings = Settings::get();
		if ( ! self::active( $settings ) ) {
			return $classes;
		}
		$classes[] = self::COLORS;
		if ( Settings::AUTONEWSHOST === $settings['style'] ) {
			$classes[] = self::STYLE;
		}
		// A dark palette of the theme: the ratings have light text for it.
		if ( Color::luminance( Schemes::colors( $settings )['background'] ) < 0.18 ) {
			$classes[] = 'is-dark-theme';
		}
		return $classes;
	}

	/**
	 * Whether anything differs from the theme.
	 *
	 * @param array<string,mixed> $settings Result of Settings::get().
	 */
	private static function active( array $settings ): bool {
		return Settings::AUTONEWSHOST === $settings['style'] || Schemes::THEME !== $settings['scheme'];
	}
}
