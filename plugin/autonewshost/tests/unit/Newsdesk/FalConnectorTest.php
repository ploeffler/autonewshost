<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\AI\Anthropic;
use Autonewshost\Newsdesk\AI\OpenAI;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connectors\Admin;
use Autonewshost\Newsdesk\Connectors\Connector;
use Autonewshost\Newsdesk\Connectors\FalConnector;
use Autonewshost\Newsdesk\Connectors\Repository;
use Autonewshost\Newsdesk\Fetch\ConnectorSource;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/AdminWpStubs.php';

final class FalConnectorTest extends TestCase {

	private const KEY = 'fal-id-0123:secret456789';

	/** @var array<int,array<string,mixed>> */
	private array $bodies = array();

	protected function setUp(): void {
		anh_nd_test_reset();
		$this->bodies = array();
		Registry::register();
	}

	private function fal_connection(): void {
		Connections::save( new Connection( '', 'fal', 'Mein fal', true, array( 'image' ), array( 'key' => self::KEY ), null ) );
	}

	private function make( array $over = array() ): Connector {
		return Repository::save(
			Connector::from_array(
				array_merge(
					array(
						'id'         => '',
						'service'    => 'fal',
						'label'      => 'fal.ai',
						'enabled'    => true,
						'url'        => 'https://mcp.fal.ai/mcp-relay',
						'name'       => 'fal',
						'token'      => '',
						'tools'      => 'search_models, get_pricing, run_model, submit_job, library_create, upload_file, library_update, cancel_job, something_new',
						'per_day'    => 5,
						'max_calls'  => 4,
						'cost_limit' => '5',
						'run_cap'    => '0.5',
					),
					$over
				)
			)
		);
	}

	private function ai( string $driver, string $id ): Connection {
		return Repository::assign(
			Connection::from_array(
				array(
					'id'          => $driver . '-1',
					'driver'      => $driver,
					'label'       => $driver,
					'purposes'    => array( 'check' ),
					'limit_calls' => 50,
					'settings'    => array( 'api_key' => 'sk-test-key-0123456789' ),
				)
			),
			array( $id )
		);
	}

	private function api( array $reply ): void {
		$GLOBALS['anh_nd_ai_http'] = function ( string $url, array $args ) use ( $reply ): array {
			$this->bodies[] = json_decode( (string) $args['body'], true );
			return array( 200, $reply );
		};
	}

	public function test_the_key_of_the_fal_connection_replaces_a_sign_in(): void {
		$this->fal_connection();
		$k      = $this->make();
		$config = $k->config();
		$this->assertSame( self::KEY, $config['token'] );
		$this->assertSame( 'Key', $config['scheme'] );
		$this->assertSame( '', Repository::get( $k->id )->token, 'the key is not copied into the connector' );
		$this->assertStringNotContainsString( self::KEY, $k->mask( 'refused ' . self::KEY ) );
		$lines = implode( ' ', Admin::warning_lines( $k ) );
		$this->assertStringNotContainsString( 'sign-in', $lines );
		ob_start();
		Admin::render();
		$page = (string) ob_get_clean();
		$this->assertStringContainsString( 'Mein fal', $page );
		$this->assertStringNotContainsString( self::KEY, $page );
		$this->assertStringNotContainsString( 'name="f[token]"', $page );
	}

	public function test_without_a_fal_connection_the_own_token_still_works(): void {
		$config = $this->make( array( 'token' => 'own-token-123456' ) )->config();
		$this->assertSame( 'own-token-123456', $config['token'] );
		$this->assertSame( 'Bearer', $config['scheme'] );
	}

	public function test_the_key_goes_to_the_server_of_fal_only(): void {
		$this->fal_connection();
		foreach ( array( 'https://mcp.fal.ai.example.org/x', 'https://evil.example/mcp', 'http://mcp.fal.ai/mcp-relay', 'https://mcp.fal.ai:8443/x', 'https://fal.run/x' ) as $url ) {
			$this->assertNull( $this->make( array( 'url' => $url ) )->config(), $url );
		}
		$this->assertNull( $this->make( array( 'service' => 'custom' ) )->config() );
	}

	public function test_only_lookups_go_out_without_the_switch_and_delete_never(): void {
		$this->fal_connection();
		$off = $this->make();
		$this->assertSame( array( 'search_models', 'get_pricing' ), $off->config()['tools'] );
		$this->assertSame( array(), $off->config()['paid_tools'] );
		$this->assertStringContainsString( 'run_model', implode( ' ', Admin::warning_lines( $off ) ) );
		$on = $this->make( array( 'extended' => true ) )->config();
		$this->assertSame( array( 'search_models', 'get_pricing', 'library_create', 'upload_file' ), $on['tools'] );
		$this->assertSame( array( 'run_model', 'submit_job' ), $on['paid_tools'] );
		$own = $this->make( array( 'service' => 'custom', 'token' => 'own-token-123456', 'extended' => true ) )->config();
		$this->assertNotContains( 'library_update', array_merge( $own['tools'], $own['paid_tools'] ) );
	}

	public function test_anthropic_gets_the_key_and_never_a_paid_tool(): void {
		$this->fal_connection();
		$k = $this->make( array( 'extended' => true ) );
		$this->api( array( 'content' => array( array( 'type' => 'text', 'text' => '{"ok":true}' ) ), 'usage' => array() ) );
		( new Anthropic( $this->ai( 'anthropic', $k->id ) ) )->complete_with_tools( 's', 'u', array( 'type' => 'object' ) );
		$this->assertSame( self::KEY, $this->bodies[0]['mcp_servers'][0]['authorization_token'] );
		$this->assertSame( array( 'search_models', 'get_pricing', 'library_create', 'upload_file' ), array_keys( $this->bodies[0]['tools'][0]['configs'] ) );
	}

	public function test_openai_sends_the_key_as_key_and_never_a_paid_tool(): void {
		$this->fal_connection();
		$k = $this->make( array( 'extended' => true ) );
		$this->api( array( 'status' => 'completed', 'output' => array( array( 'type' => 'message', 'content' => array( array( 'type' => 'output_text', 'text' => '{"ok":true}' ) ) ) ), 'usage' => array() ) );
		( new OpenAI( $this->ai( 'openai', $k->id ) ) )->complete_with_tools( 's', 'u', array( 'type' => 'object' ) );
		$tool = $this->bodies[0]['tools'][0];
		$this->assertSame( array( 'Authorization' => 'Key ' . self::KEY ), $tool['headers'] );
		$this->assertArrayNotHasKey( 'authorization', $tool );
		$this->assertSame( array( 'search_models', 'get_pricing', 'library_create', 'upload_file' ), $tool['allowed_tools'] );
	}

	public function test_the_switch_is_kept_by_form_and_copy(): void {
		$k = $this->make();
		$this->assertFalse( $k->extended );
		$this->assertTrue( Admin::apply_post( $k, array( 'extended' => '1' ) )->extended );
		$this->assertTrue( $k->with( array( 'extended' => true ) )->with( array( 'label' => 'x' ) )->extended );
	}

	public function test_fal_is_no_web_search(): void {
		$this->fal_connection();
		$this->make( array( 'tools' => 'search_models, search_docs, library_search' ) );
		$this->assertFalse( ConnectorSource::available( 'search' ) );
		$this->assertTrue( FalConnector::applies( Repository::all()[0] ) );
	}
}
