<?php
/**
 * The newsroom workspace next to an active Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

use Autonewshost\Redaktion\Module;

/**
 * People go on working in wp-admin as in version 1.0.
 */
class RedaktionWithFactcheckerTest extends WP_UnitTestCase {

	public function test_nobody_is_sent_away_from_wp_admin(): void {
		Module::register();
		$this->assertNotFalse( has_filter( 'do_parse_request', array( Module::class, 'serve' ) ) );
		$this->assertFalse( has_filter( 'login_redirect', array( Module::class, 'after_login' ) ) );
		$this->assertFalse( has_filter( 'show_admin_bar', array( Module::class, 'admin_bar' ) ) );
		$this->assertFalse( has_action( 'wp_loaded', array( Module::class, 'leave_admin' ) ) );
	}
}
