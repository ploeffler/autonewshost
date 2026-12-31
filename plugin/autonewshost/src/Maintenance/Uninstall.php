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
		self::remove_videos();
		self::remove_clips();
		self::remove_story_clips();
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
		delete_metadata( 'user', 0, $wpdb->prefix . 'anh_newsroom_roles', '', true ); // The name is in Roles\Assignments.

		foreach ( array( '', '_transient_', '_transient_timeout_' ) as $prefix ) {
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix . 'anh_' ) . '%' ) );
			array_map( 'delete_option', $names );
		}
		delete_site_transient( 'anh_latest_release' ); // Both names are in Update\GitHubUpdater.
		delete_site_transient( 'anh_update_check_last' );
		// Notes at pictures and logos that stay in the media library: where they came from and how they were made.
		// `_anh_fal_shelf_due` is written once more for each deleted person if the plugin was still loaded (WP-CLI).
		foreach ( array( '_anh_fal_shelf_due', '_anh_fal', '_anh_fal_address', 'anh_fal_job_id', '_anh_style_prompt', '_anh_webauftritt' ) as $key ) {
			delete_metadata( 'post', 0, $key, '', true );
		}
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( str_starts_with( (string) $hook, 'anh_' ) ) {
					wp_unschedule_hook( $hook );
				}
			}
		}
	}

	/**
	 * Own videos; the name is Video\Folder::NAME.
	 */
	private static function remove_videos(): void {
		$folder = wp_upload_dir( null, false )['basedir'] . '/anh-videos';
		if ( ! is_dir( $folder ) || is_link( $folder ) ) {
			return;
		}
		self::remove_files( $folder, '/^(?:[a-f0-9]{40}\.(?:mp4|webm|vtt)|index\.php|\.htaccess)$/D' );
		self::remove_if_empty( $folder );
	}

	/**
	 * Clips of the avatar service that are left while an episode is in progress. The place is that
	 * of Render\Avatar\Folder and can be changed with a filter, so only what that class has
	 * created is removed: folders with its names, and the files that close the folder. A folder
	 * somebody else has chosen stays.
	 */
	private static function remove_clips(): void {
		$default = wp_upload_dir( null, false )['basedir'] . '/anh-clips';
		$root    = rtrim( (string) apply_filters( 'anh_avatar_clips_dir', $default ), '/' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented in Render\Avatar\Folder.
		foreach ( array_unique( array( $default, $root ) ) as $folder ) {
			if ( '' === $folder || ! is_dir( $folder ) ) {
				continue;
			}
			foreach ( (array) scandir( $folder ) as $name ) {
				$episode = $folder . '/' . $name;
				if ( preg_match( '/^[a-f0-9]{32}$/D', (string) $name ) && is_dir( $episode ) && ! is_link( $episode ) ) {
					self::remove_files( $episode, '/./' );
					self::remove_if_empty( $episode );
				}
			}
			$lock = $folder . '/.htaccess';
			// Written by Render\Avatar\Folder together with an empty index.html.
			if ( is_file( $lock ) && "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" === file_get_contents( $lock ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- small local file.
				wp_delete_file( $lock );
				if ( is_file( $folder . '/index.html' ) && 0 === filesize( $folder . '/index.html' ) ) {
					wp_delete_file( $folder . '/index.html' );
				}
			}
			if ( $folder === $default ) {
				self::remove_if_empty( $folder );
			}
		}
	}

	/**
	 * Clips of single stories; the place is that of Clip\Files.
	 */
	private static function remove_story_clips(): void {
		$default = wp_upload_dir( null, false )['basedir'] . '/anh-meldungsclips';
		$root    = rtrim( (string) apply_filters( 'anh_meldung_clips_dir', $default ), '/' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented in Clip\Files.
		if ( ! is_dir( $root ) || is_link( $root ) ) {
			return;
		}
		foreach ( (array) scandir( $root ) as $name ) {
			$clip = $root . '/' . $name;
			if ( preg_match( '/^[a-f0-9]{32}$/D', (string) $name ) && is_dir( $clip ) && ! is_link( $clip ) ) {
				self::remove_files( $clip, '/./' );
				self::remove_if_empty( $clip );
			}
		}
		self::remove_files( $root, '/^(?:index\.html|\.htaccess)$/D' );
		if ( $root === $default ) {
			self::remove_if_empty( $root );
		}
	}

	/**
	 * Removes the files of a folder whose names fit.
	 *
	 * @param string $folder  Folder.
	 * @param string $pattern Pattern of the names.
	 */
	private static function remove_files( string $folder, string $pattern ): void {
		foreach ( (array) scandir( $folder ) as $name ) {
			if ( preg_match( $pattern, (string) $name ) && is_file( $folder . '/' . $name ) ) {
				wp_delete_file( $folder . '/' . $name );
			}
		}
	}

	/**
	 * Removes a folder unless something else lies in it.
	 *
	 * @param string $folder Folder.
	 */
	private static function remove_if_empty( string $folder ): void {
		if ( ! array_diff( (array) scandir( $folder ), array( '.', '..' ) ) ) {
			rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- own folder, empty now.
		}
	}
}
