<?php
/**
 * Admin menu registry.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Settings\Page;

defined( 'ABSPATH' ) || exit;

/**
 * Top-level menu "Autonewshost". Other components add pages with the filter
 * `anh_admin_pages`.
 */
final class Menu {

	public const SLUG = 'autonewshost';

	/**
	 * Hooks the menu.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		Branding::register();
	}

	/**
	 * Pages of the menu, the settings page first.
	 *
	 * Each page is `array( 'title' => string, 'capability' => string, 'callback' => callable )`
	 * under a unique slug. The filter `anh_admin_pages` receives and returns this list.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages(): array {
		$pages = array(
			self::SLUG => array(
				'title'      => __( 'Settings', 'autonewshost' ),
				'capability' => 'manage_options',
				'callback'   => array( Page::class, 'render' ),
			),
		);
		$extra = apply_filters( 'anh_admin_pages', array() );
		if ( is_array( $extra ) ) {
			foreach ( $extra as $slug => $page ) {
				if ( is_string( $slug ) && self::SLUG !== $slug && is_array( $page ) && ! empty( $page['title'] ) && ! empty( $page['callback'] ) ) {
					$page['capability'] = isset( $page['capability'] ) ? (string) $page['capability'] : 'manage_options';
					$pages[ $slug ]     = $page;
				}
			}
		}
		return $pages;
	}

	/**
	 * Adds the top-level menu and its submenus. While the newsdesk runs, its pages come first
	 * and have made the menu already.
	 */
	public static function add_menu(): void {
		global $menu;
		$pages = self::pages();
		$first = $pages[ self::SLUG ];
		if ( ! in_array( self::SLUG, array_column( (array) $menu, 2 ), true ) ) {
			add_menu_page(
				__( 'Autonewshost', 'autonewshost' ),
				__( 'Autonewshost', 'autonewshost' ),
				$first['capability'],
				self::SLUG,
				$first['callback'],
				Branding::icon_url()
			);
		}
		foreach ( $pages as $slug => $page ) {
			add_submenu_page( self::SLUG, (string) $page['title'], (string) $page['title'], (string) $page['capability'], $slug, $page['callback'] );
		}
	}
}
