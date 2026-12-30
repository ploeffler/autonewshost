<?php
// WordPress admin stand-ins for ConnectionsPageTest. Every definition is guarded.
if ( ! defined( 'ANH_ND_FILE' ) ) {
	define( 'ANH_ND_FILE', '/wp/plugins/autonewshost/autonewshost.php' );
}
if ( ! defined( 'ANH_ND_VERSION' ) ) {
	define( 'ANH_ND_VERSION', '1.6.0' );
}
$GLOBALS['anh_nd_admin_stubs'] = array(
	'current_user_can'  => static fn( $c ) => $GLOBALS['anh_nd_wp']['can'] ?? true,
	'get_transient'     => static fn( $k ) => false,
	'delete_transient'  => static fn( $k ) => true,
	'set_transient'     => static fn( $k, $v, $t = 0 ) => true,
	'plugins_url'       => static fn( $p = '', $f = '' ) => 'https://example.com/wp-content/plugins/autonewshost/' . $p,
	'admin_url'         => static fn( $p = '' ) => 'https://example.com/wp-admin/' . $p,
	'wp_nonce_field'    => static function ( $a = '' ) {
		echo '<input type="hidden" name="_wpnonce" value="nonce">';
	},
	'submit_button'     => static function ( $text = '', $type = 'primary', $name = 'submit' ) {
		echo '<button type="submit" class="button ' . htmlspecialchars( (string) $type ) . '">' . htmlspecialchars( (string) $text ) . '</button>';
	},
	'selected'          => static function ( $a, $b = true ) {
		echo (string) $a === (string) $b ? ' selected="selected"' : '';
	},
	'checked'           => static function ( $a, $b = true ) {
		echo (string) $a === (string) $b ? ' checked="checked"' : '';
	},
	'disabled'          => static function ( $a, $b = true ) {
		echo (string) $a === (string) $b ? ' disabled="disabled"' : '';
	},
	'esc_html_e'        => static function ( $t, $d = null ) {
		echo htmlspecialchars( (string) $t, ENT_QUOTES );
	},
	'esc_attr_e'        => static function ( $t, $d = null ) {
		echo htmlspecialchars( (string) $t, ENT_QUOTES );
	},
	'sanitize_text_field' => static fn( $t ) => trim( strip_tags( (string) $t ) ),
	'esc_url_raw'       => static fn( $u ) => filter_var( trim( (string) $u ), FILTER_VALIDATE_URL ) ? trim( (string) $u ) : '',
	'wp_unslash'        => static fn( $v ) => $v,
	'sanitize_key'      => static fn( $k ) => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ),
);
foreach ( $GLOBALS['anh_nd_admin_stubs'] as $anh_nd_name => $anh_nd_fn ) {
	if ( ! function_exists( $anh_nd_name ) ) {
		eval( 'function ' . $anh_nd_name . '( ...$a ) { return ( $GLOBALS["anh_nd_admin_stubs"]["' . $anh_nd_name . '"] )( ...$a ); }' );
	}
}
