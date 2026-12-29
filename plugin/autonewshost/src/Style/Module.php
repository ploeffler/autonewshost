<?php
/**
 * Wires the station style into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Style;

defined( 'ABSPATH' ) || exit;

/**
 * The forms of the section "Station style".
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . Page::SAVE, array( Page::class, 'handle_save' ) );
		add_action( 'admin_post_' . Page::RESTORE, array( Page::class, 'handle_restore' ) );
	}
}
