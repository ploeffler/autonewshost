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
	 * Shows need no other plugin.
	 */
	public function test_shows_run_without_factchecker(): void {
		$this->assertFalse( defined( 'FACTCHECKER_VERSION' ) );
		$this->assertTrue( post_type_exists( Autonewshost\Show\PostType::NAME ) );
		$this->assertFalse( has_action( 'admin_notices', array( Plugin::class, 'old_factchecker_notice' ) ) );
		$this->assertNotFalse( has_action( 'admin_menu', array( Autonewshost\Admin\Menu::class, 'add_menu' ) ) );
		$this->assertInstanceOf( Autonewshost\Source\NewsdeskSource::class, Autonewshost\Source\Provider::get() );
		$this->assertInstanceOf( Autonewshost\Ai\NewsdeskAi::class, Autonewshost\Ai\Provider::get() );
	}
}
