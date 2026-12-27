<?php
/**
 * Tests for the menu registry and the settings.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\Menu;
use Autonewshost\Settings\Schema;
use Autonewshost\Settings\Store;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class MenuTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubs( array( 'sanitize_text_field' => static fn( $v ) => trim( (string) $v ) ) );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_settings_page_comes_first_and_filter_adds_pages(): void {
		Monkey\Filters\expectApplied( 'anh_admin_pages' )->once()->andReturn(
			array(
				'anh-sources'  => array(
					'title'    => 'Sources',
					'callback' => '__return_null',
				),
				'autonewshost' => array(
					'title'    => 'Hijack',
					'callback' => '__return_null',
				),
				'broken'       => array( 'title' => 'No callback' ),
			)
		);
		$pages = Menu::pages();
		$this->assertSame( array( 'autonewshost', 'anh-sources' ), array_keys( $pages ) );
		$this->assertSame( 'Settings', $pages['autonewshost']['title'] );
		$this->assertSame( 'manage_options', $pages['anh-sources']['capability'] );
	}

	public function test_store_returns_defaults_and_saved_values(): void {
		Functions\when( 'get_option' )->justReturn( false );
		$this->assertFalse( Store::get( 'delete_data_on_uninstall' ) );
		$this->assertSame( 'x', Store::get( 'unknown', 'x' ) );
		Functions\when( 'get_option' )->justReturn( array( 'delete_data_on_uninstall' => true ) );
		$this->assertTrue( Store::get( 'delete_data_on_uninstall' ) );
	}

	public function test_schema_sanitize_drops_unknown_keys_and_casts(): void {
		$this->assertSame(
			array( 'delete_data_on_uninstall' => true ),
			Schema::sanitize(
				array(
					'delete_data_on_uninstall' => '1',
					'evil'                     => 'x',
				)
			)
		);
		$this->assertSame( array( 'delete_data_on_uninstall' => false ), Schema::sanitize( array() ) );
		$this->assertSame( Schema::defaults(), Schema::sanitize( 'garbage' ) );
	}
}
