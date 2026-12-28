<?php
/**
 * Backend page "Autonewshost › Reset" (test mode only): preview with numbers, confirmation by typing a word,
 * run in batches with progress and cancel, report and log.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Admin;

use Autonewshost\Newsdesk\Maintenance\Reset;

defined( 'ABSPATH' ) || exit;

/**
 * Page and actions of the reset.
 */
final class ResetPage {

	public const SLUG = 'anh-nd-reset';

	/**
	 * Hooks; the menu entry exists in test mode only.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 40 );
		add_action( 'admin_post_anh_nd_reset_start', array( self::class, 'action_start' ) );
		add_action( 'admin_post_anh_nd_reset_step', array( self::class, 'action_step' ) );
		add_action( 'admin_post_anh_nd_reset_cancel', array( self::class, 'action_cancel' ) );
		add_action( 'wp_ajax_anh_nd_reset_step', array( self::class, 'ajax_step' ) );
		add_action( 'wp_ajax_anh_nd_reset_cancel', array( self::class, 'ajax_cancel' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	/**
	 * Adds the page below the Autonewshost menu when the test mode is on.
	 */
	public static function menu(): void {
		if ( Reset::enabled() ) {
			add_submenu_page( EventsPage::PARENT, __( 'Reset test system', 'autonewshost' ), __( 'Reset', 'autonewshost' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
		}
	}

	/**
	 * Script of the progress display, on this page only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function assets( string $hook ): void {
		if ( false === strpos( $hook, self::SLUG ) || ! Reset::allowed() ) {
			return;
		}
		wp_enqueue_style( 'anh-nd-admin', plugins_url( 'assets/newsdesk/admin.css', ANH_ND_FILE ), array(), ANH_ND_VERSION );
		wp_enqueue_script( 'anh-nd-admin-reset', plugins_url( 'assets/newsdesk/admin-reset.js', ANH_ND_FILE ), array(), ANH_ND_VERSION, true );
		wp_localize_script(
			'anh-nd-admin-reset',
			'anhNdReset',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'anh_nd_reset' ),
				'i18n'  => array(
					'working'   => __( 'Reset is running …', 'autonewshost' ),
					'done'      => __( 'Reset finished.', 'autonewshost' ),
					'cancelled' => __( 'Reset cancelled. What was removed stays removed.', 'autonewshost' ),
					'failed'    => __( 'The request failed. Reload the page to continue.', 'autonewshost' ),
				),
			)
		);
	}

	/**
	 * Checks the request: test mode, administrator, nonce.
	 *
	 * @param bool $ajax Answer with JSON errors.
	 */
	private static function guard( bool $ajax ): void {
		if ( ! Reset::allowed() ) {
			if ( $ajax ) {
				wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
			}
			wp_die( esc_html__( 'The reset is only available in test mode and to administrators.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		if ( ! check_ajax_referer( 'anh_nd_reset', $ajax ? 'nonce' : '_wpnonce', false ) ) {
			if ( $ajax ) {
				wp_send_json_error( array( 'message' => 'nonce' ), 403 );
			}
			wp_die( esc_html__( 'The link has expired. Reload the page.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * POST only: starts the job.
	 */
	public static function action_start(): void {
		self::guard( false );
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Invalid request.', 'autonewshost' ), '', array( 'response' => 405 ) );
		}
		$groups = isset( $_POST['groups'] ) ? (array) wp_unslash( $_POST['groups'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked in guard(); keys are filtered against the known list.
		$word   = isset( $_POST['confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$perm   = isset( $_POST['mode'] ) && 'permanent' === $_POST['mode']; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- compared with a fixed value.
		$job    = Reset::start( $groups, $perm, $word, get_current_user_id(), time() );
		if ( $job ) {
			error_log( sprintf( 'Autonewshost reset started by user %d: %s (%s)', get_current_user_id(), implode( ',', $job['groups'] ), $perm ? 'permanent' : 'trash' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		wp_safe_redirect( add_query_arg( 'started', $job ? '1' : '0', admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * Without JavaScript: one batch per click.
	 */
	public static function action_step(): void {
		self::guard( false );
		Reset::step( time() );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * Without JavaScript: cancel.
	 */
	public static function action_cancel(): void {
		self::guard( false );
		Reset::cancel( time() );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * One batch, answered as JSON.
	 */
	public static function ajax_step(): void {
		self::guard( true );
		wp_send_json_success( self::report( Reset::step( time() ) ) );
	}

	/**
	 * Cancel, answered as JSON.
	 */
	public static function ajax_cancel(): void {
		self::guard( true );
		wp_send_json_success( self::report( Reset::cancel( time() ) ) );
	}

	/**
	 * Progress as plain numbers for the script.
	 *
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>
	 */
	public static function report( array $job ): array {
		$groups = array();
		foreach ( (array) ( $job['groups'] ?? array() ) as $key ) {
			$groups[ $key ] = array(
				'label' => Reset::groups()[ $key ][0] ?? $key,
				'done'  => (int) ( $job['done'][ $key ] ?? 0 ),
				'total' => (int) ( $job['total'][ $key ] ?? 0 ),
			);
		}
		return array(
			'status' => (string) ( $job['status'] ?? '' ),
			'groups' => $groups,
		);
	}

	/**
	 * Renders the page.
	 */
	public static function render(): void {
		echo '<div class="wrap fc-reset">';
		Branding::heading( __( 'Reset test system', 'autonewshost' ) );
		Branding::nav( self::SLUG );
		if ( ! Reset::allowed() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The reset is only available in test mode and to administrators.', 'autonewshost' ) . '</p></div></div>';
			return;
		}
		$job = Reset::job();
		if ( isset( $_GET['started'] ) && '0' === $_GET['started'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Not started: type the word exactly, choose at least one group, and make sure no reset is running.', 'autonewshost' ) . '</p></div>';
		}
		if ( $job ) {
			self::render_job( $job );
		}
		if ( 'running' !== ( $job['status'] ?? '' ) ) {
			self::render_form();
		}
		self::render_log();
		echo '</div>';
	}

	/**
	 * Progress or report of the current or last job.
	 *
	 * @param array<string,mixed> $job Job.
	 */
	private static function render_job( array $job ): void {
		$running = 'running' === $job['status'];
		$report  = self::report( $job );
		echo '<div class="fc-reset-job" data-status="' . esc_attr( $job['status'] ) . '"><h2>' . esc_html( $running ? __( 'Reset is running …', 'autonewshost' ) : ( 'done' === $job['status'] ? __( 'Last reset: finished', 'autonewshost' ) : __( 'Last reset: cancelled', 'autonewshost' ) ) ) . '</h2>';
		echo '<ul class="fc-reset-groups">';
		foreach ( $report['groups'] as $key => $g ) {
			echo '<li data-group="' . esc_attr( $key ) . '"><span class="fc-reset-label">' . esc_html( $g['label'] ) . '</span>: <strong class="fc-reset-count">' . esc_html( number_format_i18n( $g['done'] ) ) . '</strong> / ' . esc_html( number_format_i18n( $g['total'] ) ) . '</li>';
		}
		echo '</ul>';
		if ( $running ) {
			echo '<p class="fc-reset-status" role="status" aria-live="polite">' . esc_html__( 'Reset is running …', 'autonewshost' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fc-reset-nojs">';
			wp_nonce_field( 'anh_nd_reset' );
			echo '<input type="hidden" name="action" value="anh_nd_reset_step">';
			submit_button( __( 'Run next batch', 'autonewshost' ), 'secondary', 'submit', false );
			echo '</form>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fc-reset-cancel">';
			wp_nonce_field( 'anh_nd_reset' );
			echo '<input type="hidden" name="action" value="anh_nd_reset_cancel">';
			submit_button( __( 'Cancel', 'autonewshost' ), 'delete', 'submit', false );
			echo '</form>';
		}
		echo '</div>';
	}

	/**
	 * Preview and start form.
	 */
	private static function render_form(): void {
		$counts = Reset::preview( false );
		$perm   = Reset::preview( true );
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Make a backup first.', 'autonewshost' ) . '</strong> ' . esc_html__( 'This page is meant for test and development sites only. Settings, credentials, tag aliases, the source list, the source archive and the focus topics stay.', 'autonewshost' ) . '</p></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'anh_nd_reset' );
		echo '<input type="hidden" name="action" value="anh_nd_reset_start">';
		echo '<h2>' . esc_html__( 'What is reset', 'autonewshost' ) . '</h2><table class="widefat striped"><thead><tr><th></th><th>' . esc_html__( 'Group', 'autonewshost' ) . '</th><th>' . esc_html__( 'Now', 'autonewshost' ) . '</th></tr></thead><tbody>';
		foreach ( Reset::groups() as $key => [ $label, $default, $help ] ) {
			$n = $counts[ $key ];
			echo '<tr><td><input type="checkbox" name="groups[]" value="' . esc_attr( $key ) . '" id="fc-reset-' . esc_attr( $key ) . '"' . ( $default ? ' checked' : '' ) . '></td>';
			echo '<td><label for="fc-reset-' . esc_attr( $key ) . '"><strong>' . esc_html( $label ) . '</strong></label><br><span class="description">' . esc_html( $help ) . '</span></td>';
			echo '<td>' . esc_html( number_format_i18n( $n ) );
			if ( $perm[ $key ] !== $n ) {
				/* translators: %s: number of items */
				echo '<br><span class="description">' . esc_html( sprintf( __( '%s with the trash', 'autonewshost' ), number_format_i18n( $perm[ $key ] ) ) ) . '</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'If you reset the events but keep the posts, or the other way round, posts and events no longer match.', 'autonewshost' ) . '</p>';
		echo '<h2>' . esc_html__( 'How posts and images are removed', 'autonewshost' ) . '</h2>';
		echo '<p><label><input type="radio" name="mode" value="trash" checked> ' . esc_html__( 'Move to the trash (default)', 'autonewshost' ) . '</label><br>';
		echo '<label><input type="radio" name="mode" value="permanent"> ' . esc_html__( 'Delete for good (cannot be undone)', 'autonewshost' ) . '</label></p>';
		/* translators: %s: the word to type */
		echo '<h2>' . esc_html__( 'Confirm', 'autonewshost' ) . '</h2><p><label for="fc-reset-word">' . esc_html( sprintf( __( 'Type %s to start.', 'autonewshost' ), Reset::WORD ) ) . '</label> <input type="text" name="confirm" id="fc-reset-word" autocomplete="off" class="regular-text"></p>';
		submit_button( __( 'Reset to zero', 'autonewshost' ), 'delete', 'submit', false );
		echo '</form>';
	}

	/**
	 * Log of the last resets.
	 */
	private static function render_log(): void {
		$log = Reset::log();
		if ( ! $log ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Log', 'autonewshost' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'When', 'autonewshost' ) . '</th><th>' . esc_html__( 'Who', 'autonewshost' ) . '</th><th>' . esc_html__( 'Result', 'autonewshost' ) . '</th></tr></thead><tbody>';
		foreach ( $log as $row ) {
			$user  = get_userdata( (int) $row['user'] );
			$parts = array();
			foreach ( (array) $row['done'] as $key => $n ) {
				$parts[] = ( Reset::groups()[ $key ][0] ?? $key ) . ': ' . number_format_i18n( (int) $n );
			}
			echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $row['started'] ) ) . '</td><td>' . esc_html( $user ? $user->user_login : (string) $row['user'] ) . '</td><td>' . esc_html( ( 'done' === $row['status'] ? '' : __( 'Cancelled', 'autonewshost' ) . ' · ' ) . ( $row['permanent'] ? __( 'deleted for good', 'autonewshost' ) : __( 'trash', 'autonewshost' ) ) . ' · ' . implode( ', ', $parts ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
