<?php
/**
 * Tests for the boot sequence with and without Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

use Autonewshost\Plugin;
use Autonewshost\Source\Bridge;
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
	public function test_without_factchecker_newsdesk_and_shows_run(): void {
		Functions\when( 'get_option' )->justReturn( Autonewshost\Newsdesk\Data\Schema::VERSION ); // Tables exist.
		Functions\when( 'is_admin' )->justReturn( true );
		Plugin::boot();
		$this->assertNotFalse( has_action( 'init', array( Autonewshost\Newsdesk\Sources\SourcePostType::class, 'register' ) ) );
		$this->assertNotFalse( has_action( 'admin_menu', array( Autonewshost\Newsdesk\Admin\EventsPage::class, 'menu' ) ) );
		$this->assertNotFalse( has_action( 'init', array( Plugin::class, 'load_textdomain' ) ) );
		$this->assertNotFalse( has_action( 'admin_menu', array( Autonewshost\Admin\Menu::class, 'add_menu' ) ) );
		$this->assertNotFalse( has_action( 'admin_init', array( Autonewshost\Settings\Page::class, 'register_setting' ) ) );
		$this->assertNotFalse( has_action( 'anh_nd_event_published', array( Bridge::class, 'on_public' ) ) );
		$this->assertNotFalse( has_filter( 'do_parse_request', array( Autonewshost\Redaktion\Module::class, 'serve' ) ) );
		$this->assertFalse( has_action( 'admin_notices', array( Plugin::class, 'old_factchecker_notice' ) ) );
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_too_old_factchecker_is_named(): void {
		define( 'FACTCHECKER_VERSION', '2.0.9' ); // Without an interface.
		Functions\when( 'get_option' )->justReturn( false );
		Plugin::boot();
		$this->assertNotFalse( has_action( 'admin_notices', array( Plugin::class, 'old_factchecker_notice' ) ) );
		$this->assertNotFalse( has_action( 'admin_menu', array( Autonewshost\Admin\Menu::class, 'add_menu' ) ) );
		$this->assertFalse( has_action( 'init', array( Autonewshost\Newsdesk\Sources\SourcePostType::class, 'register' ) ), 'An old version blocks the newsdesk as well.' );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'esc_html__' )->returnArg();
		$this->expectOutputRegex( '/Cross-Source Fact Check is too old/' );
		Plugin::old_factchecker_notice();
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_with_factchecker_the_shows_run_and_the_newsdesk_does_not(): void {
		define( 'FACTCHECKER_VERSION', '2.1.0' );
		define( 'FACTCHECKER_API_VERSION', '1.0.0' );
		Functions\when( 'get_option' )->justReturn( false );
		Plugin::boot();
		$this->assertNotFalse( has_action( 'admin_menu', array( Autonewshost\Admin\Menu::class, 'add_menu' ) ) );
		$this->assertNotFalse( has_action( 'admin_init', array( Autonewshost\Settings\Page::class, 'register_setting' ) ) );
		$this->assertNotFalse( has_action( 'factchecker_event_published', array( Bridge::class, 'on_public' ) ) );
		$this->assertFalse( has_action( 'admin_notices', array( Plugin::class, 'old_factchecker_notice' ) ) );
		$this->assertFalse( has_action( 'init', array( Autonewshost\Newsdesk\Sources\SourcePostType::class, 'register' ) ) );
	}
}
