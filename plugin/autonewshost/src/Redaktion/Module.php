<?php
/**
 * Wires the newsroom workspace into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Redaktion;

use Autonewshost\Newsdesk;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the workspace and keeps newsroom roles in it instead of wp-admin. The latter is for
 * convenience, not for protection: rights are checked by every action itself.
 */
final class Module {

	/**
	 * Files of wp-admin that serve requests of other pages.
	 */
	private const ENDPOINTS = array( 'admin-ajax.php', 'admin-post.php', 'async-upload.php' );

	/**
	 * Hooks everything. While Cross-Source Fact Check is active, people go on working in
	 * wp-admin as in version 1.0; the workspace is only an addition then.
	 */
	public static function register(): void {
		add_filter( 'do_parse_request', array( self::class, 'serve' ), 1 );
		if ( class_exists( Setup::class ) ) {
			Setup::register();
		}
		if ( Newsdesk\Module::blocked() ) {
			return;
		}
		add_filter( 'login_redirect', array( self::class, 'after_login' ), 20, 3 );
		add_filter( 'show_admin_bar', array( self::class, 'admin_bar' ), 20 );
		// Before wp-admin checks the rights of the single page and stops with an error.
		add_action( 'wp_loaded', array( self::class, 'leave_admin' ) );
	}

	/**
	 * Whether a user works in the workspace only. Operations keep wp-admin, where connections
	 * and maintenance are, and so does everybody who edits content of the site itself.
	 *
	 * @param \WP_User $user User.
	 */
	public static function works_here( \WP_User $user ): bool {
		return $user->has_cap( Capabilities::VIEW )
			&& ! $user->has_cap( Capabilities::MANAGE_SETTINGS )
			&& ! $user->has_cap( 'manage_options' )
			&& ! $user->has_cap( 'edit_posts' );
	}

	/**
	 * Filter `do_parse_request`: answers a request for the workspace.
	 *
	 * @param mixed $parse Whether WordPress goes on with the request.
	 * @return mixed
	 */
	public static function serve( $parse ) {
		if ( ! Address::requested() ) {
			return $parse;
		}
		Page::send();
		exit;
	}

	/**
	 * Filter `login_redirect`: newsroom roles land in the workspace unless they were on the way
	 * to a page of the site.
	 *
	 * @param mixed $target    Where WordPress would go.
	 * @param mixed $requested Where the login form was asked to go.
	 * @param mixed $user      WP_User or WP_Error.
	 * @return mixed
	 */
	public static function after_login( $target, $requested, $user ) {
		if ( ! $user instanceof \WP_User || ! self::works_here( $user ) ) {
			return $target;
		}
		return '' === (string) $requested || str_starts_with( (string) $requested, admin_url() ) ? Address::url() : $target;
	}

	/**
	 * Filter `show_admin_bar`.
	 *
	 * @param mixed $show Previous decision.
	 * @return mixed
	 */
	public static function admin_bar( $show ) {
		return self::works_here( wp_get_current_user() ) ? false : $show;
	}

	/**
	 * Sends newsroom roles from wp-admin to the workspace.
	 */
	public static function leave_admin(): void {
		global $pagenow;
		if ( ! is_admin() || wp_doing_ajax() || in_array( $pagenow, self::ENDPOINTS, true ) || ! self::works_here( wp_get_current_user() ) ) {
			return;
		}
		wp_safe_redirect( Address::url() );
		exit;
	}
}
