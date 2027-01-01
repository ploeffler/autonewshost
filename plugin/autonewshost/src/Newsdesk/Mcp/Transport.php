<?php
/**
 * HTTP side of the MCP client: one JSON-RPC post with the safety rules.
 *
 * Only https, no credentials in the address, no private or local hosts, no
 * redirects, a size limit on the answer and a time limit on the call.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Mcp;

use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Fetch\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Sends JSON-RPC messages to an MCP server (Streamable HTTP, Bearer token).
 */
final class Transport {

	public const MAX_BYTES = 4194304;

	/**
	 * Server address.
	 *
	 * @var string
	 */
	private string $url;

	/**
	 * Token (never put into messages).
	 *
	 * @var string
	 */
	private string $token;

	/**
	 * Word before the token, "Bearer" or "Key".
	 *
	 * @var string
	 */
	private string $scheme;

	/**
	 * Seconds per call.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Look up DNS and reject private addresses.
	 *
	 * @var bool
	 */
	private bool $resolve;

	/**
	 * Constructor.
	 *
	 * @param string $url     Server address (https).
	 * @param string $token   Bearer token, may be empty.
	 * @param int    $timeout Seconds per call (1 to 120).
	 * @param bool   $resolve Check the host's DNS addresses too.
	 * @param string $scheme  Word before the token.
	 */
	public function __construct( string $url, string $token = '', int $timeout = 30, bool $resolve = true, string $scheme = 'Bearer' ) {
		$this->url     = trim( $url );
		$this->token   = $token;
		$this->scheme  = 'Key' === $scheme ? 'Key' : 'Bearer';
		$this->timeout = max( 1, min( 120, $timeout ) );
		$this->resolve = $resolve;
	}

	/**
	 * Throws unless the address may be called.
	 *
	 * @throws AiException When not https or not public.
	 */
	public function guard(): void {
		if ( 'https' !== strtolower( (string) wp_parse_url( $this->url, PHP_URL_SCHEME ) ) ) {
			throw new AiException( esc_html__( 'The connector address must use https.', 'autonewshost' ) );
		}
		if ( ! Url::allowed( $this->url, $this->resolve ) ) {
			throw new AiException( esc_html__( 'The connector address is not a public address.', 'autonewshost' ) );
		}
	}

	/**
	 * Posts one message.
	 *
	 * @param array<string,mixed>  $payload JSON-RPC message.
	 * @param array<string,string> $extra   Extra headers (e.g. Mcp-Session-Id).
	 * @return array{status:int,data:?array<mixed>,session:string,reason:string,retry:int} The reason is the server's own text, masked and short; retry the seconds it asked to wait.
	 * @throws AiException On unsafe addresses and network errors.
	 */
	public function post( array $payload, array $extra = array() ): array {
		$this->guard();
		$headers = array_merge(
			array(
				'Accept'       => 'application/json, text/event-stream',
				'Content-Type' => 'application/json',
			),
			$extra
		);
		if ( '' !== $this->token ) {
			$headers['Authorization'] = $this->scheme . ' ' . $this->token;
		}
		$response = wp_remote_request(
			$this->url,
			array(
				'method'              => 'POST',
				'timeout'             => $this->timeout,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_BYTES,
				'headers'             => $headers,
				'body'                => wp_json_encode( $payload ),
			)
		);
		if ( is_wp_error( $response ) ) {
			throw new AiException( esc_html( Secrets::mask( $response->get_error_message() . '' ) ) );
		}
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) && '' !== $raw ) {
			$data = self::from_event_stream( $raw, (int) ( $payload['id'] ?? 0 ) );
		}
		$session = '';
		$retry   = 0;
		foreach ( (array) ( $response['headers'] ?? array() ) as $name => $value ) {
			$name  = strtolower( (string) $name );
			$value = is_array( $value ) ? (string) reset( $value ) : (string) $value;
			if ( 'mcp-session-id' === $name ) {
				$session = $value;
			}
			if ( 'retry-after' === $name ) {
				$retry = max( 0, (int) $value );
			}
		}
		return array(
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'data'    => is_array( $data ) ? $data : null,
			'session' => $session,
			'reason'  => $this->reason( $raw, is_array( $data ) ? $data : null ),
			'retry'   => $retry,
		);
	}

	/**
	 * The JSON message of a text/event-stream body: the one that answers this request id, else the
	 * last one that decodes. A notification after the answer must not take the answer's place.
	 *
	 * @param string $raw Body.
	 * @param int    $id  JSON-RPC id of the request, 0 for a notification.
	 * @return array<mixed>|null
	 */
	public static function from_event_stream( string $raw, int $id = 0 ): ?array {
		$last  = null;
		$found = null;
		foreach ( preg_split( '/\r?\n\r?\n/', trim( $raw ) ) ?: array() as $event ) {
			$lines = array();
			foreach ( preg_split( '/\r?\n/', $event ) ?: array() as $line ) {
				if ( str_starts_with( $line, 'data:' ) ) {
					$lines[] = ltrim( substr( $line, 5 ) );
				}
			}
			$decoded = $lines ? json_decode( implode( "\n", $lines ), true ) : null;
			if ( ! is_array( $decoded ) ) {
				continue;
			}
			$last = $decoded;
			if ( 0 < $id && (int) ( $decoded['id'] ?? 0 ) === $id ) {
				$found = $decoded;
			}
		}
		return $found ?? $last;
	}

	/**
	 * What the server said: one line, at most 200 characters, never the token of this connector.
	 *
	 * @param string            $raw  Body.
	 * @param array<mixed>|null $data Decoded body.
	 */
	private function reason( string $raw, ?array $data ): string {
		$text = '';
		if ( is_array( $data ) ) {
			$error = $data['error'] ?? null;
			$text  = is_array( $error ) ? (string) ( $error['message'] ?? '' ) : ( is_string( $error ) ? $error : '' );
			if ( '' === $text ) {
				$text = (string) ( $data['message'] ?? '' );
			}
		}
		if ( '' === $text && null === $data ) {
			$text = wp_strip_all_tags( mb_substr( $raw, 0, 400 ) );
		}
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( '' !== $this->token ) {
			$text = str_replace( $this->token, '***', $text );
		}
		return mb_substr( Secrets::mask( $text ), 0, 200 );
	}

	/**
	 * Ends a session. A server that does not know it, or refuses, says nothing about the setup:
	 * the answer is not read and no error is raised.
	 *
	 * @param string $session Session id the server gave.
	 */
	public function delete( string $session ): void {
		if ( '' === $session ) {
			return;
		}
		try {
			$this->guard();
		} catch ( AiException $e ) {
			return;
		}
		$headers = array( 'Mcp-Session-Id' => $session );
		if ( '' !== $this->token ) {
			$headers['Authorization'] = $this->scheme . ' ' . $this->token;
		}
		wp_remote_request(
			$this->url,
			array(
				'method'              => 'DELETE',
				'timeout'             => $this->timeout,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_BYTES,
				'headers'             => $headers,
			)
		);
	}
}
