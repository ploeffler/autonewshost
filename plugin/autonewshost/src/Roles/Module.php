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
	 * Role sync and the meta capability.
	 */
	public static function register(): void {
		add_action( 'init', array( Installer::class, 'maybe_sync' ), 10 );
		add_filter( 'map_meta_cap', array( Matrix::class, 'map_meta_cap' ), 10, 4 );
	}
}
