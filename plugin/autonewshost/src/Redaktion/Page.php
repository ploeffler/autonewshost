<?php
/**
 * The page of the newsroom workspace.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Redaktion;

use Autonewshost\Design\Fonts;
use Autonewshost\Design\Settings;
use Autonewshost\Design\Workspace;
use Autonewshost\Disclosure\Label;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Newsroom;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Style\Store;

defined( 'ABSPATH' ) || exit;

/**
 * A complete HTML document of its own, without theme, admin bar and the scripts other plugins
 * add to the site. Shows the login form, a refusal or the application.
 */
final class Page {

	public const HANDLE = 'anh-redaktion';

	/**
	 * Script handle of the button "Test Telegram".
	 */
	public const TELEGRAM_TEST = 'anh-telegram-test';

	/**
	 * Address of the guide that explains the installation as an app, in German.
	 */
	public const GUIDE = 'https://github.com/ploeffler/autonewshost/blob/main/docs/redaktion-als-app.md';

	/**
	 * Parts that several areas use: files in assets/redaktion, loaded before the areas. A component
	 * adds its own part with the filter `anh_redaktion_parts`.
	 */
	private const PARTS = array( 'stile', 'einladungen', 'stimme', 'newsletter', 'rollen', 'studio-seite', 'studio-vorschau' );

	/**
	 * Pages of the area "sendungen" that stand in scripts of their own, each with the handle it
	 * needs before it: the page of one show and the page of one episode. Both are long, and both use
	 * the building blocks of the area (issue #677).
	 */
	private const PAGES = array(
		'sendung' => self::HANDLE . '-sendungen',
		'folge'   => self::HANDLE . '-sendung',
	);

	/**
	 * The parts, with those other components add.
	 *
	 * @return string[]
	 */
	private static function parts(): array {
		$added = apply_filters( 'anh_redaktion_parts', array() );
		$parts = self::PARTS;
		foreach ( is_array( $added ) ? $added : array() as $part ) {
			if ( is_string( $part ) && preg_match( '/^[a-z0-9-]+$/', $part ) && ! in_array( $part, $parts, true ) ) {
				$parts[] = $part;
			}
		}
		return $parts;
	}

	/**
	 * Sends the page.
	 */
	public static function send(): void {
		$user = wp_get_current_user();
		if ( $user->exists() ) {
			switch_to_user_locale( $user->ID );
		}
		nocache_headers();
		send_frame_options_header();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: same-origin' );
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		status_header( $user->exists() && ! $user->has_cap( Capabilities::VIEW ) ? 403 : 200 );
		self::render( $user );
	}

	/**
	 * Prints the document for a user.
	 *
	 * @param \WP_User $user Current user, not existing for visitors.
	 */
	public static function render( \WP_User $user ): void {
		self::register_assets();
		self::document(
			self::title(),
			get_language_attributes(),
			static function () use ( $user ): void {
				if ( $user->has_cap( Capabilities::VIEW ) ) {
					self::app( $user );
				} elseif ( $user->exists() ) {
					self::refusal();
				} else {
					self::login();
				}
			},
			array( self::class, 'app_head' )
		);
	}

	/**
	 * Prints a page in the look of the workspace. Einladung\Page uses it too.
	 *
	 * @param string        $title      Title.
	 * @param string        $attributes Escaped attributes of the element html.
	 * @param callable      $body       Prints the content.
	 * @param callable|null $head       Prints further elements of the head, such as the manifest.
	 */
	public static function document( string $title, string $attributes, callable $body, ?callable $head = null ): void {
		self::register_style();
		?>
<!DOCTYPE html>
<html <?php echo $attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller. ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $title ); ?></title>
	<link rel="icon" href="<?php echo esc_url( plugins_url( 'assets/branding/favicon.ico', ANH_FILE ) ); ?>">
		<?php
		if ( null !== $head ) {
			$head();
		}
		self::styles();
		?>
</head>
<body class="anh-r<?php echo Workspace::active() ? ' is-website-style' : ''; ?>">
		<?php $body(); ?>
</body>
</html>
		<?php
	}

	/**
	 * What the browser needs to offer the workspace as an app: manifest, icons and colours.
	 */
	public static function app_head(): void {
		?>
	<link rel="manifest" href="<?php echo esc_url( Manifest::url() ); ?>">
	<link rel="apple-touch-icon" sizes="<?php echo esc_attr( Manifest::TOUCH_SIZE . 'x' . Manifest::TOUCH_SIZE ); ?>" href="<?php echo esc_url( Manifest::touch_icon() ); ?>">
	<meta name="theme-color" content="<?php echo esc_attr( Manifest::THEME_COLOR ); ?>">
	<meta name="mobile-web-app-capable" content="yes">
	<meta name="apple-mobile-web-app-capable" content="yes">
	<meta name="apple-mobile-web-app-title" content="<?php echo esc_attr( self::station_name() ); ?>">
	<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
		<?php
	}

	/**
	 * Prints the stylesheets, with the look of the website if that was chosen.
	 */
	private static function styles(): void {
		$css = Workspace::css();
		if ( '' !== $css ) {
			wp_styles()->add_data( self::HANDLE, 'after', array( $css ) );
		}
		wp_styles()->do_items( array( self::HANDLE ) );
		if ( Workspace::active() && Settings::THEME === Settings::get()['font'] ) {
			$faces = Fonts::faces();
			if ( $faces ) {
				wp_print_font_faces( $faces );
			}
		}
	}

	/**
	 * What the scripts need to know.
	 *
	 * @param \WP_User $user User with access.
	 * @return array<string,mixed>
	 */
	public static function settings( \WP_User $user ): array {
		$areas = array();
		foreach ( Areas::of_user( $user->ID ) as $key => $area ) {
			$areas[] = array(
				'key'   => $key,
				'title' => $area['title'],
				'nav'   => $area['nav'],
			);
		}
		$actor     = Actor::real( $user->ID );
		$newsrooms = array_filter( Repository::all(), static fn( Newsroom $newsroom ): bool => Matrix::allowed( $actor, Capabilities::VIEW, $newsroom->id ) );
		return array(
			'title'     => self::title(),
			'station'   => self::station_name(),
			'areas'     => $areas,
			'newsrooms' => array_values(
				array_map(
					static fn( Newsroom $newsroom ): array => array(
						'id'   => $newsroom->id,
						'name' => $newsroom->name,
					),
					$newsrooms
				)
			),
			'can'       => array_values( array_filter( Capabilities::all(), static fn( string $cap ): bool => $user->has_cap( $cap ) ) ),
			'website'   => Workspace::active(),
			'user'      => $user->display_name,
			'links'     => array(
				'home'     => home_url( '/' ),
				'install'  => self::GUIDE,
				'login'    => Address::url(),
				'logout'   => html_entity_decode( wp_logout_url( Address::url() ), ENT_QUOTES ),
				'password' => wp_lostpassword_url( Address::url() ),
				'admin'    => Module::works_here( $user ) ? '' : admin_url(),
			),
		);
	}

	/**
	 * The application. The AI notice is printed here, outside the part the scripts control, and
	 * there is no option or filter for it.
	 *
	 * @param \WP_User $user User with access.
	 */
	private static function app( \WP_User $user ): void {
		?>
	<div id="anh-redaktion"><p class="anh-r-loading"><?php esc_html_e( 'Loading …', 'autonewshost' ); ?></p></div>
	<noscript><p class="anh-r-note is-error"><?php esc_html_e( 'The newsroom needs JavaScript.', 'autonewshost' ); ?></p></noscript>
	<footer class="anh-r-ai"><?php echo esc_html( Label::for( Label::KIND_POST, array( 'language' => determine_locale() ) )['description'] ); ?></footer>
		<?php
		wp_add_inline_script(
			self::HANDLE,
			'window.anhRedaktionSettings = ' . wp_json_encode( self::settings( $user ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
		$handles = array( self::HANDLE );
		foreach ( array( ...self::parts(), ...array_keys( Areas::of_user( $user->ID ) ) ) as $key ) {
			$handles[] = self::HANDLE . '-' . $key;
		}
		// The pages of the area "sendungen" belong to that area; without it they are not loaded.
		if ( in_array( self::HANDLE . '-sendungen', $handles, true ) ) {
			foreach ( array_keys( self::PAGES ) as $page ) {
				$handles[] = self::HANDLE . '-' . $page;
			}
		}
		$handles[] = self::HANDLE . '-app';
		wp_scripts()->do_items( $handles );
	}

	/**
	 * The login form. It is sent to WordPress, so protection added by other plugins applies, and
	 * a wrong password shows the login page of WordPress, which leads back here.
	 */
	private static function login(): void {
		self::box_start();
		wp_login_form( array( 'redirect' => Address::url() ) );
		?>
		<p><a href="<?php echo esc_url( wp_lostpassword_url( Address::url() ) ); ?>"><?php esc_html_e( 'Lost your password?', 'autonewshost' ); ?></a></p>
		<?php
		self::box_end();
	}

	/**
	 * Logged in, but without a newsroom role.
	 */
	private static function refusal(): void {
		self::box_start();
		?>
		<p><?php esc_html_e( 'Your account has no access to the newsroom. Ask an administrator for a role.', 'autonewshost' ); ?></p>
		<p><a href="<?php echo esc_url( wp_logout_url( Address::url() ) ); ?>"><?php esc_html_e( 'Log out', 'autonewshost' ); ?></a></p>
		<?php
		self::box_end();
	}

	/**
	 * Opens the box of the pages without application.
	 *
	 * @param string $title Heading, empty for the name of the workspace.
	 */
	public static function box_start( string $title = '' ): void {
		?>
	<main class="anh-r-login">
		<img src="<?php echo esc_url( plugins_url( 'assets/branding/logo.png', ANH_FILE ) ); ?>" alt="Autonewshost" width="240" height="81">
		<h1><?php echo esc_html( '' === $title ? self::title() : $title ); ?></h1>
		<?php
	}

	/**
	 * Closes the box.
	 */
	public static function box_end(): void {
		?>
		<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Back to the website', 'autonewshost' ); ?></a></p>
	</main>
		<?php
	}

	/**
	 * Name of the station: the one of the active station style, without it the title of the
	 * website, without that the name of the plugin. A draft of the style does not count.
	 */
	public static function station_name(): string {
		$names = array(
			(string) ( Store::active()['name'] ?? '' ),
			(string) get_bloginfo( 'name' ),
		);
		foreach ( $names as $name ) {
			// Both are stored with entities; the page and the script escape for themselves.
			$name = trim( wp_specialchars_decode( $name, ENT_QUOTES ) );
			if ( '' !== $name ) {
				return $name;
			}
		}
		return 'autonewshost';
	}

	/**
	 * Name of the workspace. The manifest uses it as the name of the app.
	 */
	public static function title(): string {
		/* translators: %s: name of the station. */
		return sprintf( __( 'Newsroom of %s', 'autonewshost' ), self::station_name() );
	}

	/**
	 * Registers the button "Test Telegram", which the page in the backend uses too.
	 */
	public static function register_telegram_test(): void {
		wp_register_script( self::TELEGRAM_TEST, plugins_url( 'assets/redaktion/telegram-test.js', ANH_FILE ), array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ), ANH_VERSION, true );
		wp_set_script_translations( self::TELEGRAM_TEST, 'autonewshost', ANH_DIR . 'languages' );
	}

	/**
	 * Registers the stylesheet.
	 */
	private static function register_style(): void {
		wp_register_style( self::HANDLE, plugins_url( 'assets/redaktion/redaktion.css', ANH_FILE ), array( 'wp-components' ), ANH_VERSION );
	}

	/**
	 * Registers the scripts: the shared parts first, then the areas, the frame last.
	 */
	private static function register_assets(): void {
		$url = plugins_url( 'assets/redaktion/', ANH_FILE );
		self::register_telegram_test();
		wp_register_script( self::HANDLE, $url . 'bausteine.js', array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-date', 'wp-i18n', self::TELEGRAM_TEST ), ANH_VERSION, true );
		$scripts = array( self::HANDLE );
		foreach ( array( ...self::parts(), ...array_keys( Areas::all() ) ) as $key ) {
			$scripts[] = self::HANDLE . '-' . $key;
			wp_register_script( self::HANDLE . '-' . $key, $url . $key . '.js', array( self::HANDLE ), ANH_VERSION, true );
		}
		foreach ( self::PAGES as $page => $after ) {
			$scripts[] = self::HANDLE . '-' . $page;
			wp_register_script( self::HANDLE . '-' . $page, $url . $page . '.js', array( $after ), ANH_VERSION, true );
		}
		$scripts[] = self::HANDLE . '-app';
		wp_register_script( self::HANDLE . '-app', $url . 'app.js', array( self::HANDLE ), ANH_VERSION, true );
		foreach ( $scripts as $handle ) {
			wp_set_script_translations( $handle, 'autonewshost', ANH_DIR . 'languages' );
		}
	}
}
