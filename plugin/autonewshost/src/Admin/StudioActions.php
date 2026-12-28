<?php
/**
 * Changes to studios.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\Template;
use Autonewshost\Studio\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Checks rights and input. A studio is shared by all newsrooms, so changing one needs
 * the right in every newsroom whose shows use it.
 */
final class StudioActions {

	public const SAVE  = 'anh_save_studio';
	public const TRASH = 'anh_trash_studio';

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
		$result = self::TRASH === $action ? self::trash( $actor, $id ) : self::save( $actor, $input, $id );
		if ( is_wp_error( $result ) && NewsroomGuard::FORBIDDEN === $result->get_error_code() ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		if ( is_wp_error( $result ) ) {
			NewsroomNotice::keep( array( $result->get_error_message() ), $action . '_' . $id, self::SAVE === $action ? $input : array() );
			$back = StudioPages::url( self::SAVE === $action ? array( 'studio' => $id ? $id : 'new' ) : array() );
		} else {
			NewsroomNotice::keep( array() );
			$back = StudioPages::url( self::SAVE === $action ? array( 'studio' => (int) $result ) : array() );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Null when the actor may change this studio (0: a new one), else the error.
	 *
	 * @param Actor $actor Who acts.
	 * @param int   $id    Studio.
	 */
	public static function deny( Actor $actor, int $id ): ?\WP_Error {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STUDIO, null );
		if ( $denied || ! $id ) {
			return $denied;
		}
		foreach ( Repository::shows_of( $id ) as $show ) {
			if ( ! Matrix::allowed( $actor, Capabilities::MANAGE_STUDIO, (int) $show['newsroom_id'] ) ) {
				return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'This studio is used by a newsroom you do not work for.', 'autonewshost' ) );
			}
		}
		return null;
	}

	/**
	 * Shows whose studio the actor may set.
	 *
	 * @param Actor $actor Who acts.
	 * @return array<int,array<string,mixed>> Templates by show id.
	 */
	public static function shows( Actor $actor ): array {
		return array_filter(
			Repository::shows(),
			static fn( array $show ): bool => Matrix::allowed( $actor, Capabilities::MANAGE_STUDIO, (int) $show['newsroom_id'] )
		);
	}

	/**
	 * Creates a studio ($id 0) or changes it and assigns it to the ticked shows.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input Form fields, unslashed.
	 * @param int                 $id    Studio id, 0 for a new one.
	 * @return int|\WP_Error Studio id.
	 */
	public static function save( Actor $actor, array $input, int $id = 0 ) {
		if ( $id && ! Repository::get( $id ) ) {
			return NewsroomGuard::invalid( array( __( 'This studio does not exist.', 'autonewshost' ) ) );
		}
		$denied = self::deny( $actor, $id );
		if ( $denied ) {
			return $denied;
		}
		$data   = Repository::sanitize( $input );
		$errors = Repository::validate( $data );
		if ( $errors ) {
			return NewsroomGuard::invalid( $errors );
		}
		$saved = Repository::save( $data, $id );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$ticked = array_map( 'intval', array_filter( (array) ( $input['shows'] ?? array() ), 'is_scalar' ) );
		foreach ( self::shows( $actor ) as $show_id => $show ) {
			if ( in_array( $show_id, $ticked, true ) ) {
				Repository::assign( $show_id, $saved );
			} elseif ( (int) $show['studio_id'] === $saved ) {
				Repository::assign( $show_id, 0 );
			}
		}
		NewsroomGuard::log( $actor, 'studio', $saved, $id ? 'updated' : 'created' );
		return $saved;
	}

	/**
	 * Sets the studio of one show.
	 *
	 * @param Actor $actor  Who acts.
	 * @param int   $show   Show id.
	 * @param int   $studio Studio id, 0 for the standard studio.
	 * @return int|\WP_Error Show id.
	 */
	public static function assign( Actor $actor, int $show, int $studio ) {
		$template = Template::get( $show );
		if ( ! $template ) {
			return NewsroomGuard::invalid( array( __( 'This show does not exist.', 'autonewshost' ) ) );
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STUDIO, (int) $template['newsroom_id'] );
		if ( $denied ) {
			return $denied;
		}
		if ( $studio && ! Repository::get( $studio ) ) {
			return NewsroomGuard::invalid( array( __( 'This studio does not exist.', 'autonewshost' ) ) );
		}
		Repository::assign( $show, $studio );
		NewsroomGuard::log( $actor, 'show', $show, 'studio_assigned', array( 'studio_id' => $studio ) );
		return $show;
	}

	/**
	 * Moves a studio to the trash.
	 *
	 * @param Actor $actor Who acts.
	 * @param int   $id    Studio id.
	 * @return int|\WP_Error Studio id.
	 */
	public static function trash( Actor $actor, int $id ) {
		if ( ! Repository::get( $id ) ) {
			return NewsroomGuard::invalid( array( __( 'This studio does not exist.', 'autonewshost' ) ) );
		}
		$denied = self::deny( $actor, $id );
		if ( $denied ) {
			return $denied;
		}
		Repository::trash( $id );
		NewsroomGuard::log( $actor, 'studio', $id, 'trashed' );
		return $id;
	}
}
