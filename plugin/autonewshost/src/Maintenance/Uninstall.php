<?php
/**
 * Removes the content of the plugin when it is uninstalled.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Maintenance;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the post types are not registered during uninstall.

/**
 * Loaded by uninstall.php, only if "Remove data when uninstalling" is on, so it must not
 * depend on other classes. Removes every post of an `anh_` type (shows, episodes,
 * newsrooms, staff, schedules and later ones), the media the plugin has stored, the
 * service accounts, and all `anh_` options, user data and scheduled runs.
 */
final class Uninstall {

	/**
	 * Removes everything. There is no way back.
	 */
	public static function run(): void {
		global $wpdb;
		$files = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", '_anh_episode_id' ) );
		foreach ( array_filter( array_map( 'intval', $files ) ) as $id ) {
			if ( 'attachment' === get_post_type( $id ) ) {
				wp_delete_attachment( $id, true );
			}
		}
		// Test videos of the assistant "Create anchor"; the name is Anchor\TestVideo::FOLDER.
		$folder = wp_upload_dir( null, false )['basedir'] . '/anh-anchor';
		if ( is_dir( $folder ) ) {
			array_map( 'wp_delete_file', array_merge( (array) glob( $folder . '/*' ), array( $folder . '/.htaccess' ) ) );
			rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- own folder, empty now.
		}
		$posts = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type LIKE %s", $wpdb->esc_like( 'anh_' ) . '%' ) );
		foreach ( array_filter( array_map( 'intval', $posts ) ) as $id ) {
			wp_delete_post( $id, true );
		}

		$users = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s", 'anh_virtual_actor' ) );
		foreach ( array_filter( array_map( 'intval', $users ) ) as $id ) {
			$user = get_userdata( $id );
			// Only accounts the plugin has created itself.
			if ( $user && str_starts_with( $user->user_login, 'anh_virtual_actor_' ) ) {
				require_once ABSPATH . 'wp-admin/includes/user.php';
				wp_delete_user( $id );
			}
		}
		delete_metadata( 'user', 0, 'anh_newsrooms', '', true );

		foreach ( array( '', '_transient_', '_transient_timeout_' ) as $prefix ) {
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix . 'anh_' ) . '%' ) );
			array_map( 'delete_option', $names );
		}
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( str_starts_with( (string) $hook, 'anh_' ) ) {
					wp_unschedule_hook( $hook );
				}
			}
		}
	}
}
