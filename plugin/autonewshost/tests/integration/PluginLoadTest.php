<?php
/**
 * Integration test: the plugin loads inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Plugin;

/**
 * Runs against the WordPress test suite, without Cross-Source Fact Check installed.
 */
class PluginLoadTest extends WP_UnitTestCase {

	/**
	 * The plugin file registers its constants and the boot hook.
	 */
	public function test_plugin_is_loaded(): void {
		$this->assertTrue( defined( 'ANH_VERSION' ) );
		$this->assertTrue( class_exists( Plugin::class ) );
		$this->assertNotFalse( has_action( 'plugins_loaded', array( Plugin::class, 'boot' ) ) );
	}

	/**
	 * Without Cross-Source Fact Check the requirements are not met only the notice is registered and no menu.
	 */
	public function test_requirements_not_met_without_factchecker(): void {
		$this->assertFalse( Plugin::requirements_met() );
		$this->assertNotFalse( has_action( 'admin_notices', array( Plugin::class, 'requirements_notice' ) ) );
		$this->assertFalse( has_action( 'admin_menu', array( Autonewshost\Admin\Menu::class, 'add_menu' ) ) );
	}
}
