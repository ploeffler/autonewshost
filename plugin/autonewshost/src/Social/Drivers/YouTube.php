<?php
/**
 * Driver for YouTube (Data API v3), upload only.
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
 * The person creates the OAuth client and the refresh token once (scope youtube.upload).
 * Videos are sent with the resumable protocol in pieces and are always declared as
 * synthetic media. Deleting is not part of that scope.
 */
final class YouTube implements Channel {

	public const ID = 'youtube';

	private const TOKEN_URL  = 'https://oauth2.googleapis.com/token';
	private const UPLOAD_URL = 'https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet%2Cstatus';

	private const SCOPES = array(
		'https://www.googleapis.com/auth/youtube.upload',
		'https://www.googleapis.com/auth/youtube',
		'https://www.googleapis.com/auth/youtube.force-ssl',
	);

	private const PRIVACY = array( 'private', 'unlisted', 'public' );

	/**
	 * News & Politics.
	 */
	private const CATEGORY = '25';

	private const MAX_DESCRIPTION = 5000;
	private const MAX_TITLE       = 100;

	/**
	 * Failed pieces after which an upload is given up.
	 */
	private const RETRIES = 3;

	/**
	 * Constructor.
	 *
	 * @param int $chunk Bytes per piece, a multiple of 256 KiB.
	 */
	public function __construct( private readonly int $chunk = 8 * MB_IN_BYTES ) {}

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
		return 'YouTube';
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields(): array {
		return array(
			'client_id'     => array(
				'label'    => __( 'OAuth client ID', 'autonewshost' ),
				'required' => true,
				'help'     => __( 'From your project in the Google Cloud console with the YouTube Data API v3 enabled.', 'autonewshost' ),
			),
			'client_secret' => array(
				'label'    => __( 'OAuth client secret', 'autonewshost' ),
				'secret'   => true,
				'required' => true,
			),
			'refresh_token' => array(
				'label'    => __( 'Refresh token', 'autonewshost' ),
				'secret'   => true,
				'required' => true,
				'help'     => __( 'Created once for the channel with the scope youtube.upload.', 'autonewshost' ),
			),
			'privacy'       => array(
				'label' => __( 'Visibility', 'autonewshost' ),
				'help'  => __( 'private (default), unlisted or public. Google keeps uploads of unaudited projects private.', 'autonewshost' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Credentials $credentials Settings.
	 */
	public function test( Credentials $credentials ): Result {
		$token = $this->access_token( $credentials );
		return $token instanceof Result ? $token : Result::ok();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Message     $message     What to publish.
	 * @param Credentials $credentials Settings.
	 */
	public function publish( Message $message, Credentials $credentials ): Result {
		$short = (string) ( $message->disclosure['short'] ?? '' );
		if ( '' === $short || ! str_contains( $message->text, $short ) ) {
			return Result::failed( __( 'The text does not carry the AI disclosure.', 'autonewshost' ) );
		}
		$size = '' !== $message->file && is_readable( $message->file ) ? (int) filesize( $message->file ) : 0;
		if ( $size < 1 || ! str_starts_with( $message->mime, 'video/' ) ) {
			return Result::failed( __( 'YouTube needs a video file.', 'autonewshost' ) );
		}
		$description = $message->text;
		if ( '' !== $message->link && ! str_contains( $description, $message->link ) ) {
			$description .= "\n\n" . $message->link;
		}
		if ( strlen( $description ) > self::MAX_DESCRIPTION || preg_match( '/[<>]/', $description ) ) {
			return Result::failed( __( 'The text is too long for YouTube or contains angle brackets.', 'autonewshost' ) );
		}
		$privacy = strtolower( $credentials->get( 'privacy' ) );
		$privacy = '' === $privacy ? 'private' : $privacy;
		if ( ! in_array( $privacy, self::PRIVACY, true ) ) {
			return Result::failed( __( 'Unknown visibility; use private, unlisted or public.', 'autonewshost' ) );
		}
		$blocked = Quota::blocked( self::ID, $credentials->account );
		if ( $blocked ) {
			return $blocked;
		}
		$token = $this->access_token( $credentials );
		if ( $token instanceof Result ) {
			return $token;
		}
		$title = trim( str_replace( array( '<', '>' ), '', $message->title ) );
		$title = mb_substr( '' === $title ? (string) ( $message->disclosure['overlay'] ?? '' ) : $title, 0, self::MAX_TITLE );

		$response = wp_safe_remote_post(
			self::UPLOAD_URL,
			array(
				'timeout'     => 30,
				'redirection' => 0,
				'headers'     => array(
					'Authorization'           => 'Bearer ' . $token,
					'Content-Type'            => 'application/json; charset=UTF-8',
					'X-Upload-Content-Length' => (string) $size,
					'X-Upload-Content-Type'   => $message->mime,
				),
				'body'        => wp_json_encode(
					array(
						'snippet' => array(
							'title'       => $title,
							'description' => $description,
							'categoryId'  => self::CATEGORY,
						),
						'status'  => array(
							'privacyStatus'           => $privacy,
							'selfDeclaredMadeForKids' => false,
							'containsSyntheticMedia'  => true,
						),
					)
				),
			)
		);
		// Without the file no video can exist.
		if ( is_wp_error( $response ) ) {
			return Result::failed( $response->get_error_message() );
		}
		if ( 200 !== self::status( $response ) ) {
			return self::refusal( $response, $credentials->account );
		}
		$session = (string) wp_remote_retrieve_header( $response, 'location' );
		$host    = (string) wp_parse_url( $session, PHP_URL_HOST );
		if ( 'https' !== wp_parse_url( $session, PHP_URL_SCHEME ) || ! str_ends_with( $host, '.googleapis.com' ) ) {
			return Result::failed( __( 'YouTube gave no usable upload address.', 'autonewshost' ) );
		}
		return $this->send( $session, $token, $message, $size, $credentials->account );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string      $remote_id   Video id.
	 * @param Credentials $credentials Settings.
	 */
	public function delete( string $remote_id, Credentials $credentials ): Result {
		return Result::unsupported();
	}

	/**
	 * Sends the file piece by piece. The video exists only once the last byte has arrived,
	 * so the outcome is unclear only if the piece with that byte got no clear answer.
	 *
	 * @param string  $session Upload address.
	 * @param string  $token   Access token.
	 * @param Message $message Message.
	 * @param int     $size    Bytes of the file.
	 * @param string  $account Connection id.
	 */
	private function send( string $session, string $token, Message $message, int $size, string $account ): Result {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions -- long upload in a background run.
		}
		$handle = fopen( $message->file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- read in pieces.
		if ( ! $handle ) {
			return Result::failed( __( 'The media file cannot be read.', 'autonewshost' ) );
		}
		$offset    = 0;
		$failures  = 0;
		$last_sent = false;
		$query     = false;
		$error     = '';
		try {
			while ( $failures < self::RETRIES ) {
				$body  = '';
				$range = "bytes */{$size}";
				if ( ! $query ) {
					fseek( $handle, $offset );
					$body  = (string) fread( $handle, min( $this->chunk, $size - $offset ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
					$end   = $offset + strlen( $body ) - 1;
					$range = "bytes {$offset}-{$end}/{$size}";
					if ( '' === $body ) {
						return Result::failed( __( 'The media file cannot be read.', 'autonewshost' ) );
					}
					$last_sent = $last_sent || $end + 1 >= $size;
				}
				$response = wp_safe_remote_request(
					$session,
					array(
						'method'      => 'PUT',
						'timeout'     => 300,
						'redirection' => 0,
						'headers'     => array(
							'Authorization'  => 'Bearer ' . $token,
							'Content-Type'   => $message->mime,
							'Content-Length' => (string) strlen( $body ),
							'Content-Range'  => $range,
						),
						'body'        => $body,
					)
				);
				$code     = is_wp_error( $response ) ? 0 : self::status( $response );
				if ( 200 === $code || 201 === $code ) {
					$id = (string) ( self::json( $response )['id'] ?? '' );
					return preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $id )
						? Result::ok( $id, 'https://www.youtube.com/watch?v=' . $id )
						: Result::unknown( __( 'YouTube answered without a video id.', 'autonewshost' ) );
				}
				if ( 308 === $code ) {
					$received = preg_match( '/-(\d+)$/', (string) wp_remote_retrieve_header( $response, 'range' ), $match ) ? (int) $match[1] + 1 : 0;
					// Without progress this would go on forever.
					$failures = $received > $offset ? 0 : $failures + 1;
					$offset   = min( $received, $size );
					// All bytes are not there, so there is no video yet.
					$last_sent = $last_sent && $offset >= $size;
					$query     = $offset >= $size;
					continue;
				}
				if ( 0 !== $code && $code < 500 ) {
					return self::refusal( $response, $account );
				}
				$error = 0 === $code ? $response->get_error_message() : 'HTTP ' . $code;
				++$failures;
				// Ask how far the upload got before sending more.
				$query = true;
			}
		} finally {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$error = '' === $error ? __( 'The upload made no progress.', 'autonewshost' ) : $error;
		return $last_sent ? Result::unknown( $error ) : Result::failed( $error );
	}

	/**
	 * A fresh access token.
	 *
	 * @param Credentials $credentials Settings.
	 * @return string|Result
	 */
	private function access_token( Credentials $credentials ) {
		$response = wp_safe_remote_post(
			self::TOKEN_URL,
			array(
				'timeout'     => 20,
				'redirection' => 0,
				'body'        => array(
					'grant_type'    => 'refresh_token',
					'client_id'     => $credentials->get( 'client_id' ),
					'client_secret' => $credentials->get( 'client_secret' ),
					'refresh_token' => $credentials->get( 'refresh_token' ),
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return Result::failed( $response->get_error_message() );
		}
		$data  = self::json( $response );
		$token = (string) ( $data['access_token'] ?? '' );
		if ( 200 !== self::status( $response ) || '' === $token ) {
			return Result::failed( 'HTTP ' . self::status( $response ) . ': ' . sanitize_text_field( (string) ( $data['error'] ?? '' ) ) );
		}
		if ( isset( $data['scope'] ) && ! array_intersect( self::SCOPES, explode( ' ', (string) $data['scope'] ) ) ) {
			return Result::failed( __( 'The refresh token does not allow uploads (scope youtube.upload).', 'autonewshost' ) );
		}
		return $token;
	}

	/**
	 * A clear refusal; quota errors block the channel until the quota is renewed.
	 *
	 * @param array<string,mixed> $response Response.
	 * @param string              $account  Connection id.
	 */
	private static function refusal( array $response, string $account ): Result {
		$code   = self::status( $response );
		$data   = self::json( $response );
		$reason = (string) ( $data['error']['errors'][0]['reason'] ?? '' );
		$error  = 'HTTP ' . $code . ': ' . sanitize_text_field( $reason . ' ' . (string) ( $data['error']['message'] ?? '' ) );
		if ( in_array( $reason, array( 'quotaExceeded', 'dailyLimitExceeded', 'uploadLimitExceeded' ), true ) ) {
			// Google renews the daily quota at midnight Pacific time.
			$midnight = new \DateTimeImmutable( 'tomorrow', new \DateTimeZone( 'America/Los_Angeles' ) );
			return Quota::block( self::ID, $account, $midnight->getTimestamp() - time(), $error );
		}
		if ( 429 === $code || in_array( $reason, array( 'rateLimitExceeded', 'userRateLimitExceeded' ), true ) ) {
			return Quota::block( self::ID, $account, max( 5 * MINUTE_IN_SECONDS, (int) wp_remote_retrieve_header( $response, 'retry-after' ) ), $error );
		}
		return Result::failed( $error );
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
}
