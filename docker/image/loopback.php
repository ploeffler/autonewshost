<?php
/**
 * Plugin Name: Autonewshost Stack
 * Description: Belongs to the Docker stack and is replaced on every start of the container.
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

if ( getenv( 'ANH_STACK' ) ) {
	// Requests of the site to itself: its public address may lead nowhere inside the container
	// (localhost), so they go straight to the service caddy. Name and certificate stay the same.
	add_action(
		'http_api_curl',
		static function ( $handle, $args, $url ): void {
			$home = wp_parse_url( home_url() );
			$to   = wp_parse_url( $url );
			if ( isset( $home['host'], $to['host'] ) && 'https' === ( $to['scheme'] ?? '' ) && $home['host'] === $to['host'] && ( $home['port'] ?? 443 ) === ( $to['port'] ?? 443 ) ) {
				curl_setopt( $handle, CURLOPT_CONNECT_TO, array( '::caddy:443' ) );
			}
		},
		10,
		3
	);
	// The service cron starts the runs. A visit would only mark a run as begun.
	add_filter( 'pre_option_anh_nd_trigger_on_visit', '__return_zero' );
	add_filter( 'pre_option_factchecker_trigger_on_visit', '__return_zero' );
}
