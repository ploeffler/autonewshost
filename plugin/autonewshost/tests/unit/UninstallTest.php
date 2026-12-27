<?php
/**
 * Tests for uninstall.php.
 *
 * @package Autonewshost
 */

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class UninstallTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'autonewshost/autonewshost.php' );
		}
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_nothing_is_deleted_by_default(): void {
		Functions\when( 'get_option' )->justReturn( array( 'delete_data_on_uninstall' => false ) );
		Functions\expect( 'delete_option' )->never();
		$GLOBALS['wpdb'] = null; // Any database access would fail.
		require dirname( __DIR__, 2 ) . '/uninstall.php';
		$this->assertTrue( true );
	}

	public function test_option_is_deleted_when_requested(): void {
		Functions\when( 'get_option' )->justReturn( array( 'delete_data_on_uninstall' => true ) );
		$GLOBALS['wpdb'] = new class() {
			public $prefix  = 'wp_';
			public $queries = array();
			public function query( $sql ) {
				$this->queries[] = $sql;
			}
		};
		Functions\when( 'wp_roles' )->justReturn( (object) array( 'roles' => array() ) );
		Functions\expect( 'delete_option' )->once()->with( 'anh_roles_synced' );
		Functions\expect( 'delete_option' )->once()->with( 'anh_settings' );
		Functions\expect( 'delete_option' )->once()->with( 'anh_db_version' );
		require dirname( __DIR__, 2 ) . '/uninstall.php';
		$this->assertContains( 'DROP TABLE IF EXISTS wp_anh_jobs', $GLOBALS['wpdb']->queries );
		$this->assertCount( 5, $GLOBALS['wpdb']->queries );
		unset( $GLOBALS['wpdb'] );
	}
}
