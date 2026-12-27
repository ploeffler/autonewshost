<?php
/**
 * Wires the episode preview into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Menu entry and form handling.
 */
final class PreviewModule {

	/**
	 * Form actions of admin-post.php.
	 */
	public const ACTIONS = array(
		'anh_episode_approve',
		'anh_episode_reject',
		'anh_episode_withdraw',
		'anh_episode_delete',
		'anh_show_release',
		'anh_newsroom_release',
	);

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
	 * Adds "Episodes" to the menu.
	 *
	 * @param array<string,array<string,mixed>> $pages Pages of other components.
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages( array $pages ): array {
		$pages[ PreviewPages::SLUG ] = array(
			'title'      => __( 'Episodes', 'autonewshost' ),
			'capability' => Capabilities::VIEW,
			'callback'   => array( PreviewPages::class, 'render' ),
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
		$result = PreviewActions::run( $actor, $action, $id, $input );
		if ( is_wp_error( $result ) && NewsroomGuard::FORBIDDEN === $result->get_error_code() ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		NewsroomNotice::keep( is_wp_error( $result ) ? array( $result->get_error_message() ) : array() );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : PreviewPages::url() );
		exit;
	}
}
