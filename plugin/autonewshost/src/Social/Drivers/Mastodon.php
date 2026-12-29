<?php
/**
 * Driver for Mastodon and compatible servers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Drivers;

use Autonewshost\Social\Core\Channel;
use Autonewshost\Social\Core\Credentials;
use Autonewshost\Social\Core\Message;
use Autonewshost\Social\Core\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the client API with an access token (scopes read:accounts write:statuses
 * write:media). The server address was entered by a person, so only wp_safe_remote_*()
 * and https are used.
 */
final class Mastodon implements Channel {

	public const ID = 'mastodon';

	/**
	 * Largest file that is read into memory for an upload.
	 */
	private const MAX_UPLOAD = 99000000;

	/**
	 * How often a file that is still being processed is asked for.
	 */
	private const POLLS = 5;

	private const VISIBILITY = array( 'public', 'unlisted', 'private' );

	/**
	 * Constructor.
	 *
	 * @param int $poll_seconds Pause between two questions for a processed file.
	 */
	public function __construct( private readonly int $poll_seconds = 3 ) {}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Mastodon';
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields(): array {
		return array(
			'server'     => array(
				'label'    => __( 'Server address', 'autonewshost' ),
				'required' => true,
				'target'   => true,
				'help'     => __( 'For example https://mastodon.social', 'autonewshost' ),
			),
			'token'      => array(
				'label'    => __( 'Access token', 'autonewshost' ),
				'secret'   => true,
				'required' => true,
				'help'     => __( 'Create an application in the account settings under "Development" with the scopes read:accounts, write:statuses and write:media.', 'autonewshost' ),
			),
			'visibility' => array(
				'label' => __( 'Visibility', 'autonewshost' ),
				'help'  => __( 'public (default), unlisted or private.', 'autonewshost' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Credentials $credentials Settings.
	 */
	public function test( Credentials $credentials ): Result {
		$base = self::base( $credentials );
		if ( '' === $base ) {
			return self::no_server();
		}
		$response = $this->request( 'GET', $base . '/api/v1/accounts/verify_credentials', $credentials );
		if ( is_wp_error( $response ) ) {
			return Result::failed( $response->get_error_message() );
		}
		return 200 === self::status( $response ) && ! empty( self::json( $response )['id'] ) ? Result::ok() : Result::failed( self::error( $response ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Message     $message     What to publish.
	 * @param Credentials $credentials Settings.
	 */
	public function publish( Message $message, Credentials $credentials ): Result {
		$base = self::base( $credentials );
		if ( '' === $base ) {
			return self::no_server();
		}
		$short = (string) ( $message->disclosure['short'] ?? '' );
		if ( '' === $short || ! str_contains( $message->text, $short ) ) {
			return Result::failed( __( 'The text does not carry the AI disclosure.', 'autonewshost' ) );
		}
		$visibility = strtolower( $credentials->get( 'visibility' ) );
		$visibility = '' === $visibility ? 'public' : $visibility;
		if ( ! in_array( $visibility, self::VISIBILITY, true ) ) {
			return Result::failed( __( 'Unknown visibility; use public, unlisted or private.', 'autonewshost' ) );
		}
		$blocked = Quota::blocked( self::ID, $credentials->account );
		if ( $blocked ) {
			return $blocked;
		}
		$status = $message->text;
		if ( '' !== $message->link && ! str_contains( $status, $message->link ) ) {
			$status .= "\n\n" . $message->link;
		}
		$body = array(
			'status'     => $status,
			'visibility' => $visibility,
			'language'   => (string) ( $message->disclosure['language'] ?? 'de' ),
		);
		if ( '' !== $message->file ) {
			$media = $this->upload( $base, $message, $credentials );
			if ( $media instanceof Result ) {
				return $media;
			}
			$body['media_ids'] = array( $media );
		}
		$response = $this->request(
			'POST',
			$base . '/api/v1/statuses',
			$credentials,
			array(
				'body'    => wp_json_encode( $body ),
				'headers' => array(
					'Content-Type'    => 'application/json',
					// The server drops a repeated request for an hour.
					'Idempotency-Key' => hash( 'sha256', $message->episode_id . "\n" . $status . "\n" . $message->file ),
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return Result::unknown( $response->get_error_message() );
		}
		$code = self::status( $response );
		$data = self::json( $response );
		if ( 200 === $code && ! empty( $data['id'] ) ) {
			return Result::ok( (string) $data['id'], (string) ( $data['url'] ?? '' ) );
		}
		if ( 429 === $code ) {
			return self::limited( $response, $credentials->account );
		}
		// Only a clear refusal means that nothing happened.
		return $code >= 400 && $code < 500 && 408 !== $code ? Result::failed( self::error( $response ) ) : Result::unknown( self::error( $response ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string      $remote_id   Id of the status.
	 * @param Credentials $credentials Settings.
	 */
	public function delete( string $remote_id, Credentials $credentials ): Result {
		$base = self::base( $credentials );
		if ( '' === $base || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $remote_id ) ) {
			return self::no_server();
		}
		$response = $this->request( 'DELETE', $base . '/api/v1/statuses/' . $remote_id . '?delete_media=true', $credentials );
		if ( is_wp_error( $response ) ) {
			return Result::unknown( $response->get_error_message() );
		}
		$code = self::status( $response );
		if ( 200 === $code || 404 === $code ) {
			return Result::ok();
		}
		if ( 429 === $code ) {
			return self::limited( $response, $credentials->account );
		}
		return Result::failed( self::error( $response ) );
	}

	/**
	 * Uploads the media file. Nothing is public before the status exists, so every problem
	 * here is a clean failure.
	 *
	 * @param string      $base        Server.
	 * @param Message     $message     Message with a file.
	 * @param Credentials $credentials Settings.
	 * @return string|Result Id of the media, or why there is none.
	 */
	private function upload( string $base, Message $message, Credentials $credentials ) {
		$size = is_readable( $message->file ) ? (int) filesize( $message->file ) : 0;
		if ( $size < 1 || $size > self::MAX_UPLOAD || ! preg_match( '#^(image|video|audio)/[a-z0-9.+-]+$#', $message->mime ) ) {
			return Result::failed( __( 'The media file cannot be uploaded to this channel.', 'autonewshost' ) );
		}
		$content = file_get_contents( $message->file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
		if ( false === $content ) {
			return Result::failed( __( 'The media file cannot be uploaded to this channel.', 'autonewshost' ) );
		}
		$boundary    = 'anh' . bin2hex( random_bytes( 16 ) );
		$description = str_replace( array( "\r", "\n" ), ' ', trim( ( $message->disclosure['short'] ?? '' ) . ' ' . $message->title ) );
		$filename    = str_replace( array( '"', "\r", "\n" ), '', basename( $message->file ) );
		$body        = "--{$boundary}\r\nContent-Disposition: form-data; name=\"description\"\r\n\r\n{$description}\r\n"
			. "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"{$filename}\"\r\nContent-Type: {$message->mime}\r\n\r\n"
			. $content . "\r\n--{$boundary}--\r\n";
		unset( $content );
		$response = $this->request(
			'POST',
			$base . '/api/v2/media',
			$credentials,
			array(
				'timeout' => 180,
				'body'    => $body,
				'headers' => array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return Result::failed( $response->get_error_message() );
		}
		$code = self::status( $response );
		if ( 429 === $code ) {
			return self::limited( $response, $credentials->account );
		}
		$id = (string) ( self::json( $response )['id'] ?? '' );
		if ( ! in_array( $code, array( 200, 202 ), true ) || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $id ) ) {
			return Result::failed( self::error( $response ) );
		}
		for ( $poll = 0; 202 === $code && $poll < self::POLLS; ++$poll ) {
			sleep( $this->poll_seconds );
			$response = $this->request( 'GET', $base . '/api/v1/media/' . $id, $credentials );
			if ( ! is_wp_error( $response ) && 200 === self::status( $response ) ) {
				$code = 200;
			}
		}
		return 200 === $code ? $id : Result::failed( __( 'The server has not finished processing the media file.', 'autonewshost' ), 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * One authorised request.
	 *
	 * @param string              $method      HTTP method.
	 * @param string              $url         Address.
	 * @param Credentials         $credentials Settings.
	 * @param array<string,mixed> $args        More arguments.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function request( string $method, string $url, Credentials $credentials, array $args = array() ) {
		$args['method']      = $method;
		$args['redirection'] = 0;
		$args['timeout']     = $args['timeout'] ?? 20;
		$args['headers']     = ( $args['headers'] ?? array() ) + array( 'Authorization' => 'Bearer ' . $credentials->get( 'token' ) );
		return wp_safe_remote_request( $url, $args );
	}

	/**
	 * The server address without a trailing slash, empty if unusable.
	 *
	 * @param Credentials $credentials Settings.
	 */
	private static function base( Credentials $credentials ): string {
		$url   = untrailingslashit( $credentials->get( 'server' ) );
		$parts = wp_parse_url( $url );
		$bad   = ! $parts || 'https' !== ( $parts['scheme'] ?? '' ) || empty( $parts['host'] )
			|| isset( $parts['user'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] );
		return $bad ? '' : $url;
	}

	/**
	 * Refusal for a missing or unusable address.
	 */
	private static function no_server(): Result {
		return Result::failed( __( 'The server address must start with https://.', 'autonewshost' ) );
	}

	/**
	 * Refusal because of the rate limit.
	 *
	 * @param array<string,mixed> $response Response.
	 * @param string              $account  Connection id.
	 */
	private static function limited( array $response, string $account ): Result {
		$reset = strtotime( (string) wp_remote_retrieve_header( $response, 'x-ratelimit-reset' ) );
		$wait  = $reset ? $reset - time() : (int) wp_remote_retrieve_header( $response, 'retry-after' );
		return Quota::block( self::ID, $account, $wait > 0 ? $wait : 5 * MINUTE_IN_SECONDS, self::error( $response ) );
	}

	/**
	 * Status code.
	 *
	 * @param array<string,mixed> $response Response.
	 */
	private static function status( array $response ): int {
		return (int) wp_remote_retrieve_response_code( $response );
	}

	/**
	 * Decoded body.
	 *
	 * @param array<string,mixed> $response Response.
	 * @return array<mixed>
	 */
	private static function json( array $response ): array {
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Message of a refusal.
	 *
	 * @param array<string,mixed> $response Response.
	 */
	private static function error( array $response ): string {
		$error = self::json( $response )['error'] ?? '';
		return 'HTTP ' . self::status( $response ) . ( is_string( $error ) && '' !== $error ? ': ' . sanitize_text_field( $error ) : '' );
	}
}
