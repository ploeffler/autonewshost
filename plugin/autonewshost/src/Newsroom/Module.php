<?php
/**
 * Wires the newsroom component into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

use Autonewshost\Writing\Module as Writing;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks of this component.
 */
final class Module {

	/**
	 * Post types, the default newsroom and the help to describe it.
	 */
	public static function register(): void {
		add_action( 'init', array( PostTypes::class, 'register' ) );
		add_action( 'init', array( Seeder::class, 'maybe_seed' ), 20 );
		Writing::register();
	}
}
