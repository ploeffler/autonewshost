<?php
/**
 * The way from the website to the newsroom workspace.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Design;

use Autonewshost\Redaktion\Address;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Only for users with access: an entry in the admin bar, or a small link for the newsroom roles,
 * which have no admin bar. Visitors never get it.
 */
final class WorkspaceLink {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'admin_bar_menu', array( self::class, 'admin_bar' ), 35 );
		add_action( 'wp_footer', array( self::class, 'footer' ) );
	}

	/**
	 * Action `admin_bar_menu`.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( $bar ): void {
		if ( is_admin() || ! current_user_can( Capabilities::VIEW ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'anh-newsroom',
				'title' => esc_html__( 'Newsroom', 'autonewshost' ),
				'href'  => Address::url(),
			)
		);
	}

	/**
	 * Action `wp_footer`.
	 */
	public static function footer(): void {
		if ( is_admin_bar_showing() || is_customize_preview() || ! current_user_can( Capabilities::VIEW ) ) {
			return;
		}
		printf(
			'<a href="%1$s" style="position:fixed;z-index:9999;left:12px;bottom:12px;padding:10px 16px;border-radius:99px;background:#0b1b2c;color:#fff;font:600 15px/1.5 system-ui,sans-serif;text-decoration:none">%2$s</a>',
			esc_url( Address::url() ),
			esc_html__( 'Newsroom', 'autonewshost' )
		);
	}
}
