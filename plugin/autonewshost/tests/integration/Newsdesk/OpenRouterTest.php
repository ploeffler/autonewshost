<?php
/**
 * Gemini and OpenRouter as connections of their own: sign-in, page, REST.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\OAuth\OpenRouter;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Roles\Installer;

/**
 * No request leaves the test.
 */
class OpenRouterTest extends WP_UnitTestCase {

	private const KEY = 'sk-or-v1-geheim0123456789';

	/**
	 * Requests: address => headers and body.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $asked = array();

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		DataInstaller::maybe_upgrade();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$_SERVER['HTTPS'] = 'on';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter(
			'pre_http_request',
			function ( $pre, array $args, string $url ): array {
				$this->asked[ $url ] = $args;
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( str_ends_with( $url, '/auth/keys' ) ? array( 'key' => self::KEY ) : array( 'data' => array( 'label' => 'x' ) ) ),
					'response' => array( 'code' => 200 ),
				);
			},
			10,
			3
		);
	}

	public function tear_down(): void {
		unset( $_SERVER['HTTPS'] );
		$_GET                      = array();
		$_POST                     = array();
		$_REQUEST                  = array();
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * Runs a form action and returns where it leads.
	 *
	 * @param callable $action Action.
	 */
	private function redirect( callable $action ): string {
		$stop = static function ( string $url ): string {
			throw new RuntimeException( $url ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		};
		add_filter( 'wp_redirect', $stop );
		try {
			$action();
		} catch ( RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}
		return '';
	}

	/**
	 * Prints the connection on its page.
	 *
	 * @param string $id Connection.
	 */
	private function page( string $id ): string {
		$_GET = array(
			'section'    => 'ai',
			'connection' => $id,
		);
		ob_start();
		ConnectionsPage::render();
		$_GET = array();
		return (string) ob_get_clean();
	}

	private function rest( string $method, string $path, array $body = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/autonewshost/v1/newsdesk' . $path );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( (object) $body ) );
		return rest_do_request( $request );
	}

	/**
	 * Starts a sign-in and returns the query of the address at OpenRouter.
	 *
	 * @param string $id Connection.
	 * @return array<string,string>
	 */
	private function start( string $id ): array {
		$_POST    = array( 'id' => $id );
		$_REQUEST = array( '_wpnonce' => wp_create_nonce( 'anh_nd_openrouter_start' ) );
		$url      = $this->redirect( array( OpenRouter::class, 'action_start' ) );
		$this->assertStringStartsWith( 'https://openrouter.ai/auth?', $url );
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		return $query;
	}

	public function test_the_key_of_a_sign_in_appears_nowhere(): void {
		$id    = $this->rest( 'POST', '/connections', array( 'driver' => 'openrouter' ) )->get_data()['id'];
		$query = $this->start( $id );
		$_GET  = array(
			'action' => 'anh_nd_openrouter_return',
			'state'  => $query['state'],
			'code'   => 'einmalcode',
		);
		$back  = $this->redirect( array( OpenRouter::class, 'action_return' ) );
		$this->assertStringContainsString( 'connection=' . $id, $back );
		$this->assertSame( self::KEY, Repository::get( $id )->get( 'api_key' ) );

		global $wpdb;
		$notice  = wp_json_encode( get_transient( 'anh_nd_connections_notice' ) );
		$check   = $this->rest( 'POST', '/connections/' . $id . '/check' )->get_data();
		$stored  = wp_json_encode( $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options}" ) );
		$visible = $back . $notice . wp_json_encode( $check ) . $this->page( $id ) . $stored;
		$this->assertSame( 'ok', $check['status']['state'] );
		$this->assertStringNotContainsString( self::KEY, $visible );
		$this->assertStringNotContainsString( 'einmalcode', $visible );
	}

	public function test_a_forged_return_and_a_missing_right_store_nothing(): void {
		$id   = $this->rest( 'POST', '/connections', array( 'driver' => 'openrouter' ) )->get_data()['id'];
		$good = $this->start( $id );
		$_GET = array(
			'state' => 'forged',
			'code'  => 'abc',
		);
		$this->redirect( array( OpenRouter::class, 'action_return' ) );
		$this->assertFalse( get_transient( 'anh_nd_connections_notice' )['ok'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_GET['state'] = $good['state'];
		foreach ( array( 'action_start', 'action_return' ) as $action ) {
			try {
				$this->redirect( array( OpenRouter::class, $action ) );
				$this->fail( $action );
			} catch ( WPDieException $e ) {
				$this->assertStringContainsString( 'not allowed', $e->getMessage() );
			}
		}
		$this->assertSame( array(), $this->asked );
		$this->assertSame( '', Repository::get( $id )->get( 'api_key' ) );
	}

	public function test_without_https_the_page_says_why_and_a_key_can_be_entered(): void {
		$id = $this->rest( 'POST', '/connections', array( 'driver' => 'openrouter' ) )->get_data()['id'];
		$this->assertStringContainsString( 'value="anh_nd_openrouter_start"', $this->page( $id ) );
		unset( $_SERVER['HTTPS'] );
		$page = $this->page( $id );
		$this->assertStringNotContainsString( 'value="anh_nd_openrouter_start"', $page );
		$this->assertStringContainsString( 'needs a website with https', $page );
		$this->assertStringContainsString( 'name="f[api_key]"', $page );
	}

	public function test_new_connections_have_a_limit_that_the_request_can_change(): void {
		foreach ( array( 'gemini', 'openrouter' ) as $driver ) {
			$item = $this->rest( 'POST', '/connections', array( 'driver' => $driver ) )->get_data();
			$this->assertSame( Repository::ADOPTED_CALL_LIMIT, Repository::get( $item['id'] )->limit_calls );
			$item = $this->rest(
				'POST',
				'/connections',
				array(
					'driver' => $driver,
					'limit'  => array( 'calls' => 7 ),
				)
			)->get_data();
			$this->assertSame( 7, Repository::get( $item['id'] )->limit_calls );
		}
	}

	public function test_a_compatible_connection_to_the_same_address_stays_as_it_is(): void {
		$saved  = Repository::save(
			new Connection(
				'',
				'openai_compatible',
				'Mein OpenRouter',
				true,
				array( 'check' ),
				array(
					'base_url' => 'https://openrouter.ai/api/v1',
					'api_key'  => self::KEY,
					'model'    => 'x/y',
				),
				5
			)
		);
		$before = get_option( Repository::OPTION );
		delete_option( Repository::MIGRATED_OPTION );
		Repository::migrate_legacy();
		$this->assertSame( $before, get_option( Repository::OPTION ) );
		$this->assertEquals( $saved, Repository::get( $saved->id ) );
	}
}
