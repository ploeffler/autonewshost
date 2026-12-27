<?php
/**
 * Wires the cost and operations overview into WordPress.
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
final class CostsModule {

	/**
	 * Form action of admin-post.php.
	 */
	public const ACTION = 'anh_show_budget';

	/**
	 * Hooks everything. Only logged-in requests are handled.
	 */
	public static function register(): void {
		add_filter( 'anh_admin_pages', array( self::class, 'pages' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Adds "Costs and operations" to the menu.
	 *
	 * @param array<string,array<string,mixed>> $pages Pages of other components.
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages( array $pages ): array {
		$pages[ CostsPages::SLUG ] = array(
			'title'      => __( 'Costs and operations', 'autonewshost' ),
			'capability' => Capabilities::VIEW_COSTS,
			'callback'   => array( CostsPages::class, 'render' ),
		);
		return $pages;
	}

	/**
	 * Takes a form, checks nonce and rights, and redirects back with the result.
	 */
	public static function handle(): void {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked below.
		check_admin_referer( self::ACTION . '_' . $id );
		$actor = Actor::current();
		if ( ! $actor ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		$input  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised by the action.
		$result = CostsActions::save_limits( $actor, $id, $input );
		if ( is_wp_error( $result ) && NewsroomGuard::FORBIDDEN === $result->get_error_code() ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		NewsroomNotice::keep( is_wp_error( $result ) ? array( $result->get_error_message() ) : array() );
		wp_safe_redirect( CostsPages::url() );
		exit;
	}
}
