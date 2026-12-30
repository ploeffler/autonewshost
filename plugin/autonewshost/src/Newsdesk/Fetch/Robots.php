<?php
/**
 * robots.txt check before an article page is downloaded.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Fetch;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal robots.txt parser (groups, Allow, Disallow, * and $, longest match wins).
 */
final class Robots {

	public const AGENT = 'autonewshost';

	/**
	 * Whether a path may be fetched under a robots.txt.
	 *
	 * @param string $robots robots.txt content ("" = no restrictions).
	 * @param string $path   Path with query.
	 * @param string $agent  Our user agent token.
	 */
	public static function allows( string $robots, string $path, string $agent = self::AGENT ): bool {
		$agent  = strtolower( $agent );
		$groups = array();
		$names  = array();
		$open   = false;
		foreach ( preg_split( '/\R/', $robots ) ?: array() as $line ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
			if ( ! preg_match( '/^([A-Za-z-]+)\s*:\s*(.*)$/', $line, $m ) ) {
				continue;
			}
			$key   = strtolower( $m[1] );
			$value = trim( $m[2] );
			if ( 'user-agent' === $key ) {
				if ( $open ) {
					$names = array();
					$open  = false;
				}
				$names[] = strtolower( $value );
				continue;
			}
			if ( ! in_array( $key, array( 'allow', 'disallow' ), true ) ) {
				continue;
			}
			$open = true;
			foreach ( $names as $name ) {
				$groups[ $name ][] = array( $key, $value );
			}
		}
		$rules = $groups[ $agent ] ?? array();
		if ( ! $rules ) {
			foreach ( $groups as $name => $list ) {
				if ( '*' !== $name && '' !== $name && str_contains( $agent, $name ) ) {
					$rules = $list;
					break;
				}
			}
		}
		$rules = $rules ?: ( $groups['*'] ?? array() );
		$best  = -1;
		$allow = true;
		foreach ( $rules as [ $type, $pattern ] ) {
			if ( '' === $pattern ) {
				continue;
			}
			$regex = '#^' . str_replace( array( '\*', '\$' ), array( '.*', '$' ), preg_quote( $pattern, '#' ) ) . '#';
			if ( preg_match( $regex, $path ) && strlen( $pattern ) >= $best ) {
				$allow = ( 'allow' === $type ) || ( strlen( $pattern ) === $best && $allow );
				$best  = strlen( $pattern );
			}
		}
		return $allow;
	}

	/**
	 * Crawl delay in seconds the robots.txt asks for our agent (0 = none).
	 *
	 * @param string $robots robots.txt content.
	 * @param string $agent  Our user agent token.
	 */
	public static function crawl_delay( string $robots, string $agent = self::AGENT ): float {
		$names = array();
		$open  = false;
		$delay = array();
		foreach ( preg_split( '/\R/', $robots ) ?: array() as $line ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
			if ( ! preg_match( '/^([A-Za-z-]+)\s*:\s*(.*)$/', $line, $m ) ) {
				continue;
			}
			$key = strtolower( $m[1] );
			if ( 'user-agent' === $key ) {
				if ( $open ) {
					$names = array();
					$open  = false;
				}
				$names[] = strtolower( trim( $m[2] ) );
				continue;
			}
			$open = true;
			if ( 'crawl-delay' === $key && is_numeric( trim( $m[2] ) ) ) {
				foreach ( $names as $name ) {
					$delay[ $name ] = (float) trim( $m[2] );
				}
			}
		}
		return max( 0.0, $delay[ strtolower( $agent ) ] ?? $delay['*'] ?? 0.0 );
	}

	/**
	 * robots.txt of the host of a URL, cached for a day. Unreachable or missing
	 * robots.txt gives "" (no restrictions); null means server trouble: do not fetch now.
	 *
	 * @param string $url Any address of the host.
	 */
	public static function for_host( string $url ): ?string {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return null;
		}
		$origin = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		$key    = 'anh_nd_robots_' . md5( $origin );
		$body   = get_transient( $key );
		if ( false === $body ) {
			$address = $origin . '/robots.txt';
			for ( $hop = 0; $hop <= 5; $hop++ ) {
				$response = wp_safe_remote_get(
					$address,
					array(
						'timeout'             => 8,
						'redirection'         => 0,
						'limit_response_size' => 500000,
						'user-agent'          => 'Autonewshost/' . ANH_ND_VERSION . ' (WordPress; article text)',
					)
				);
				$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
				$location = $code >= 300 && $code < 400 ? (string) wp_remote_retrieve_header( $response, 'location' ) : '';
				$address  = Url::absolute( $address, $location );
				// Every new address is checked before it is asked.
				if ( '' === $location || ! Url::allowed( $address, true ) ) {
					break;
				}
			}
			$body = '';
			if ( ! is_wp_error( $response ) ) {
				$code = (int) wp_remote_retrieve_response_code( $response );
				if ( 200 === $code ) {
					$body = (string) wp_remote_retrieve_body( $response );
				} elseif ( $code >= 500 ) {
					return null;
				}
			}
			set_transient( $key, $body, DAY_IN_SECONDS );
		}
		return (string) $body;
	}

	/**
	 * Whether the page at a URL may be fetched; the robots.txt of the host is
	 * cached for a day. Unreachable or missing robots.txt does not block.
	 *
	 * @param string $url Article URL.
	 */
	public static function url_allowed( string $url ): bool {
		$parts = wp_parse_url( $url );
		$body  = self::for_host( $url );
		if ( null === $body || empty( $parts['host'] ) ) {
			return false;
		}
		$path = ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		return self::allows( $body, '' === $path ? '/' : $path );
	}
}
