<?php
/**
 * Wires the newsroom component into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks of this component.
 */
final class Module {

	/**
	 * Post types and the default newsroom.
	 */
	public static function register(): void {
		add_action( 'init', array( PostTypes::class, 'register' ) );
		add_action( 'init', array( Seeder::class, 'maybe_seed' ), 20 );
	}
}
