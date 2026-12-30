<?php
/**
 * Wires the invitations into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Einladung;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks of this component. The routes are in Rest\Einladungen, the cleanup runs with Maintenance\Cleanup.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'init', array( Store::class, 'register' ) );
		add_filter( 'do_parse_request', array( Page::class, 'serve' ), 1 );
		add_filter( 'wp_privacy_personal_data_exporters', array( PersonalData::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( PersonalData::class, 'erasers' ) );
	}
}
