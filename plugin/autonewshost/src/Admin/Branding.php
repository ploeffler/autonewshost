<?php
/**
 * Logo and menu icon in the admin.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the menu icon and, above every page of the Autonewshost menu, the logo.
 */
final class Branding {

	/**
	 * Hooks the output.
	 */
	public static function register(): void {
		add_action( 'admin_head', array( self::class, 'styles' ) );
		add_action( 'in_admin_header', array( self::class, 'header' ) );
	}

	/**
	 * Address of the menu icon.
	 */
	public static function icon_url(): string {
		return plugins_url( 'assets/branding/menu-icon.png', ANH_FILE );
	}

	/**
	 * The icon file has twice the size it is shown in.
	 */
	public static function styles(): void {
		echo '<style>#toplevel_page_' . esc_attr( Menu::SLUG ) . ' .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;opacity:1}'
			. '.anh-brand{margin:16px 20px 0 2px}.anh-brand img{display:block;height:48px;width:auto}</style>';
	}

	/**
	 * The logo above the own pages of the plugin.
	 */
	public static function header(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether to show a logo.
		if ( '' === $page || ! isset( Menu::pages()[ $page ] ) ) {
			return;
		}
		echo '<div class="anh-brand"><img src="' . esc_url( plugins_url( 'assets/branding/logo.png', ANH_FILE ) ) . '" alt="Autonewshost" /></div>';
	}
}
