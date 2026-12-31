<?php
/**
 * Address of the newsroom workspace.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Redaktion;

defined( 'ABSPATH' ) || exit;

/**
 * `/redaktion/`, or `/?anh_redaktion=1` where that address is not available: without pretty
 * permalinks, or when the site has a public page of its own there. The second form always works.
 */
final class Address {

	public const SLUG  = 'redaktion';
	public const QUERY = 'anh_redaktion';

	/**
	 * Where the workspace is.
	 *
	 * @param string $path Place in the workspace, such as "meldungen/12".
	 */
	public static function url( string $path = '' ): string {
		$url = self::pretty() ? self::scope() : add_query_arg( self::QUERY, '1', home_url( '/' ) );
		return $url . ( '' === $path ? '' : '#/' . $path );
	}

	/**
	 * The part of the site the installed app covers. With the second form it is the whole site,
	 * because a scope cannot carry a query.
	 */
	public static function scope(): string {
		return self::pretty() ? home_url( '/' . self::SLUG . '/' ) : home_url( '/' );
	}

	/**
	 * Whether the current request asks for the workspace.
	 */
	public static function requested(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only opens a page.
		if ( isset( $_GET[ self::QUERY ] ) ) {
			return true;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$own  = (string) wp_parse_url( home_url( '/' . self::SLUG ), PHP_URL_PATH );
		return untrailingslashit( $path ) === $own && self::pretty();
	}

	/**
	 * Whether `/redaktion/` reaches WordPress and is free.
	 */
	private static function pretty(): bool {
		global $wp_rewrite;
		if ( ! $wp_rewrite->using_permalinks() || $wp_rewrite->using_index_permalinks() ) {
			return false;
		}
		$page = get_page_by_path( self::SLUG );
		return ! $page || 'publish' !== $page->post_status;
	}
}
