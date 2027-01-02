<?php
/**
 * Removes what the partner newsrooms have stored when the plugin is uninstalled.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Partner;

defined( 'ABSPATH' ) || exit;

/**
 * Loaded by uninstall.php, only if "Remove data when uninstalling" is on, so it must not depend on
 * other classes: the table of the decisions about the texts of the partners, and the option that
 * keeps its version (the names are Inbox::table() and Inbox::OPTION). The partners themselves are
 * posts of the plugin and go with them.
 */
final class Uninstall {

	/**
	 * Removes the table of the inbox. There is no way back.
	 */
	public static function run(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, fixed name.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}anh_partner_items" );
		delete_option( 'anh_partner_db_version' );
	}
}
