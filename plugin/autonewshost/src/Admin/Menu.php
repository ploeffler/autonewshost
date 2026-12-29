<?php
/**
 * Admin menu.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * The one menu entry of the plugin. Its page is Backend.
 */
final class Menu {

	/**
	 * Hooks the menu.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( Backend::class, 'assets' ) );
		add_filter( 'admin_body_class', array( Backend::class, 'body_class' ) );
		Branding::register();
		OldAddresses::register();
	}

	/**
	 * Adds the entry.
	 */
	public static function add_menu(): void {
		add_menu_page( 'AutoNewsHost', 'AutoNewsHost', Backend::capability(), Backend::SLUG, array( Backend::class, 'render' ), Branding::icon_url() );
	}
}
