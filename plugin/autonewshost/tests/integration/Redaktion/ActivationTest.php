<?php
/**
 * The setup opens by itself once after the activation on a new site, and only there.
 *
 * @package Autonewshost
 */

use Autonewshost\Design\Settings as Design;
use Autonewshost\Migration\Names;
use Autonewshost\Migration\Takeover;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Redaktion\Setup;

/**
 * WordPress calls Newsdesk\Module::activate(); the next page of wp-admin fires `admin_init`.
 */
class ActivationTest extends WP_UnitTestCase {

	private int $admin;

	public function set_up(): void {
		parent::set_up();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		delete_option( Schema::OPTION );
		delete_option( Seeder::DONE_OPTION );
		delete_option( Setup::NEW );
	}

	public function tear_down(): void {
		unset( $_REQUEST['action'], $_REQUEST['action2'], $GLOBALS['current_screen'] );
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * Address the next page of wp-admin redirects to, empty if it does not.
	 */
	private static function next_page(): string {
		$stop = static function ( $url ) {
			throw new DomainException( $url ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught below.
		};
		add_filter( 'wp_redirect', $stop );
		try {
			Setup::open();
			return '';
		} catch ( DomainException $redirect ) {
			return $redirect->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}
	}

	private function rest( string $method, string $path, array $body = array() ): WP_REST_Response {
		$GLOBALS['wp_rest_server'] = null;
		$request                   = new WP_REST_Request( $method, '/autonewshost/v1' . $path );
		$request->set_query_params( array( 'newsroom' => Repository::save_newsroom( array( 'name' => 'Beispiel' ) ) ) );
		$request->set_body_params( $body );
		return rest_do_request( $request );
	}

	public function test_a_new_site_opens_the_setup_once_for_who_activated_it(): void {
		$this->assertNotFalse( has_action( 'admin_init', array( Setup::class, 'open' ) ) );
		Newsdesk::activate();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( '', self::next_page(), 'Another administrator.' );
		wp_set_current_user( $this->admin );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertSame( '', self::next_page(), 'A form is not interrupted.' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertSame( Setup::url(), self::next_page() );
		$this->assertSame( '', self::next_page() );
		Newsdesk::deactivate();
		Newsdesk::activate();
		$this->assertSame( '', self::next_page(), 'Activated again.' );
	}

	public function test_several_plugins_at_once_open_nothing(): void {
		foreach ( array( 'action', 'action2' ) as $field ) {
			$_REQUEST[ $field ] = 'activate-selected';
			Setup::activated();
			$this->assertSame( '', self::next_page(), $field );
			$this->assertTrue( Setup::is_new() );
			unset( $_REQUEST[ $field ] );
			delete_option( Setup::NEW );
		}
	}

	public function test_a_network_activation_opens_nothing(): void {
		Newsdesk::activate( true );
		$this->assertSame( '', self::next_page() );
		$this->assertFalse( Setup::is_new() );
	}

	public function test_the_command_line_opens_nothing(): void {
		Setup::activated( false, true );
		$this->assertSame( '', self::next_page() );
		$this->assertTrue( Setup::is_new() );
	}

	public function test_an_update_opens_nothing(): void {
		update_option( Schema::OPTION, Schema::VERSION );
		Newsdesk::activate();
		$this->assertSame( '', self::next_page() );
		$this->assertFalse( Setup::is_new() );
	}

	public function test_ajax_opens_nothing(): void {
		add_filter( 'wp_doing_ajax', '__return_true' );
		Setup::activated();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertSame( '', self::next_page(), 'Activated by a request in the background.' );

		delete_option( Setup::NEW );
		Setup::activated();
		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertSame( '', self::next_page(), 'A request in the background.' );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertSame( Setup::url(), self::next_page(), 'The page after it.' );
	}

	public function test_an_existing_site_stays_as_it_is(): void {
		switch_theme( 'blocksy' );
		add_filter( 'template', static fn(): string => 'blocksy' );
		$design = array( 'style' => Design::THEME ) + Design::DEFAULTS;
		update_option( Design::OPTION, $design );
		// Only version 1.0 has been used here, so the newsdesk has no tables yet.
		update_option( Seeder::DONE_OPTION, '1' );
		Newsdesk::activate();
		$this->assertSame( '', self::next_page() );
		$this->assertNull( $this->rest( 'GET', '/einrichtung' )->get_data()['style'] );
		$this->assertSame( 404, $this->rest( 'POST', '/einrichtung/stil', array( 'active' => true ) )->get_status() );
		$this->assertSame( $design, get_option( Design::OPTION ) );
	}

	public function test_a_site_with_connections_is_not_interrupted(): void {
		Newsdesk::activate();
		Connections::save( new Connection( '', 'anthropic', settings: array( 'api_key' => 'sk-test' ), limit_calls: 5 ) );
		$this->assertSame( '', self::next_page() );
	}

	public function test_the_style_is_switched_on_by_a_click_and_taken_back(): void {
		Newsdesk::activate();
		$style = fn() => $this->rest( 'GET', '/einrichtung' )->get_data()['style'];
		$this->assertNull( $style(), 'Only with Blocksy.' );
		add_filter( 'template', static fn(): string => 'blocksy' );
		$this->assertSame( array( 'active' => false ), $style() );
		$this->assertFalse( get_option( Design::OPTION ), 'Nothing happens without a click.' );

		$this->assertSame( array( 'active' => true ), $this->rest( 'POST', '/einrichtung/stil', array( 'active' => true ) )->get_data() );
		$this->assertSame( array( 'autonewshost', 'autonewshost' ), array( Design::get()['style'], Design::get()['scheme'] ) );
		$this->assertSame( array( 'active' => true ), $style(), '"Undo" survives a reload.' );
		$this->rest( 'POST', '/einrichtung/stil', array( 'active' => true ) );
		$this->assertSame( array( 'active' => false ), $this->rest( 'POST', '/einrichtung/stil', array( 'active' => false ) )->get_data() );
		$this->assertSame( Design::DEFAULTS, Design::get() );
	}

	public function test_the_style_keeps_chosen_colours(): void {
		Newsdesk::activate();
		add_filter( 'template', static fn(): string => 'blocksy' );
		Design::apply( array( 'scheme' => 'custom', 'base' => '#223344' ) ); // phpcs:ignore WordPress.Arrays
		$before = Design::get();
		$this->rest( 'POST', '/einrichtung/stil', array( 'active' => true ) );
		$this->assertSame( array( 'autonewshost', 'custom', '#223344' ), array( Design::get()['style'], Design::get()['scheme'], Design::get()['base'] ) );
		$this->rest( 'POST', '/einrichtung/stil', array( 'active' => false ) );
		$this->assertSame( $before, Design::get() );
	}

	public function test_with_data_of_factchecker_the_way_leads_to_the_takeover(): void {
		update_option( Names::DB_VERSION, Takeover::MIN_VERSION );
		$this->assertFalse( Newsdesk::running() );
		Newsdesk::activate();
		$this->assertSame( Setup::takeover_url(), self::next_page() );
		$this->assertSame( array( 'takeover' => Setup::takeover_url() ), $this->rest( 'GET', '/einrichtung' )->get_data() );
		$this->assertSame( 503, $this->rest( 'POST', '/einrichtung/lauf' )->get_status() );
		$this->assertSame( Setup::AREA, array_key_first( Setup::add_area( array( 'heute' => array() ) ) ) );
		$this->assertStringContainsString( esc_url( Setup::takeover_url() ), Setup::add_link( array(), plugin_basename( ANH_FILE ) )[0] );
		$this->assertNull( Setup::remaining() );
	}
}
