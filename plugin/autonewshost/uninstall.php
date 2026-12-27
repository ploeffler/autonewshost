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
}
