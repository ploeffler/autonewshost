<?php
/**
 * Small MCP client (Streamable HTTP): initialize, tools/list, tools/call.
 *
 * Results of tools are hints, never evidence; the caller decides what to do with them.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Mcp;

use Autonewshost\Newsdesk\AI\AiException;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to one MCP server.
 */
final class Client {

	public const PROTOCOL = '2025-03-26';

	public const MAX_PAGES = 20;

	/**
	 * Whether for_server() looks up the addresses of the host (tests switch it off, they have no DNS).
	 *
	 * @var bool
	 */
	public static bool $resolve = true;

	/**
	 * Transport.
	 *
	 * @var Transport
	 */
	private Transport $transport;

	/**
	 * Session id given by the server, if any.
	 *
	 * @var string
	 */
	private string $session = '';

	/**
	 * Whether initialize ran.
	 *
	 * @var bool
	 */
	private bool $ready = false;

	/**
	 * Next JSON-RPC id.
	 *
	 * @var int
	 */
	private int $next_id = 1;

	/**
	 * Constructor.
	 *
	 * @param Transport $transport Transport.
	 */
	public function __construct( Transport $transport ) {
		$this->transport = $transport;
	}

	/**
	 * Client for an address and token.
	 *
	 * @param string $url     Address (https).
	 * @param string $token   Token.
	 * @param int    $timeout Seconds per call.
	 * @param string $scheme  Word before the token, "Bearer" or "Key".
	 */
	public static function for_server( string $url, string $token = '', int $timeout = 30, string $scheme = 'Bearer' ): self {
		return new self( new Transport( $url, $token, $timeout, self::$resolve, $scheme ) );
	}

	/**
	 * Opens the session (initialize and notifications/initialized). Safe to call twice.
	 *
	 * @throws AiException On refusal or an unusable answer.
	 */
	public function initialize(): void {
		if ( $this->ready ) {
			return;
		}
		$this->transport->guard();
		$init = $this->transport->post(
			array(
				'jsonrpc' => '2.0',
				'id'      => $this->next_id++,
				'method'  => 'initialize',
				'params'  => array(
					'protocolVersion' => self::PROTOCOL,
					'capabilities'    => new \stdClass(),
					'clientInfo'      => array(
						'name'    => 'autonewshost',
						'version' => '1',
					),
				),
			)
		);
		$this->check_status( $init['status'] );
		if ( null === $init['data'] || isset( $init['data']['error'] ) ) {
			throw new AiException( esc_html__( 'The connector did not accept the connection.', 'autonewshost' ), (int) $init['status'] );
		}
		$this->session = $init['session'];
		$this->transport->post(
			array(
				'jsonrpc' => '2.0',
				'method'  => 'notifications/initialized',
			),
			$this->headers()
		);
		$this->ready = true;
	}

	/**
	 * Lists all tools of the server, page by page (nextCursor).
	 *
	 * @return array<int,Tool>
	 * @throws AiException On failure, and when the server keeps paging after MAX_PAGES pages.
	 */
	public function list_tools(): array {
		$tools  = array();
		$cursor = '';
		for ( $page = 0; $page < self::MAX_PAGES; $page++ ) {
			$answer = $this->request( 'tools/list', '' === $cursor ? array() : array( 'cursor' => $cursor ) );
			if ( ! isset( $answer['result']['tools'] ) || ! is_array( $answer['result']['tools'] ) ) {
				throw new AiException( esc_html__( 'The connector returned no tool list.', 'autonewshost' ), 200 );
			}
			foreach ( $answer['result']['tools'] as $entry ) {
				$tool = Tool::from_array( $entry );
				if ( $tool ) {
					$tools[ $tool->name ] = $tool;
				}
			}
			$next = $answer['result']['nextCursor'] ?? '';
			if ( ! is_string( $next ) || '' === $next ) {
				return array_values( $tools );
			}
			if ( $next === $cursor ) {
				break;
			}
			$cursor = $next;
		}
		throw new AiException( esc_html__( 'The tool list of the connector does not end.', 'autonewshost' ), 200 );
	}

	/**
	 * Calls one tool.
	 *
	 * @param string              $name      Tool name.
	 * @param array<string,mixed> $arguments Arguments.
	 * @return array{text:string,error:bool} Text parts joined; error is the tool's own isError flag.
	 * @throws AiException On protocol failure.
	 */
	public function call_tool( string $name, array $arguments = array() ): array {
		$answer = $this->request(
			'tools/call',
			array(
				'name'      => $name,
				'arguments' => $arguments ? $arguments : new \stdClass(),
			)
		);
		$result = $answer['result'] ?? null;
		if ( ! is_array( $result ) ) {
			throw new AiException( esc_html__( 'The connector returned no result.', 'autonewshost' ) );
		}
		$parts = array();
		foreach ( (array) ( $result['content'] ?? array() ) as $part ) {
			if ( is_array( $part ) && 'text' === ( $part['type'] ?? '' ) && is_string( $part['text'] ?? null ) ) {
				$parts[] = $part['text'];
			}
		}
		return array(
			'text'  => implode( "\n", $parts ),
			'error' => ! empty( $result['isError'] ),
		);
	}

	/**
	 * One request with an id; returns the decoded JSON-RPC answer.
	 *
	 * @param string              $method Method.
	 * @param array<string,mixed> $params Parameters.
	 * @return array<string,mixed>
	 * @throws AiException On failure.
	 */
	private function request( string $method, array $params ): array {
		$this->initialize();
		$payload = array(
			'jsonrpc' => '2.0',
			'id'      => $this->next_id++,
			'method'  => $method,
		);
		if ( $params ) {
			$payload['params'] = $params;
		}
		$reply = $this->transport->post( $payload, $this->headers() );
		$this->check_status( $reply['status'] );
		if ( null === $reply['data'] ) {
			throw new AiException( esc_html__( 'The connector answer cannot be read.', 'autonewshost' ), (int) $reply['status'] );
		}
		if ( isset( $reply['data']['error'] ) ) {
			$message = is_array( $reply['data']['error'] ) ? (string) ( $reply['data']['error']['message'] ?? '' ) : '';
			throw new AiException( esc_html( sprintf( 'MCP %s', mb_substr( $message, 0, 200 ) ) ), (int) $reply['status'] );
		}
		return $reply['data'];
	}

	/**
	 * Session header, if the server gave a session.
	 *
	 * @return array<string,string>
	 */
	private function headers(): array {
		return '' !== $this->session ? array( 'Mcp-Session-Id' => $this->session ) : array();
	}

	/**
	 * Maps status codes to failures.
	 *
	 * @param int $status HTTP status.
	 * @throws AiException On anything outside 2xx.
	 */
	private function check_status( int $status ): void {
		if ( in_array( $status, array( 401, 403 ), true ) ) {
			throw new AiException( esc_html__( 'The connector rejected the token.', 'autonewshost' ), (int) $status );
		}
		if ( $status < 200 || $status >= 300 ) {
			throw new AiException( esc_html( sprintf( 'HTTP %d', $status ) ), (int) $status );
		}
	}
}
