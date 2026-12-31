<?php
// Queue-based HTTP stand-ins for driver tests. Responses: array{code,headers,body} or WP_Error.
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public function __construct( private string $code = '', private string $message = '' ) {}
		public function get_error_message() {
			return $this->message;
		}
	}
}
$GLOBALS['anh_nd_http_queue'] = array();
$GLOBALS['anh_nd_http_log']   = array();
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $x ) {
		return $x instanceof WP_Error;
	}
}
if ( ! function_exists( 'anh_nd_http_next' ) ) {
	function anh_nd_http_next( $method, $url, $args ) {
		$GLOBALS['anh_nd_http_log'][] = array( $method, $url, $args );
		return array_shift( $GLOBALS['anh_nd_http_queue'] ) ?? new WP_Error( 'empty', 'no response queued' );
	}
}
if ( ! function_exists( 'wp_safe_remote_post' ) ) {
	function wp_safe_remote_post( $url, $args = array() ) {
		if ( str_starts_with( $url, 'https://mcp.fal.ai/' ) ) {
			return new WP_Error( 'no_mcp', 'no MCP server here' ); // Orders then take the queue, see McpJobs.
		}
		return anh_nd_http_next( 'POST', $url, $args );
	}
}
if ( ! function_exists( 'wp_safe_remote_get' ) ) {
	function wp_safe_remote_get( $url, $args = array() ) {
		return anh_nd_http_next( 'GET', $url, $args );
	}
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $r ) {
		return $r['code'];
	}
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $r ) {
		return $r['body'];
	}
}
