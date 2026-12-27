<?php
/**
 * Settings page (Settings API).
 *
 * @package Autonewshost
 */

namespace Autonewshost\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the option and renders the settings form.
 */
final class Page {

	/**
	 * Hooks the setting registration.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'register_setting' ) );
	}

	/**
	 * Registers `anh_settings` with its sanitiser.
	 */
	public static function register_setting(): void {
		register_setting(
			'anh_settings_group',
			Schema::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Schema::class, 'sanitize' ),
				'default'           => Schema::defaults(),
			)
		);
	}

	/**
	 * Prints the settings page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$delete = (bool) Store::get( 'delete_data_on_uninstall' );
		echo '<div class="wrap"><h1>' . esc_html__( 'Autonewshost settings', 'autonewshost' ) . '</h1>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'anh_settings_group' );
		echo '<table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Uninstall', 'autonewshost' ) . '</th><td><label>';
		printf(
			'<input type="checkbox" name="%1$s[delete_data_on_uninstall]" value="1"%2$s> ',
			esc_attr( Schema::OPTION ),
			checked( $delete, true, false ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core helper returns a safe attribute.
		);
		echo esc_html__( 'Remove data when uninstalling the plugin', 'autonewshost' ) . '</label></td></tr></table>';
		submit_button();
		echo '</form></div>';
	}
}
