<?php
/**
 * Wires cleanup, withdrawal, export and import into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Maintenance;

use Autonewshost\Admin\Backend;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks of this component.
 */
final class Module {

	public const HOOK       = 'anh_maintenance';
	public const CAPABILITY = Capabilities::MANAGE_SETTINGS;
	public const NOTICE     = 'anh_maintenance_notice_';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'ensure_cron' ) );
		add_action( self::HOOK, array( Cleanup::class, 'run' ), 10, 0 );
		// After the publication lock (99), which may take a publication back.
		add_action( 'transition_post_status', array( Withdrawal::class, 'on_transition' ), 100, 3 );
		add_action( 'before_delete_post', array( Withdrawal::class, 'on_delete' ) );
		add_action( 'anh_episode_unapproved', array( Withdrawal::class, 'hide_episode' ) );
		add_action( 'admin_post_anh_retention', array( self::class, 'save_retention' ) );
		add_action( 'admin_post_anh_export', array( self::class, 'export' ) );
		add_action( 'admin_post_anh_import', array( self::class, 'import' ) );
	}

	/**
	 * Schedules the daily run if it is missing.
	 */
	public static function ensure_cron(): void {
		register_deactivation_hook( ANH_FILE, array( self::class, 'unschedule' ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Removes the daily run.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Takes the retention form.
	 */
	public static function save_retention(): void {
		self::guard( 'anh_retention', self::CAPABILITY );
		Retention::save( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in guard(), values cast to numbers.
		self::back( __( 'Settings saved.', 'autonewshost' ) );
	}

	/**
	 * Sends the export file.
	 */
	public static function export(): void {
		self::guard( 'anh_export', 'manage_options' );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="autonewshost-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( Export::data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Takes an uploaded export file.
	 */
	public static function import(): void {
		self::guard( 'anh_import', 'manage_options' );
		$tmp  = isset( $_FILES['file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['file']['tmp_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in guard().
		$json = '' !== $tmp && is_uploaded_file( $tmp )
			? (string) file_get_contents( $tmp, false, null, 0, Import::MAX_BYTES + 1 ) // phpcs:ignore WordPress.WP.AlternativeFunctions -- uploaded local file.
			: '';
		$done = Import::from_json( $json, ! empty( $_POST['people'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in guard().
		if ( is_wp_error( $done ) ) {
			self::back( $done->get_error_message(), true );
		}
		/* translators: 1: newsrooms, 2: staff members, 3: schedules, 4: shows. */
		$text = sprintf( __( 'Imported: %1$d newsrooms, %2$d staff members, %3$d schedules, %4$d shows.', 'autonewshost' ), $done['newsrooms'], $done['staff'], $done['schedules'], $done['shows'] );
		if ( $done['people'] ) {
			/* translators: %d: number of assignments of a person to a newsroom. */
			$text .= ' ' . sprintf( _n( 'Roles taken over: %d assignment of a person to a newsroom.', 'Roles taken over: %d assignments of people to newsrooms.', $done['people'], 'autonewshost' ), $done['people'] );
		}
		if ( $done['people_unknown'] ) {
			/* translators: %d: number of e-mail addresses. */
			$text .= ' ' . sprintf( _n( '%d e-mail address of the file has no account here and was left out.', '%d e-mail addresses of the file have no account here and were left out.', $done['people_unknown'], 'autonewshost' ), $done['people_unknown'] );
		}
		if ( $done['people_left_out'] ) {
			$text .= ' ' . __( 'The roles of people in the file were left out.', 'autonewshost' );
		}
		if ( $done['studios'] ) {
			/* translators: %d: number of studios. */
			$text .= ' ' . sprintf( _n( '%d studio, without its pictures and clips.', '%d studios, without their pictures and clips.', $done['studios'], 'autonewshost' ), $done['studios'] );
		}
		if ( $done['style'] ) {
			$text .= ' ' . __( 'The style of the station was taken over, without its logo.', 'autonewshost' );
		}
		if ( $done['newsdesk'] ) {
			/* translators: 1: sources, 2: focus topics, 3: settings. */
			$text .= ' ' . sprintf( __( 'Newsdesk: %1$d sources, %2$d focus topics, %3$d settings.', 'autonewshost' ), $done['newsdesk']['sources'], $done['newsdesk']['topics'], $done['newsdesk']['settings'] );
		} elseif ( ! Newsdesk::running() ) {
			$text .= ' ' . __( 'Sources, focus topics and newsdesk settings were left out, because the newsdesk is off.', 'autonewshost' );
		}
		self::back( $text );
	}

	/**
	 * Stops without nonce or capability.
	 *
	 * @param string $action     Nonce action.
	 * @param string $capability Needed capability.
	 */
	private static function guard( string $action, string $capability ): void {
		check_admin_referer( $action );
		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Shows a message on the page.
	 *
	 * @param string $message Message.
	 * @param bool   $error   Whether it is an error.
	 */
	private static function back( string $message, bool $error = false ): void {
		set_transient(
			self::NOTICE . get_current_user_id(),
			array(
				'message' => $message,
				'error'   => $error,
			),
			60
		);
		wp_safe_redirect( Backend::url( Backend::MAINTENANCE, 'data' ) );
		exit;
	}
}
