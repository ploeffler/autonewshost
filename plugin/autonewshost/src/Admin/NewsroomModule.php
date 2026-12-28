<?php
/**
 * Wires the newsroom and show screens into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Schedule\Health;

defined( 'ABSPATH' ) || exit;

/**
 * Menu entries, form handling and assets.
 */
final class NewsroomModule {

	/**
	 * Form actions of admin-post.php.
	 */
	public const ACTIONS = array(
		'anh_save_newsroom',
		'anh_newsroom_state',
		'anh_delete_newsroom',
		'anh_add_user',
		'anh_remove_user',
		'anh_save_staff',
		'anh_staff_state',
		'anh_save_show',
		'anh_show_state',
		'anh_save_schedule',
	);

	/**
	 * Hooks everything. Only logged-in requests are handled.
	 */
	public static function register(): void {
		add_filter( 'anh_admin_pages', array( self::class, 'pages' ) );
		// After the schedule component has added its page.
		add_filter( 'anh_admin_pages', array( self::class, 'schedule_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_' . $action, array( self::class, 'handle' ) );
		}
	}

	/**
	 * Adds "Newsrooms" and "Shows" to the menu.
	 *
	 * @param array<string,array<string,mixed>> $pages Pages of other components.
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages( array $pages ): array {
		$pages[ NewsroomPages::SLUG ] = array(
			'title'      => __( 'Newsrooms', 'autonewshost' ),
			'capability' => Capabilities::VIEW,
			'callback'   => array( NewsroomPages::class, 'render' ),
		);
		$pages[ ShowPages::SLUG ]     = array(
			'title'      => __( 'Shows', 'autonewshost' ),
			'capability' => Capabilities::VIEW,
			'callback'   => array( ShowPages::class, 'render' ),
		);
		return $pages;
	}

	/**
	 * Puts the schedules on the page "Schedule", above its health check.
	 *
	 * @param array<string,array<string,mixed>> $pages Pages of the components.
	 * @return array<string,array<string,mixed>>
	 */
	public static function schedule_page( array $pages ): array {
		if ( isset( $pages[ Health::SLUG ] ) ) {
			$pages[ Health::SLUG ]['callback'] = array( SchedulePages::class, 'render' );
		}
		return $pages;
	}

	/**
	 * Style and script of these screens.
	 */
	public static function assets(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects assets.
		if ( NewsroomPages::SLUG !== $page && ShowPages::SLUG !== $page && Health::SLUG !== $page ) {
			return;
		}
		wp_enqueue_style( 'anh-admin-newsroom', plugins_url( 'assets/admin-newsroom.css', ANH_FILE ), array(), ANH_VERSION );
		if ( NewsroomPages::SLUG === $page && current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'anh-admin-newsroom', plugins_url( 'assets/admin-newsroom.js', ANH_FILE ), array( 'media-editor' ), ANH_VERSION, true );
		}
	}

	/**
	 * Takes a form, checks nonce and rights, and redirects back with the result.
	 */
	public static function handle(): void {
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked below.
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked below.
		check_admin_referer( $action . '_' . $id );
		$actor = Actor::current();
		if ( ! $actor ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		$input  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised by the actions.
		$result = self::run( $actor, $action, $id, $input );
		if ( is_wp_error( $result ) && NewsroomGuard::FORBIDDEN === $result->get_error_code() ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		$back = wp_get_referer();
		$back = $back ? $back : admin_url( 'admin.php?page=' . NewsroomPages::SLUG );
		$save = in_array( $action, array( 'anh_save_newsroom', 'anh_save_staff', 'anh_save_show', 'anh_save_schedule' ), true );
		if ( is_wp_error( $result ) ) {
			NewsroomNotice::keep( array( $result->get_error_message() ), $action . '_' . $id, $save ? $input : array() );
		} else {
			NewsroomNotice::keep( array() );
			if ( 'anh_delete_newsroom' === $action ) {
				$back = NewsroomPages::url();
			}
			if ( $save && ! $id ) {
				$back = self::edit_url( $action, (int) $result );
			}
		}
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Calls the action that belongs to a form.
	 *
	 * @param Actor               $actor  Who acts.
	 * @param string              $action One of ACTIONS.
	 * @param int                 $id     Id the form belongs to.
	 * @param array<string,mixed> $input  Unslashed form fields.
	 * @return int|\WP_Error
	 */
	public static function run( Actor $actor, string $action, int $id, array $input ) {
		$active = ! empty( $input['active'] );
		switch ( $action ) {
			case 'anh_save_newsroom':
				return NewsroomActions::save_newsroom( $actor, $input, $id );
			case 'anh_newsroom_state':
				return NewsroomActions::set_newsroom_active( $actor, $id, $active );
			case 'anh_delete_newsroom':
				return NewsroomActions::delete_newsroom( $actor, $id, ! empty( $input['confirm'] ) );
			case 'anh_add_user':
				return NewsroomActions::add_user( $actor, $id, sanitize_text_field( NewsroomGuard::text( $input['login'] ?? '' ) ) );
			case 'anh_remove_user':
				return NewsroomActions::remove_user( $actor, $id, absint( $input['user_id'] ?? 0 ) );
			case 'anh_save_staff':
				return NewsroomActions::save_staff( $actor, $input, $id );
			case 'anh_staff_state':
				return NewsroomActions::set_staff_active( $actor, $id, $active );
			case 'anh_save_show':
				return ShowActions::save( $actor, $input, $id );
			case 'anh_show_state':
				return ShowActions::set_active( $actor, $id, $active );
			case 'anh_save_schedule':
				return ScheduleActions::save( $actor, $input, $id );
		}
		return NewsroomGuard::invalid( array( __( 'Unknown action.', 'autonewshost' ) ) );
	}

	/**
	 * Edit screen of a newly created object.
	 *
	 * @param string $action Save action.
	 * @param int    $id     New id.
	 */
	private static function edit_url( string $action, int $id ): string {
		if ( 'anh_save_show' === $action ) {
			return ShowPages::url( array( 'show' => $id ) );
		}
		if ( 'anh_save_schedule' === $action ) {
			return SchedulePages::url( array( 'schedule' => $id ) );
		}
		if ( 'anh_save_staff' === $action ) {
			return NewsroomPages::url( array( 'staff' => $id ) );
		}
		return NewsroomPages::url( array( 'newsroom' => $id ) );
	}
}
