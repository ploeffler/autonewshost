<?php
/**
 * Tests for the requirement check and the boot sequence.
 *
 * @package Autonewshost
 */

use Autonewshost\Plugin;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

// Constants cannot be undefined, so each case runs in its own process.
// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class PluginTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_without_factchecker_the_newsdesk_runs_and_shows_are_paused(): void {
		Functions\when( 'get_option' )->justReturn( Autonewshost\Newsdesk\Data\Schema::VERSION ); // Tables exist.
		Functions\when( 'is_admin' )->justReturn( true );
		$this->assertFalse( Plugin::requirements_met() );
		Plugin::boot();
		$this->assertNotFalse( has_action( 'init', array( Autonewshost\Newsdesk\Sources\SourcePostType::class, 'register' ) ) );
		$this->assertNotFalse( has_action( 'admin_menu', array( Autonewshost\Newsdesk\Admin\EventsPage::class, 'menu' ) ) );
		$this->assertNotFalse( has_action( 'init', array( Plugin::class, 'load_textdomain' ) ) );
		$this->assertNotFalse( has_action( 'admin_notices', array( Plugin::class, 'requirements_notice' ) ) );
		$this->assertFalse( has_action( 'admin_menu', array( Autonewshost\Admin\Menu::class, 'add_menu' ) ) );
		$this->assertFalse( has_action( 'admin_init', array( Autonewshost\Settings\Page::class, 'register_setting' ) ) );
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_notice_text_without_factchecker(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( '__' )->returnArg();
		Functions\when( 'esc_html' )->returnArg();
		$this->expectOutputRegex( '/still need the plugin Cross-Source Fact Check/' );
		Plugin::requirements_notice();
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_too_old_factchecker_is_rejected(): void {
		define( 'FACTCHECKER_VERSION', '2.0.9' );
		Functions\when( 'get_option' )->justReturn( false );
		$this->assertFalse( Plugin::requirements_met() );
		Plugin::boot();
		$this->assertFalse( has_action( 'admin_menu', array( Autonewshost\Admin\Menu::class, 'add_menu' ) ) );
		$this->assertFalse( has_action( 'init', array( Autonewshost\Newsdesk\Sources\SourcePostType::class, 'register' ) ), 'An old version blocks the newsdesk as well.' );
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_with_factchecker_the_menu_is_registered(): void {
		define( 'FACTCHECKER_VERSION', '2.1.0' );
		Functions\when( 'get_option' )->justReturn( false );
		$this->assertTrue( Plugin::requirements_met() );
		Plugin::boot();
		$this->assertNotFalse( has_action( 'admin_menu', array( Autonewshost\Admin\Menu::class, 'add_menu' ) ) );
		$this->assertNotFalse( has_action( 'admin_init', array( Autonewshost\Settings\Page::class, 'register_setting' ) ) );
		$this->assertFalse( has_action( 'admin_notices', array( Plugin::class, 'requirements_notice' ) ) );
		$this->assertFalse( has_action( 'init', array( Autonewshost\Newsdesk\Sources\SourcePostType::class, 'register' ) ) );
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_newer_factchecker_is_accepted(): void {
		define( 'FACTCHECKER_VERSION', '2.2.0' );
		$this->assertTrue( Plugin::requirements_met() );
	}
}
