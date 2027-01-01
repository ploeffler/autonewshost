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
	 * How long to wait before a second try. Tests set a callable, they have no time to lose.
	 *
	 * @var callable|null
	 */
	public static $wait = null;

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
	 * Seconds the server asked to wait before a second try (Retry-After).
	 *
	 * @var int
	 */
	private int $retry = 0;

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
		$this->check_status( $init );
		if ( null === $init['data'] || isset( $init['data']['error'] ) ) {
			/* translators: %d: HTTP status of the answer */
			throw new AiException( esc_html( $this->saying( __( 'The connector did not accept the connection (HTTP %d).', 'autonewshost' ), (int) $init['status'], (string) $init['reason'] ) ), (int) $init['status'] );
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
	 * Lists all tools of the server, page by page (nextCursor). A busy or disturbed server, and a session
	 * the server forgot, are tried once more; a tool call is never repeated.
	 *
	 * @return array<int,Tool>
	 * @throws AiException On failure, and when the server keeps paging after MAX_PAGES pages.
	 */
	public function list_tools(): array {
		try {
			return $this->pages();
		} catch ( AiException $e ) {
			$code = (int) $e->getCode();
			if ( ! in_array( $code, array( 404, 429 ), true ) && $code < 500 ) {
				throw $e;
			}
			if ( 404 === $code ) {
				$this->ready   = false;
				$this->session = '';
			} else {
				$this->pause( $this->retry );
			}
			return $this->pages();
		}
	}

	/**
	 * Ends the session, so the server does not keep one for every check. A refusal is no error.
	 */
	public function close(): void {
		$session       = $this->session;
		$this->session = '';
		$this->ready   = false;
		if ( '' !== $session ) {
			$this->transport->delete( $session );
		}
	}

	/**
	 * Waits as long as the server asked, at most half a minute.
	 *
	 * @param int $seconds Seconds.
	 */
	private function pause( int $seconds ): void {
		$seconds = max( 0, min( 30, $seconds ) );
		if ( $seconds < 1 ) {
			return;
		}
		if ( is_callable( self::$wait ) ) {
			( self::$wait )( $seconds );
			return;
		}
		sleep( $seconds );
	}

	/**
	 * The pages of tools/list.
	 *
	 * @return array<int,Tool>
	 * @throws AiException On failure, and when the server keeps paging after MAX_PAGES pages.
	 */
	private function pages(): array {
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
		$this->check_status( $reply );
		if ( null === $reply['data'] ) {
			/* translators: %d: HTTP status of the answer */
			throw new AiException( esc_html( $this->saying( __( 'The connector answer cannot be read (HTTP %d).', 'autonewshost' ), (int) $reply['status'], (string) $reply['reason'] ) ), (int) $reply['status'] );
		}
		if ( isset( $reply['data']['error'] ) ) {
			$message = is_array( $reply['data']['error'] ) ? (string) ( $reply['data']['error']['message'] ?? '' ) : '';
			$message = '' !== trim( $message ) ? $message : (string) $reply['reason'];
			/* translators: %s: what the server said */
			throw new AiException( esc_html( sprintf( __( 'The connector refused the request: %s', 'autonewshost' ), mb_substr( trim( $message ), 0, 200 ) ) ), (int) $reply['status'] );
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
	 * Maps status codes to failures and keeps the server's own words.
	 *
	 * @param array<string,mixed> $reply Answer of the transport.
	 * @throws AiException On anything outside 2xx.
	 */
	private function check_status( array $reply ): void {
		$status      = (int) ( $reply['status'] ?? 0 );
		$reason      = (string) ( $reply['reason'] ?? '' );
		$this->retry = (int) ( $reply['retry'] ?? 0 );
		if ( 401 === $status || 403 === $status ) {
			/* translators: %d: HTTP status of the answer */
			throw new AiException( esc_html( $this->saying( __( 'The connector rejected the token (HTTP %d).', 'autonewshost' ), $status, $reason ) ), (int) $status );
		}
		if ( 429 === $status ) {
			/* translators: %d: HTTP status of the answer */
			throw new AiException( esc_html( $this->saying( __( 'The service is slowing down (HTTP %d): it asks for fewer calls. Try again later.', 'autonewshost' ), $status, $reason ) ), (int) $status );
		}
		if ( $status >= 500 ) {
			/* translators: %d: HTTP status of the answer */
			throw new AiException( esc_html( $this->saying( __( 'The service is disturbed (HTTP %d).', 'autonewshost' ), $status, $reason ) ), (int) $status );
		}
		if ( 404 === $status ) {
			/* translators: %d: HTTP status of the answer */
			throw new AiException( esc_html( $this->saying( __( 'The server does not know this session or this address any more (HTTP %d).', 'autonewshost' ), $status, $reason ) ), (int) $status );
		}
		if ( $status < 200 || $status >= 300 ) {
			/* translators: %d: HTTP status of the answer */
			throw new AiException( esc_html( $this->saying( __( 'The connector answered with HTTP %d.', 'autonewshost' ), $status, $reason ) ), (int) $status );
		}
	}

	/**
	 * A failure text: the status number, and the server's own words when it gave some.
	 *
	 * @param string $text   Text with the status placeholder.
	 * @param int    $status HTTP status.
	 * @param string $reason Reason of the server.
	 */
	private function saying( string $text, int $status, string $reason ): string {
		$said = sprintf( $text, $status );
		return '' === $reason ? $said : $said . ' ' . $reason;
	}
}
