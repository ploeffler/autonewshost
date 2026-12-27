<?php
/**
 * Wires the staff screen into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Menu entry and form handling of the page "Presenters and people".
 */
final class StaffModule {

	/**
	 * Form actions of admin-post.php.
	 */
	public const ACTIONS = array( 'anh_save_presenter', 'anh_save_show_presenters', 'anh_save_access' );

	/**
	 * Hooks everything. Only logged-in requests are handled.
	 */
	public static function register(): void {
		add_filter( 'anh_admin_pages', array( self::class, 'pages' ) );
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_' . $action, array( self::class, 'handle' ) );
		}
	}

	/**
	 * Adds the page to the menu.
	 *
	 * @param array<string,array<string,mixed>> $pages Pages of other components.
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages( array $pages ): array {
		$pages[ StaffPages::SLUG ] = array(
			'title'      => __( 'Presenters and people', 'autonewshost' ),
			'capability' => Capabilities::VIEW,
			'callback'   => array( StaffPages::class, 'render' ),
		);
		return $pages;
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
		NewsroomNotice::keep( is_wp_error( $result ) ? array( $result->get_error_message() ) : array() );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : StaffPages::url() );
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
		switch ( $action ) {
			case 'anh_save_presenter':
				return StaffActions::save_presenter( $actor, $id, $input );
			case 'anh_save_show_presenters':
				return StaffActions::save_show( $actor, $id, $input );
			case 'anh_save_access':
				return StaffActions::save_access( $actor, $id, $input );
		}
		return NewsroomGuard::invalid( array( __( 'Unknown action.', 'autonewshost' ) ) );
	}
}
