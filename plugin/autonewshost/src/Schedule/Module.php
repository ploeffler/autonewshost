<?php
/**
 * Wires the schedule component into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Schedule;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks of this component.
 */
final class Module {

	/**
	 * Post type, triggers and health page.
	 */
	public static function register(): void {
		add_action( 'init', array( Schedules::class, 'register_post_type' ) );
		Triggers::register();
		Health::register();
	}
}
