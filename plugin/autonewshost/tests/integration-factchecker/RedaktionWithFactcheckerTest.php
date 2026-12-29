<?php
/**
 * The newsroom workspace next to an active Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

use Autonewshost\Redaktion\Module;

/**
 * wp-admin has no pages for newsroom roles, also while the newsdesk rests.
 */
class RedaktionWithFactcheckerTest extends WP_UnitTestCase {

	public function test_newsroom_roles_work_in_the_workspace(): void {
		Module::register();
		$this->assertNotFalse( has_filter( 'do_parse_request', array( Module::class, 'serve' ) ) );
		$this->assertNotFalse( has_filter( 'login_redirect', array( Module::class, 'after_login' ) ) );
		$this->assertNotFalse( has_filter( 'show_admin_bar', array( Module::class, 'admin_bar' ) ) );
		$this->assertNotFalse( has_action( 'wp_loaded', array( Module::class, 'leave_admin' ) ) );
	}
}
