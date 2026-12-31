<?php
/**
 * Paid tools of the connector of fal: only with the switch, within the limits for fal pictures, never deleting.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\ImageMaker;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connectors\Budget;
use Autonewshost\Newsdesk\Connectors\Connector;
use Autonewshost\Newsdesk\Connectors\Repository;
use Autonewshost\Newsdesk\Mcp\Client;
use Autonewshost\Newsdesk\Mcp\Loop;
use Autonewshost\Newsdesk\Mcp\ToolChat;
use Autonewshost\Newsdesk\Mcp\Transport;

class FalPaidToolsTest extends WP_UnitTestCase {

	private const KEY = 'fal-secret-123:abcdef';

	/** @var string[] Tools fal was asked to run. */
	private array $sent = array();

	/** @var string[] Authorization headers fal received. */
	private array $headers = array();

	/** @var array<int,string[]> Function names offered to the model. */
	private array $offered = array();

	public function set_up(): void {
		parent::set_up();
		$this->sent    = array();
		$this->headers = array();
		$this->offered = array();
		Connections::save( new Connection( '', 'fal', 'fal.ai', true, array( 'image' ), array( 'key' => self::KEY ), null ) );
		add_filter( 'pre_http_request', array( $this, 'answer' ), 20, 3 );
		Loop::set_client_factory( static fn( string $url, string $token, string $scheme ): Client => new Client( new Transport( $url, $token, 5, false, $scheme ) ) );
	}

	public function tear_down(): void {
		Loop::set_client_factory( null );
		remove_filter( 'pre_http_request', array( $this, 'answer' ), 20 );
		parent::tear_down();
	}

	/**
	 * The server of fal.
	 *
	 * @param mixed               $pre  Earlier answer.
	 * @param array<string,mixed> $args Request.
	 * @param string              $url  Address.
	 * @return mixed
	 */
	public function answer( $pre, $args, $url ) {
		if ( 'https://mcp.fal.ai/mcp-relay' !== $url ) {
			return $pre;
		}
		$this->headers[] = $args['headers']['Authorization'] ?? '';
		$message         = json_decode( $args['body'], true );
		$result          = array();
		if ( 'tools/list' === $message['method'] ) {
			$result = array( 'tools' => array_map( static fn( string $name ): array => array( 'name' => $name ), array( 'get_pricing', 'run_model', 'library_update' ) ) );
		} elseif ( 'tools/call' === $message['method'] ) {
			$this->sent[] = $message['params']['name'];
			$result       = array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => 'ok',
					),
				),
			);
		}
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode(
				array(
					'jsonrpc' => '2.0',
					'id'      => $message['id'] ?? 0,
					'result'  => (object) $result,
				)
			),
			'response' => array( 'code' => 200 ),
		);
	}

	/**
	 * A model that calls the named tools once and then answers.
	 *
	 * @param string[] $calls Tool names.
	 */
	private function model( array $calls ): ToolChat {
		return new class( $calls, $this->offered ) implements ToolChat {
			private bool $called = false;

			public function __construct( private array $calls, private array &$offered ) {
			}

			public function tool_round( array $messages, array $functions ): array {
				$this->offered[] = array_column( $functions, 'name' );
				$calls           = array();
				foreach ( $this->called ? array() : $this->calls as $i => $name ) {
					$calls[] = array(
						'id'   => "c$i",
						'name' => "fal__$name",
						'args' => array(),
					);
				}
				$this->called = true;
				return array(
					'message' => array( 'role' => 'assistant' ),
					'content' => '',
					'calls'   => $calls,
					'tokens'  => array( 1, 1 ),
				);
			}

			public function tool_result( string $id, string $name, string $text ): array {
				return array(
					'role'    => 'tool',
					'content' => $text,
				);
			}

			public function tool_final( array $messages, array $schema ): array {
				return array(
					'answer' => array( 'ok' => true ),
					'tokens' => array( 1, 1 ),
				);
			}
		};
	}

	private function run_loop( array $calls, bool $extended ): array {
		$k    = Repository::save(
			Connector::from_array(
				array(
					'service'    => 'fal',
					'enabled'    => true,
					'url'        => 'https://mcp.fal.ai/mcp-relay',
					'name'       => 'fal',
					'tools'      => 'get_pricing, run_model, library_update',
					'per_day'    => 5,
					'max_calls'  => 4,
					'cost_limit' => '100',
					'run_cap'    => '0.5',
					'extended'   => $extended,
				)
			)
		);
		$conn = Repository::assign( new Connection( 'ollama-1', 'ollama', 'Ollama', true, array( 'check' ), array(), null ), array( $k->id ) );
		return Loop::run( $this->model( $calls ), $conn, 's', 'u', array( 'type' => 'object' ) )['tools'];
	}

	public function test_without_the_switch_no_paid_or_deleting_tool_goes_out(): void {
		ImageMaker::save_limits( '10', '100' );
		$this->run_loop( array( 'run_model', 'library_update', 'get_pricing' ), false );
		$this->assertSame( array( 'fal__get_pricing' ), $this->offered[0] );
		$this->assertSame( array( 'get_pricing' ), $this->sent );
		$this->assertSame( array( 'Key ' . self::KEY ), array_values( array_unique( $this->headers ) ) );
		$this->assertSame( 0.0, ImageMaker::spent()['day'] );
	}

	public function test_paid_runs_count_against_the_limits_for_fal_pictures(): void {
		ImageMaker::save_limits( '1.2', '100' );
		$log = $this->run_loop( array( 'run_model', 'run_model', 'run_model', 'library_update' ), true );
		$this->assertSame( array( 'run_model', 'run_model' ), $this->sent, 'the third would pass the daily limit' );
		$this->assertSame( 'fal limit', $log[2]['excerpt'] );
		$this->assertEqualsWithDelta( 1.0, ImageMaker::spent()['day'], 0.000001 );
		$this->assertEqualsWithDelta( 1.0, Budget::total_cost_today(), 0.000001 );
	}

	public function test_without_limits_for_fal_pictures_nothing_paid_runs(): void {
		$this->run_loop( array( 'run_model' ), true );
		$this->assertSame( array(), $this->sent );
	}
}
