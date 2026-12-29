<?php
/**
 * Switches the site to pretty permalinks, which /redaktion/ needs, for `wp eval-file`.
 * Without the argument "new", only a site set to "Plain" is changed.
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

global $wp_rewrite;

if ( 'new' !== ( $args[0] ?? '' ) && '' !== (string) get_option( 'permalink_structure' ) ) {
	return;
}

require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/misc.php';

// WP-CLI cannot see the modules of Apache; mod_rewrite is part of the image.
add_filter( 'got_rewrite', '__return_true' );

// First the rules, which touch only the section of WordPress in .htaccess, then the setting: If the
// file cannot be written, the links that work now stay.
$anh_before = $wp_rewrite->permalink_structure;

$wp_rewrite->permalink_structure = '/%postname%/';
if ( ! save_mod_rewrite_rules() ) {
	WP_CLI::error( '.htaccess is not writable.' );
}
$wp_rewrite->permalink_structure = $anh_before;
$wp_rewrite->set_permalink_structure( '/%postname%/' );
// WordPress builds its own rules anew on the next request, with everything all plugins register.
delete_option( 'rewrite_rules' );
echo 'changed';
