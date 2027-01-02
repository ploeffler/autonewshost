<?php
/**
 * Runs when the plugin is deleted. Removes data only if the setting
 * "Remove data when uninstalling the plugin" is on.
 *
 * @package Autonewshost
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$anh_settings = get_option( 'anh_settings', array() );
if ( is_array( $anh_settings ) && ! empty( $anh_settings['delete_data_on_uninstall'] ) ) {
	require_once __DIR__ . '/src/Data/Schema.php';
	\Autonewshost\Data\Schema::drop_tables();
	require_once __DIR__ . '/src/Roles/Installer.php';
	\Autonewshost\Roles\Installer::remove();
	delete_option( 'anh_settings' );
	delete_option( 'anh_feeds' );
	// Telegram: encrypted bot token and chats.
	delete_option( 'anh_telegram' );
	// Repetition locks of the social posts.
	delete_option( 'anh_social_history' );
	// Avatar service: encrypted key and limit.
	delete_option( 'anh_avatar' );
	delete_option( 'anh_sandbox' );
	delete_option( 'anh_sandbox_anthropic' );
	delete_option( 'anh_sandbox_anthropic_shared' );
	delete_option( 'anh_sandbox_openai' );
	// How far setting up the sandbox of a provider went. What stands there stays.
	foreach ( array( 'anthropic', 'openai' ) as $anh_sandbox_driver ) {
		delete_option( 'anh_sandbox_prepare_' . $anh_sandbox_driver );
	}
	// Scripts of episodes, and why stories were not in them.
	global $wpdb;
	$anh_names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'anh_ep_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	array_map( 'delete_option', $anh_names );
	// Which episodes a news post was in; the posts themselves stay.
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_anh_episode_post'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	// Uploaded LoRA files of people and excerpts of own videos; the names are Fal\LoraSource::FOLDER and that in Render\OpenHands\Excerpts.
	foreach ( array( '/anh-lora', '/anh-excerpts' ) as $anh_name ) {
		$anh_folder = wp_upload_dir( null, false )['basedir'] . $anh_name;
		if ( is_dir( $anh_folder ) ) {
			array_map( 'wp_delete_file', array_filter( array_merge( (array) glob( $anh_folder . '/*' ), array( $anh_folder . '/.htaccess' ) ), 'is_file' ) );
			rmdir( $anh_folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- own folder, empty now.
		}
	}
	// Newsdesk: tables, terms and post fields.
	require_once __DIR__ . '/src/Newsdesk/Uninstall.php';
	\Autonewshost\Newsdesk\Uninstall::run();
	// Partner newsrooms: the decisions about the texts of the partners.
	require_once __DIR__ . '/src/Partner/Uninstall.php';
	\Autonewshost\Partner\Uninstall::run();
	// Shows, episodes and everything else the plugin has created.
	require_once __DIR__ . '/src/Maintenance/Uninstall.php';
	\Autonewshost\Maintenance\Uninstall::run();
}
