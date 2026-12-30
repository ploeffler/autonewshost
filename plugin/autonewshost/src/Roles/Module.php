<?php
/**
 * Wires the roles component into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks of this component.
 */
final class Module {

	/**
	 * Role sync, the meta capability and the roles per newsroom.
	 */
	public static function register(): void {
		add_action( 'init', array( Installer::class, 'maybe_sync' ), 10 );
		add_filter( 'map_meta_cap', array( Matrix::class, 'map_meta_cap' ), 10, 4 );
		add_filter( 'user_has_cap', array( Grants::class, 'filter' ), 1, 4 );
		add_action( 'init', array( Conversion::class, 'run' ), 15 );
		add_action( 'remove_user_role', array( Assignments::class, 'role_removed' ), 10, 2 );
		add_action( 'deleted_post', array( Assignments::class, 'newsroom_deleted' ), 10, 2 );
	}
}
