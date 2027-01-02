<?php
/**
 * Tests for uninstall.php.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- test files.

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
			public $prefix             = 'wp_';
			public $options            = 'wp_options';
			public $posts              = 'wp_posts';
			public $postmeta           = 'wp_postmeta';
			public $usermeta           = 'wp_usermeta';
			public $terms              = 'wp_terms';
			public $termmeta           = 'wp_termmeta';
			public $term_taxonomy      = 'wp_term_taxonomy';
			public $term_relationships = 'wp_term_relationships';
			public $queries            = array();
			public $next               = 'scripts';
			public function esc_like( $text ) {
				return $text;
			}
			public function prepare( $sql, ...$args ) {
				return $sql;
			}
			public function get_col( $sql ) {
				// Only the older search for scripts finds something here.
				if ( 'scripts' === $this->next ) {
					$this->next = '';
					return array( 'anh_ep_7' );
				}
				return array();
			}
			public function query( $sql ) {
				$this->queries[] = $sql;
			}
		};
		$uploads         = sys_get_temp_dir() . '/anh-uninstall-' . uniqid();
		mkdir( $uploads . '/anh-lora', 0777, true );
		mkdir( $uploads . '/anh-excerpts' );
		file_put_contents( $uploads . '/anh-excerpts/a.mp4', 'x' );
		file_put_contents( $uploads . '/anh-lora/person.safetensors', 'x' );
		file_put_contents( $uploads . '/anh-lora/.htaccess', 'x' );
		file_put_contents( $uploads . '/other.txt', 'x' );
		Functions\when( 'wp_upload_dir' )->justReturn( array( 'basedir' => $uploads ) );
		Functions\when( 'wp_delete_file' )->alias( 'unlink' );
		Functions\when( 'wp_roles' )->justReturn( (object) array( 'roles' => array() ) );
		Functions\expect( 'delete_option' )->once()->with( 'anh_roles_synced' );
		Functions\expect( 'delete_option' )->once()->with( 'anh_settings' );
		Functions\expect( 'delete_option' )->once()->with( 'anh_telegram' );
		Functions\expect( 'delete_option' )->once()->with( 'anh_avatar' );
		Functions\expect( 'delete_option' )->once()->with( 'anh_db_version' );
		Functions\expect( 'delete_option' )->once()->with( 'anh_ep_7' );
		Functions\expect( 'delete_option' )->once()->with( 'anh_nd_db_version' );
		Functions\expect( 'delete_option' )->once()->with( 'anh_partner_db_version' );
		Functions\expect( 'remove_theme_mod' )->times( 3 );
		Functions\expect( 'delete_metadata' )->once()->with( 'user', 0, 'anh_newsrooms', '', true );
		Functions\expect( 'delete_metadata' )->once()->with( 'user', 0, 'wp_anh_newsroom_roles', '', true );
		Functions\expect( 'delete_site_transient' )->once()->with( 'anh_latest_release' );
		foreach ( array( '_anh_fal', 'anh_fal_job_id', '_anh_style_prompt', '_anh_webauftritt' ) as $key ) {
			Functions\expect( 'delete_metadata' )->once()->with( 'post', 0, $key, '', true );
		}
		Functions\when( '_get_cron_array' )->justReturn(
			array(
				1 => array(
					'anh_maintenance' => array(),
					'other'           => array(),
				),
			)
		);
		Functions\expect( 'wp_unschedule_hook' )->once()->with( 'anh_maintenance' );
		require dirname( __DIR__, 2 ) . '/uninstall.php';
		$this->assertDirectoryDoesNotExist( $uploads . '/anh-lora' );
		$this->assertDirectoryDoesNotExist( $uploads . '/anh-excerpts' );
		$this->assertFileExists( $uploads . '/other.txt' );
		unlink( $uploads . '/other.txt' );
		rmdir( $uploads );
		$this->assertContains( 'DROP TABLE IF EXISTS wp_anh_jobs', $GLOBALS['wpdb']->queries );
		$this->assertContains( 'DROP TABLE IF EXISTS wp_anh_nd_articles', $GLOBALS['wpdb']->queries );
		$this->assertContains( 'DROP TABLE IF EXISTS wp_anh_partner_items', $GLOBALS['wpdb']->queries );
		$this->assertCount( 6, preg_grep( '/^DROP TABLE IF EXISTS wp_anh_(?!nd_)/', $GLOBALS['wpdb']->queries ) );
		$this->assertCount( 15, preg_grep( '/^DROP TABLE IF EXISTS wp_anh_nd_/', $GLOBALS['wpdb']->queries ) );
		// Data of Cross-Source Fact Check is never touched.
		$this->assertSame( array(), preg_grep( '/(?<!anh_nd)_fc_|\bfc_|factchecker/', $GLOBALS['wpdb']->queries ) );
		unset( $GLOBALS['wpdb'] );
	}
}
