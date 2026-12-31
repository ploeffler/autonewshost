<?php
/**
 * The web app manifest of the newsroom workspace.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Redaktion;

defined( 'ABSPATH' ) || exit;

/**
 * Lets `/redaktion/` be installed as an app: name, start address, colours and icons. Browsers fetch
 * the manifest without the login, so it holds nothing confidential and needs none. There is no
 * service worker: without the server the app shows nothing, and the workspace works as before.
 */
final class Manifest {

	public const QUERY = 'anh_redaktion_manifest';

	/**
	 * Colour of the frame around the app: the dark side of the workspace.
	 */
	public const THEME_COLOR = '#0b1b2c';

	/**
	 * Colour behind the app while it starts: the white of the page.
	 */
	public const BACKGROUND_COLOR = '#ffffff';

	/**
	 * Icon for iPhones, which ignore the icons of the manifest. Pixels of its side.
	 */
	public const TOUCH_ICON = 'app-180.png';
	public const TOUCH_SIZE = 180;

	/**
	 * The icons of the manifest: file in assets/branding, pixels of its side.
	 */
	private const ICONS = array(
		'app-192.png' => 192,
		'favicon.png' => 512,
	);

	/**
	 * Whether the current request asks for the manifest.
	 */
	public static function requested(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public document without effect.
		return isset( $_GET[ self::QUERY ] );
	}

	/**
	 * Address of the manifest. Always the plain address, so that it is reachable without permalinks.
	 */
	public static function url(): string {
		return add_query_arg( self::QUERY, '1', home_url( '/' ) );
	}

	/**
	 * Address of the icon for iPhones.
	 */
	public static function touch_icon(): string {
		return plugins_url( 'assets/branding/' . self::TOUCH_ICON, ANH_FILE );
	}

	/**
	 * Sends the manifest.
	 */
	public static function send(): void {
		header( 'Content-Type: application/manifest+json; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON, not HTML.
		echo wp_json_encode( self::data(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * What the manifest says. The app belongs to the address it was installed from: the workspace
	 * itself, or its place in the query of the site.
	 *
	 * @return array<string,mixed>
	 */
	public static function data(): array {
		return array(
			'id'               => Address::url(),
			'name'             => Page::title(),
			'short_name'       => Page::station_name(),
			'description'      => __( 'Collect messages, check them across sources and publish them.', 'autonewshost' ),
			'lang'             => str_replace( '_', '-', determine_locale() ),
			'dir'              => is_rtl() ? 'rtl' : 'ltr',
			'start_url'        => Address::url(),
			'scope'            => Address::scope(),
			'display'          => 'standalone',
			'orientation'      => 'any',
			'background_color' => self::BACKGROUND_COLOR,
			'theme_color'      => self::THEME_COLOR,
			'icons'            => self::icons(),
		);
	}

	/**
	 * The icons of the app.
	 *
	 * @return array<int,array<string,string>>
	 */
	private static function icons(): array {
		$icons = array();
		foreach ( self::ICONS as $file => $size ) {
			$icons[] = array(
				'src'     => plugins_url( 'assets/branding/' . $file, ANH_FILE ),
				'sizes'   => $size . 'x' . $size,
				'type'    => 'image/png',
				'purpose' => 'any',
			);
		}
		return $icons;
	}
}
