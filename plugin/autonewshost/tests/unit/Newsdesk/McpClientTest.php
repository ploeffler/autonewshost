<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\Mcp\Client;
use Autonewshost\Newsdesk\Mcp\Transport;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/AiWpStubs.php';

final class McpClientTest extends TestCase {

	protected function setUp(): void {
		anh_nd_test_reset();
		$GLOBALS['anh_nd_ai_calls'] = array();
	}

	private function client( string $url = 'https://mcp.example.org/mcp' ): Client {
		return new Client( new Transport( $url, 'tok-SECRET-123456', 5, false ) );
	}

	/** @param callable $handler Receives (method, url, args). */
	private function mcp( callable $handler ): void {
		$GLOBALS['anh_nd_ai_http'] = static function ( string $url, array $args ) use ( $handler ): array {
			$body = json_decode( (string) ( $args['body'] ?? '' ), true ) ?: array();
			return $handler( (string) ( $body['method'] ?? '' ), $url, $args );
		};
	}

	public function test_lists_and_calls_tools_with_session_and_bearer(): void {
		$this->mcp(
			static function ( string $method, string $url, array $args ): array {
				switch ( $method ) {
					case 'initialize':
						return array( 200, array( 'result' => array() ), array( 'Mcp-Session-Id' => 's1' ) );
					case 'tools/list':
						return 's1' === ( $args['headers']['Mcp-Session-Id'] ?? '' )
							? array( 200, array( 'result' => array( 'tools' => array( array( 'name' => 'search', 'description' => 'Find', 'inputSchema' => array( 'type' => 'object', 'properties' => array( 'q' => array( 'type' => 'string' ) ) ) ), array( 'nope' => 1 ) ) ) ) )
							: array( 400, array() );
					case 'tools/call':
						return array( 200, array( 'result' => array( 'content' => array( array( 'type' => 'text', 'text' => 'hit one' ), array( 'type' => 'image', 'data' => 'x' ), array( 'type' => 'text', 'text' => 'hit two' ) ), 'isError' => false ) ) );
				}
				return array( 202, '' );
			}
		);
		$c     = $this->client();
		$tools = $c->list_tools();
		$this->assertCount( 1, $tools );
		$this->assertSame( 'search', $tools[0]->name );
		$this->assertSame( 'string', $tools[0]->schema['properties']['q']['type'] );
		$r = $c->call_tool( 'search', array( 'q' => 'x' ) );
		$this->assertSame( "hit one\nhit two", $r['text'] );
		$this->assertFalse( $r['error'] );
		$inits = array_filter( $GLOBALS['anh_nd_ai_calls'], static fn( $c ) => str_contains( $c['args']['body'], '"initialize"' ) );
		$this->assertCount( 1, $inits, 'initialize runs once' );
		foreach ( $GLOBALS['anh_nd_ai_calls'] as $call ) {
			$this->assertSame( 'Bearer tok-SECRET-123456', $call['args']['headers']['Authorization'] );
			$this->assertSame( 0, $call['args']['redirection'] );
			$this->assertSame( Transport::MAX_BYTES, $call['args']['limit_response_size'] );
		}
	}

	public function test_event_stream_answer(): void {
		$this->mcp(
			static function ( string $method ): array {
				if ( 'tools/list' === $method ) {
					return array( 200, "event: message\ndata: {\"result\":{\"tools\":[{\"name\":\"a\"}]}}\n\n" );
				}
				return array( 200, array( 'result' => array() ) );
			}
		);
		$this->assertSame( 'a', $this->client()->list_tools()[0]->name );
	}

	public function test_rejects_non_https_and_private_addresses_without_any_call(): void {
		$this->mcp( static fn(): array => array( 200, array() ) );
		foreach ( array( 'http://mcp.example.org/', 'https://127.0.0.1/mcp', 'https://10.0.0.5/mcp', 'https://localhost/mcp', 'https://user:pw@mcp.example.org/', 'ftp://x.org/' ) as $url ) {
			try {
				$this->client( $url )->list_tools();
				$this->fail( "should refuse $url" );
			} catch ( AiException $e ) {
				$this->assertNotSame( '', $e->getMessage() );
			}
		}
		$this->assertSame( array(), $GLOBALS['anh_nd_ai_calls'] );
	}

	public function test_bad_token_error_and_tool_failure_are_reported_without_the_token(): void {
		$this->mcp( static fn(): array => array( 401, array( 'error' => 'tok-SECRET-123456' ) ) );
		try {
			$this->client()->list_tools();
			$this->fail();
		} catch ( AiException $e ) {
			$this->assertStringNotContainsString( 'SECRET', $e->getMessage() );
		}
		$this->mcp(
			static fn( string $m ): array => 'tools/call' === $m
				? array( 200, array( 'error' => array( 'code' => -32602, 'message' => 'unknown tool' ) ) )
				: array( 200, array( 'result' => array() ) )
		);
		$this->expectException( AiException::class );
		$this->client()->call_tool( 'x' );
	}

	/** @param callable $handler Receives (method, args) and returns (status, body, headers). */
	private function failing( callable $handler ): void {
		$GLOBALS['anh_nd_ai_http'] = static function ( string $url, array $args ) use ( $handler ): array {
			$body = json_decode( (string) ( $args['body'] ?? '' ), true ) ?: array();
			return $handler( 'DELETE' === ( $args['method'] ?? '' ) ? 'DELETE' : (string) ( $body['method'] ?? '' ), $args );
		};
	}

	public function test_a_busy_server_is_tried_once_more_after_the_wait_it_asks_for(): void {
		$waits        = array();
		Client::$wait = static function ( int $seconds ) use ( &$waits ): void {
			$waits[] = $seconds;
		};
		$lists = 0;
		$this->failing(
			static function ( string $method ) use ( &$lists ): array {
				if ( 'initialize' === $method ) {
					return array( 200, array( 'result' => array() ), array( 'Mcp-Session-Id' => 's1' ) );
				}
					if ( 'tools/list' !== $method && 'tools/call' !== $method ) {
						return array( 202, '' );
					}
				++$lists;
				return 1 === $lists
					? array( 429, array( 'error' => array( 'message' => 'Rate limit reached' ) ), array( 'Retry-After' => '7' ) )
					: array( 200, array( 'result' => array( 'tools' => array( array( 'name' => 'search' ) ) ) ) );
			}
		);
		$this->assertSame( 'search', $this->client()->list_tools()[0]->name );
		$this->assertSame( 2, $lists, 'one second try' );
		$this->assertSame( array( 7 ), $waits, 'waits as long as the server asked' );
		Client::$wait = null;
	}

	public function test_a_service_that_stays_busy_is_reported_with_status_and_its_own_words(): void {
		Client::$wait = static function ( int $seconds ): void {
			unset( $seconds );
		};
		$lists = 0;
		$this->failing(
			static function ( string $method ) use ( &$lists ): array {
				if ( 'initialize' === $method ) {
					return array( 200, array( 'result' => array() ) );
				}
					if ( 'tools/list' !== $method && 'tools/call' !== $method ) {
						return array( 202, '' );
					}
				++$lists;
				return array( 429, array( 'error' => array( 'message' => 'Rate limit reached' ) ), array( 'Retry-After' => '0' ) );
			}
		);
		try {
			$this->client()->list_tools();
			$this->fail( 'should report the failure' );
		} catch ( AiException $e ) {
			$this->assertSame( 429, $e->getCode() );
			$this->assertStringContainsString( 'HTTP 429', $e->getMessage() );
			$this->assertStringContainsString( 'Rate limit reached', $e->getMessage() );
			$this->assertStringNotContainsString( 'no tool list', $e->getMessage() );
		}
		$this->assertSame( 2, $lists, 'never more than one second try' );
		Client::$wait = null;
	}

	public function test_a_disturbed_service_and_a_forgotten_session_are_named(): void {
		$this->failing(
			static fn( string $method ): array => 'initialize' === $method
				? array( 200, array( 'result' => array() ) )
				: array( 503, array( 'error' => array( 'message' => 'Service Unavailable' ) ) )
		);
		try {
			$this->client()->list_tools();
			$this->fail( 'should report the failure' );
		} catch ( AiException $e ) {
			$this->assertSame( 503, $e->getCode() );
			$this->assertStringContainsString( 'HTTP 503', $e->getMessage() );
			$this->assertStringContainsString( 'Service Unavailable', $e->getMessage() );
		}

		$inits = 0;
		$lists = 0;
		$this->failing(
			static function ( string $method ) use ( &$inits, &$lists ): array {
				if ( 'initialize' === $method ) {
					++$inits;
					return array( 200, array( 'result' => array() ), array( 'Mcp-Session-Id' => 's' . $inits ) );
				}
					if ( 'tools/list' !== $method && 'tools/call' !== $method ) {
						return array( 202, '' );
					}
				++$lists;
				return 1 === $lists
					? array( 404, array( 'message' => 'Session not found' ) )
					: array( 200, array( 'result' => array( 'tools' => array( array( 'name' => 'a' ) ) ) ) );
			}
		);
		$this->assertSame( 'a', $this->client()->list_tools()[0]->name, 'a new session is opened once' );
		$this->assertSame( 2, $inits );

		$this->failing(
			static fn( string $method ): array => 'initialize' === $method
				? array( 200, array( 'result' => array() ) )
				: array( 404, array( 'message' => 'Session not found' ) )
		);
		try {
			$this->client()->list_tools();
			$this->fail( 'should report the failure' );
		} catch ( AiException $e ) {
			$this->assertSame( 404, $e->getCode() );
			$this->assertStringContainsString( 'HTTP 404', $e->getMessage() );
			$this->assertStringContainsString( 'Session not found', $e->getMessage() );
		}
	}

	public function test_a_protocol_error_keeps_the_words_of_the_server(): void {
		$this->mcp(
			static fn( string $method ): array => 'tools/list' === $method
				? array( 200, array( 'error' => array( 'code' => -32602, 'message' => 'Invalid params: cursor' ) ) )
				: array( 200, array( 'result' => array() ) )
		);
		try {
			$this->client()->list_tools();
			$this->fail( 'should report the failure' );
		} catch ( AiException $e ) {
			$this->assertStringContainsString( 'Invalid params: cursor', $e->getMessage() );
		}
	}

	public function test_the_answer_is_taken_by_its_id_a_later_notification_does_not_replace_it(): void {
		$stream = "event: message\ndata: {\"jsonrpc\":\"2.0\",\"id\":2,\"result\":{\"tools\":[{\"name\":\"a\"}]}}\n\n"
			. "event: message\ndata: {\"jsonrpc\":\"2.0\",\"method\":\"notifications/message\",\"params\":{\"level\":\"info\"}}\n\n";
		$this->mcp( static fn( string $method ): array => 'tools/list' === $method ? array( 200, $stream ) : array( 200, array( 'result' => array() ) ) );
		$this->assertSame( 'a', $this->client()->list_tools()[0]->name );
	}

	public function test_a_tool_call_is_never_repeated(): void {
		$calls       = 0;
		Client::$wait = static function ( int $seconds ): void {
			unset( $seconds );
		};
		$this->failing(
			static function ( string $method ) use ( &$calls ): array {
				if ( 'initialize' === $method ) {
					return array( 200, array( 'result' => array() ) );
				}
					if ( 'tools/list' !== $method && 'tools/call' !== $method ) {
						return array( 202, '' );
					}
				++$calls;
				return array( 429, array( 'error' => array( 'message' => 'Rate limit reached' ) ), array( 'Retry-After' => '1' ) );
			}
		);
		try {
			$this->client()->call_tool( 'search', array( 'q' => 'x' ) );
			$this->fail( 'should report the failure' );
		} catch ( AiException $e ) {
			$this->assertSame( 429, $e->getCode() );
		}
		$this->assertSame( 1, $calls, 'a tool call runs once, even when the service is busy' );
		Client::$wait = null;
	}

	public function test_the_session_is_ended_after_use_and_a_refusal_is_no_error(): void {
		$this->mcp(
			static fn( string $method ): array => 'initialize' === $method
				? array( 200, array( 'result' => array() ), array( 'Mcp-Session-Id' => 'sess-9' ) )
				: ( 'tools/list' === $method
					? array( 200, array( 'result' => array( 'tools' => array( array( 'name' => 'a' ) ) ) ) )
					: array( 404, array( 'message' => 'no such session' ) ) )
		);
		$c = $this->client();
		$c->list_tools();
		$c->close();
		$ends = array_values( array_filter( $GLOBALS['anh_nd_ai_calls'], static fn( array $call ): bool => 'DELETE' === ( $call['args']['method'] ?? '' ) ) );
		$this->assertCount( 1, $ends );
		$this->assertSame( 'sess-9', $ends[0]['args']['headers']['Mcp-Session-Id'] );
		$this->assertSame( 'Bearer tok-SECRET-123456', $ends[0]['args']['headers']['Authorization'] );
		$c->close(); // Nothing left to end: no second call.
		$this->assertCount( 1, array_filter( $GLOBALS['anh_nd_ai_calls'], static fn( array $call ): bool => 'DELETE' === ( $call['args']['method'] ?? '' ) ) );
	}

	public function test_tool_error_flag_and_unreadable_answers(): void {
		$this->mcp(
			static fn( string $m ): array => 'tools/call' === $m
				? array( 200, array( 'result' => array( 'content' => array( array( 'type' => 'text', 'text' => 'boom' ) ), 'isError' => true ) ) )
				: array( 200, array( 'result' => array() ) )
		);
		$r = $this->client()->call_tool( 'x' );
		$this->assertTrue( $r['error'] );
		$this->mcp( static fn( string $m ): array => 'tools/list' === $m ? array( 200, 'not json' ) : array( 200, array( 'result' => array() ) ) );
		$this->expectException( AiException::class );
		$this->client()->list_tools();
	}
}
