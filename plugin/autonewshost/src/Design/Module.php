<?php
/**
 * Wires the look of the website into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Design;

defined( 'ABSPATH' ) || exit;

/**
 * Style, colour scheme and layouts, chosen in the Customizer.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		Customizer::register();
		Output::register();
		Layouts::register();
		WorkspaceLink::register();
	}
}
