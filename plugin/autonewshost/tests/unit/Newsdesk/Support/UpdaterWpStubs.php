<?php
// WordPress stand-ins for GitHubUpdaterTest. Every definition is guarded so other tests can bring their own.
if ( ! defined( 'ANH_ND_VERSION' ) ) {
	define( 'ANH_ND_VERSION', '1.6.0' );
}
if ( ! defined( 'ANH_ND_FILE' ) ) {
	define( 'ANH_ND_FILE', '/wp/plugins/autonewshost/autonewshost.php' );
}
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {}
}
$GLOBALS['anh_nd_wp'] = array(
	'transients' => array(),
	'can'        => true,
	'http'       => null,
	'http_calls' => 0,
	'updates'    => 0,
);
$anh_nd_stubs = array(
	'plugin_basename'            => function ( $f ) {
		return 'autonewshost/autonewshost.php';
	},
	'get_site_transient'         => function ( $k ) {
		return $GLOBALS['anh_nd_wp']['transients'][ $k ] ?? false;
	},
	'set_site_transient'         => function ( $k, $v, $ttl = 0 ) {
		$GLOBALS['anh_nd_wp']['transients'][ $k ] = $v;
		$GLOBALS['anh_nd_wp']['ttl'][ $k ]        = $ttl;
		return true;
	},
	'delete_site_transient'      => function ( $k ) {
		unset( $GLOBALS['anh_nd_wp']['transients'][ $k ] );
		return true;
	},
	'current_user_can'           => function ( $c ) {
		return $GLOBALS['anh_nd_wp']['can'];
	},
	'is_wp_error'                => function ( $x ) {
		return $x instanceof WP_Error;
	},
	'wp_remote_get'              => function ( $url, $args = array() ) {
		++$GLOBALS['anh_nd_wp']['http_calls'];
		return $GLOBALS['anh_nd_wp']['http'];
	},
	'wp_remote_retrieve_response_code' => function ( $r ) {
		return $r['code'];
	},
	'wp_remote_retrieve_header'  => function ( $r, $h ) {
		return $r['headers'][ $h ] ?? '';
	},
	'wp_remote_retrieve_body'    => function ( $r ) {
		return $r['body'];
	},
	'wp_update_plugins'          => function () {
		++$GLOBALS['anh_nd_wp']['updates'];
	},
	'admin_url'                  => function ( $p = '' ) {
		return 'https://example.com/wp-admin/' . $p;
	},
	'wp_nonce_url'               => function ( $u, $a ) {
		return $u . '&_wpnonce=abc';
	},
);
foreach ( $anh_nd_stubs as $anh_nd_name => $anh_nd_fn ) {
	if ( ! function_exists( $anh_nd_name ) ) {
		// phpcs:ignore Squiz.PHP.Eval.Discouraged
		eval( 'function ' . $anh_nd_name . '() { return call_user_func_array( $GLOBALS["anh_nd_stubs"]["' . $anh_nd_name . '"], func_get_args() ); }' );
	}
}
$GLOBALS['anh_nd_stubs'] = $anh_nd_stubs;
