<?php
/**
 * Driver for Bluesky (AT Protocol).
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
 * Signs in with an app password for every action. The server address was entered by a
 * person, so only wp_safe_remote_*() and https are used; password and session never go to
 * another host. A video goes through Bluesky's video service with a token that is only
 * valid for that upload.
 */
final class Bluesky implements Channel {

	public const ID = 'bluesky';

	private const VIDEO_SERVICE = 'https://video.bsky.app';

	private const COLLECTION = 'app.bsky.feed.post';

	/**
	 * Limits of a post record.
	 */
	private const MAX_GRAPHEMES = 300;
	private const MAX_BYTES     = 3000;

	private const MAX_IMAGE = 2000000;

	/**
	 * Largest video that is read into memory for an upload.
	 */
	private const MAX_VIDEO = 99000000;

	/**
	 * Constructor.
	 *
	 * @param int $poll_seconds Pause between two questions for a processed video.
	 * @param int $polls        How often a video that is still being processed is asked for.
	 */
	public function __construct( private readonly int $poll_seconds = 3, private readonly int $polls = 40 ) {}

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
		return 'Bluesky';
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields(): array {
		return array(
			'server'   => array(
				'label'    => __( 'Server address', 'autonewshost' ),
				'required' => true,
				'target'   => true,
				'help'     => __( 'Usually https://bsky.social', 'autonewshost' ),
			),
			'handle'   => array(
				'label'    => __( 'Handle', 'autonewshost' ),
				'required' => true,
				'help'     => __( 'For example name.bsky.social', 'autonewshost' ),
			),
			'password' => array(
				'label'    => __( 'App password', 'autonewshost' ),
				'secret'   => true,
				'required' => true,
				'help'     => __( 'Create an app password in the Bluesky settings; never enter the password of the account.', 'autonewshost' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Credentials $credentials Settings.
	 */
	public function test( Credentials $credentials ): Result {
		$session = $this->session( $credentials );
		return $session instanceof Result ? $session : Result::ok();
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
		$text = $message->text;
		if ( '' !== $message->link && ! str_contains( $text, $message->link ) ) {
			$text .= "\n\n" . $message->link;
		}
		$graphemes = function_exists( 'grapheme_strlen' ) ? (int) grapheme_strlen( $text ) : mb_strlen( $text, 'UTF-8' );
		if ( $graphemes > self::MAX_GRAPHEMES || strlen( $text ) > self::MAX_BYTES ) {
			return Result::failed( __( 'The text is too long for Bluesky.', 'autonewshost' ) );
		}
		$blocked = Quota::blocked( self::ID, $credentials->account );
		if ( $blocked ) {
			return $blocked;
		}
		$session = $this->session( $credentials );
		if ( $session instanceof Result ) {
			return $session;
		}
		$record = array(
			'$type'     => self::COLLECTION,
			'text'      => $text,
			'createdAt' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'langs'     => array( (string) ( $message->disclosure['language'] ?? 'de' ) ),
		);
		$facets = self::facets( $text, $message->link );
		if ( $facets ) {
			$record['facets'] = $facets;
		}
		if ( '' !== $message->file ) {
			$embed = $this->embed( $message, $session );
			if ( $embed instanceof Result ) {
				return $embed;
			}
			$record['embed'] = $embed;
		}
		$response = self::request(
			'POST',
			$session['base'] . '/xrpc/com.atproto.repo.createRecord',
			$session['token'],
			self::encoded(
				array(
					'repo'       => $session['did'],
					'collection' => self::COLLECTION,
					'record'     => $record,
				)
			)
		);
		if ( is_wp_error( $response ) ) {
			return Result::unknown( $response->get_error_message() );
		}
		$code = self::status( $response );
		$uri  = (string) ( self::json( $response )['uri'] ?? '' );
		if ( 200 === $code ) {
			$rkey = self::rkey( $uri, $session['did'] );
			return '' === $rkey
				? Result::unknown( __( 'Bluesky answered without a post address.', 'autonewshost' ) )
				: Result::ok( $uri, 'https://bsky.app/profile/' . $session['did'] . '/post/' . $rkey );
		}
		if ( 429 === $code ) {
			return self::limited( $response, $session['account'] );
		}
		// Only a clear refusal means that nothing happened.
		return $code >= 400 && $code < 500 && 408 !== $code ? Result::failed( self::error( $response ) ) : Result::unknown( self::error( $response ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string      $remote_id   AT address of the post.
	 * @param Credentials $credentials Settings.
	 */
	public function delete( string $remote_id, Credentials $credentials ): Result {
		$session = $this->session( $credentials );
		if ( $session instanceof Result ) {
			return $session;
		}
		$rkey = self::rkey( $remote_id, $session['did'] );
		if ( '' === $rkey ) {
			return Result::failed( __( 'This post belongs to another account.', 'autonewshost' ) );
		}
		// Deleting a post that is gone already is a success for the service too.
		$response = self::request(
			'POST',
			$session['base'] . '/xrpc/com.atproto.repo.deleteRecord',
			$session['token'],
			self::encoded(
				array(
					'repo'       => $session['did'],
					'collection' => self::COLLECTION,
					'rkey'       => $rkey,
				)
			)
		);
		if ( is_wp_error( $response ) ) {
			return Result::unknown( $response->get_error_message() );
		}
		if ( 429 === self::status( $response ) ) {
			return self::limited( $response, $session['account'] );
		}
		return 200 === self::status( $response ) ? Result::ok() : Result::failed( self::error( $response ) );
	}

	/**
	 * Signs in.
	 *
	 * @param Credentials $credentials Settings.
	 * @return array{base:string,token:string,did:string,pds:string,account:string}|Result
	 */
	private function session( Credentials $credentials ) {
		$base  = untrailingslashit( $credentials->get( 'server' ) );
		$parts = wp_parse_url( $base );
		if ( ! $parts || 'https' !== ( $parts['scheme'] ?? '' ) || empty( $parts['host'] )
			|| isset( $parts['user'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return Result::failed( __( 'The server address must start with https://.', 'autonewshost' ) );
		}
		$response = self::request(
			'POST',
			$base . '/xrpc/com.atproto.server.createSession',
			'',
			self::encoded(
				array(
					'identifier' => ltrim( $credentials->get( 'handle' ), '@' ),
					'password'   => $credentials->get( 'password' ),
				)
			)
		);
		if ( is_wp_error( $response ) ) {
			return Result::failed( $response->get_error_message() );
		}
		if ( 429 === self::status( $response ) ) {
			return self::limited( $response, $credentials->account );
		}
		$data  = self::json( $response );
		$token = (string) ( $data['accessJwt'] ?? '' );
		$did   = (string) ( $data['did'] ?? '' );
		if ( 200 !== self::status( $response ) || '' === $token || ! preg_match( '/^did:[a-z]+:[A-Za-z0-9._:-]{1,200}$/', $did ) ) {
			return Result::failed( self::error( $response ) );
		}
		// The server that stores the account; only its name goes into the upload token.
		$pds = (string) $parts['host'];
		foreach ( (array) ( $data['didDoc']['service'] ?? array() ) as $service ) {
			if ( str_ends_with( (string) ( $service['id'] ?? '' ), '#atproto_pds' ) ) {
				$host = (string) wp_parse_url( (string) ( $service['serviceEndpoint'] ?? '' ), PHP_URL_HOST );
				$pds  = '' === $host ? $pds : $host;
			}
		}
		return array(
			'base'    => $base,
			'token'   => $token,
			'did'     => $did,
			'pds'     => $pds,
			'account' => $credentials->account,
		);
	}

	/**
	 * Uploads the media file. Nothing is public before the post exists, so every problem
	 * here is a clean failure.
	 *
	 * @param Message                                               $message Message with a file.
	 * @param array{base:string,token:string,did:string,pds:string,account:string} $session Session.
	 * @return array<string,mixed>|Result Embed of the post, or why there is none.
	 */
	private function embed( Message $message, array $session ) {
		$video = 'video/mp4' === $message->mime;
		$image = (bool) preg_match( '#^image/(jpeg|png|webp|gif)$#', $message->mime );
		$size  = is_readable( $message->file ) ? (int) filesize( $message->file ) : 0;
		if ( $size < 1 || ( ! $video && ! $image ) || $size > ( $video ? self::MAX_VIDEO : self::MAX_IMAGE ) ) {
			return self::no_media();
		}
		$content = file_get_contents( $message->file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
		if ( false === $content ) {
			return self::no_media();
		}
		$alt   = trim( ( $message->disclosure['short'] ?? '' ) . ' ' . $message->title );
		$blob  = $video ? $this->video( $content, $message, $session ) : $this->blob( $content, $message->mime, $session );
		$ratio = self::ratio( $message->file, $video );
		unset( $content );
		if ( $blob instanceof Result ) {
			return $blob;
		}
		if ( $video ) {
			return array(
				'$type' => 'app.bsky.embed.video',
				'video' => $blob,
				'alt'   => $alt,
			) + $ratio;
		}
		return array(
			'$type'  => 'app.bsky.embed.images',
			'images' => array(
				array(
					'image' => $blob,
					'alt'   => $alt,
				) + $ratio,
			),
		);
	}

	/**
	 * Stores an image at the account's server.
	 *
	 * @param string                                                $content Bytes.
	 * @param string                                                $mime    Type.
	 * @param array{base:string,token:string,did:string,pds:string,account:string} $session Session.
	 * @return array<string,mixed>|Result
	 */
	private function blob( string $content, string $mime, array $session ) {
		$response = self::request( 'POST', $session['base'] . '/xrpc/com.atproto.repo.uploadBlob', $session['token'], $content, $mime, 120 );
		if ( is_wp_error( $response ) ) {
			return Result::failed( $response->get_error_message() );
		}
		if ( 429 === self::status( $response ) ) {
			return self::limited( $response, $session['account'] );
		}
		$blob = self::json( $response )['blob'] ?? null;
		return 200 === self::status( $response ) && is_array( $blob ) ? $blob : Result::failed( self::error( $response ) );
	}

	/**
	 * Sends a video to the video service and waits until it is processed. A video the service
	 * knows already is answered with its blob, whatever the status says.
	 *
	 * @param string                                                $content Bytes.
	 * @param Message                                               $message Message.
	 * @param array{base:string,token:string,did:string,pds:string,account:string} $session Session.
	 * @return array<string,mixed>|Result
	 */
	private function video( string $content, Message $message, array $session ) {
		$response = self::request(
			'GET',
			add_query_arg(
				array(
					'aud' => rawurlencode( 'did:web:' . $session['pds'] ),
					'lxm' => 'com.atproto.repo.uploadBlob',
					'exp' => time() + 30 * MINUTE_IN_SECONDS,
				),
				$session['base'] . '/xrpc/com.atproto.server.getServiceAuth'
			),
			$session['token']
		);
		if ( is_wp_error( $response ) ) {
			return Result::failed( $response->get_error_message() );
		}
		$token = (string) ( self::json( $response )['token'] ?? '' );
		if ( 200 !== self::status( $response ) || '' === $token ) {
			return Result::failed( self::error( $response ) );
		}
		$response = self::request(
			'POST',
			add_query_arg(
				array(
					'did'  => rawurlencode( $session['did'] ),
					'name' => rawurlencode( basename( $message->file ) ),
				),
				self::VIDEO_SERVICE . '/xrpc/app.bsky.video.uploadVideo'
			),
			$token,
			$content,
			$message->mime,
			180
		);
		for ( $poll = 0; ; ++$poll ) {
			if ( is_wp_error( $response ) ) {
				// A lost upload ends the attempt, a lost question is asked again.
				if ( 0 === $poll ) {
					return Result::failed( $response->get_error_message() );
				}
			} else {
				if ( 429 === self::status( $response ) ) {
					return self::limited( $response, $session['account'] );
				}
				$data = self::json( $response );
				$job  = is_array( $data['jobStatus'] ?? null ) ? $data['jobStatus'] : $data;
				if ( is_array( $job['blob'] ?? null ) ) {
					return $job['blob'];
				}
				if ( 0 === $poll ) {
					$id = (string) ( $job['jobId'] ?? '' );
					if ( ! preg_match( '/^[A-Za-z0-9_-]{1,128}$/', $id ) ) {
						return Result::failed( self::error( $response ) );
					}
				}
				if ( 'JOB_STATE_FAILED' === ( $job['state'] ?? '' ) ) {
					return Result::failed( sanitize_text_field( (string) ( $job['message'] ?? $job['error'] ?? __( 'Bluesky could not process the video.', 'autonewshost' ) ) ) );
				}
			}
			if ( $poll >= $this->polls ) {
				return Result::failed( __( 'The server has not finished processing the media file.', 'autonewshost' ), 5 * MINUTE_IN_SECONDS );
			}
			sleep( $this->poll_seconds );
			$response = self::request( 'GET', self::VIDEO_SERVICE . '/xrpc/app.bsky.video.getJobStatus?jobId=' . $id, '' );
		}
	}

	/**
	 * Makes the link and the hashtags clickable. Positions are counted in bytes.
	 *
	 * @param string $text Text of the post.
	 * @param string $link Link contained in it, may be empty.
	 * @return array<int,array<string,mixed>>
	 */
	private static function facets( string $text, string $link ): array {
		$facets = array();
		$add    = static function ( int $start, int $length, array $feature ) use ( &$facets ): void {
			$facets[] = array(
				'index'    => array(
					'byteStart' => $start,
					'byteEnd'   => $start + $length,
				),
				'features' => array( $feature ),
			);
		};
		$at     = '' === $link ? false : strpos( $text, $link );
		if ( false !== $at ) {
			$add(
				$at,
				strlen( $link ),
				array(
					'$type' => 'app.bsky.richtext.facet#link',
					'uri'   => $link,
				)
			);
		}
		preg_match_all( '/(?<=^|\s)#([\p{L}\p{M}\p{N}_]+)/u', $text, $tags, PREG_OFFSET_CAPTURE );
		foreach ( $tags[1] as $tag ) {
			$add(
				$tag[1] - 1,
				strlen( $tag[0] ) + 1,
				array(
					'$type' => 'app.bsky.richtext.facet#tag',
					'tag'   => $tag[0],
				)
			);
		}
		return $facets;
	}

	/**
	 * Width and height, so that an upright video is shown upright.
	 *
	 * @param string $file  Path.
	 * @param bool   $video Whether it is a video.
	 * @return array{aspectRatio?:array{width:int,height:int}}
	 */
	private static function ratio( string $file, bool $video ): array {
		if ( $video ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			$data = (array) wp_read_video_metadata( $file );
		} else {
			$size = wp_getimagesize( $file );
			$data = $size ? array(
				'width'  => $size[0],
				'height' => $size[1],
			) : array();
		}
		$width  = (int) ( $data['width'] ?? 0 );
		$height = (int) ( $data['height'] ?? 0 );
		return $width > 0 && $height > 0 ? array(
			'aspectRatio' => array(
				'width'  => $width,
				'height' => $height,
			),
		) : array();
	}

	/**
	 * Key of a post of this account, empty for anything else.
	 *
	 * @param string $uri AT address.
	 * @param string $did Account.
	 */
	private static function rkey( string $uri, string $did ): string {
		$pattern = '#^at://' . preg_quote( $did, '#' ) . '/' . preg_quote( self::COLLECTION, '#' ) . '/([A-Za-z0-9._~-]{1,512})$#';
		return preg_match( $pattern, $uri, $match ) ? $match[1] : '';
	}

	/**
	 * One request.
	 *
	 * @param string $method  HTTP method.
	 * @param string $url     Address.
	 * @param string $token   Bearer token, empty for none.
	 * @param string $body    Body.
	 * @param string $type    Content type of the body.
	 * @param int    $timeout Seconds.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function request( string $method, string $url, string $token, string $body = '', string $type = 'application/json', int $timeout = 20 ) {
		$args = array(
			'method'      => $method,
			'redirection' => 0,
			'timeout'     => $timeout,
			'headers'     => '' === $token ? array() : array( 'Authorization' => 'Bearer ' . $token ),
		);
		if ( '' !== $body ) {
			$args['body']                    = $body;
			$args['headers']['Content-Type'] = $type;
		}
		return wp_safe_remote_request( $url, $args );
	}

	/**
	 * JSON body.
	 *
	 * @param array<string,mixed> $data Data.
	 */
	private static function encoded( array $data ): string {
		return (string) wp_json_encode( $data );
	}

	/**
	 * Refusal for a file Bluesky does not take.
	 */
	private static function no_media(): Result {
		return Result::failed( __( 'The media file cannot be uploaded to this channel.', 'autonewshost' ) );
	}

	/**
	 * Refusal because of the rate limit.
	 *
	 * @param array<string,mixed> $response Response.
	 * @param string              $account  Connection id.
	 */
	private static function limited( array $response, string $account ): Result {
		$reset = (int) wp_remote_retrieve_header( $response, 'ratelimit-reset' );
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
		$data  = self::json( $response );
		$parts = array_filter( array( $data['error'] ?? '', $data['message'] ?? '' ), 'is_string' );
		return trim( 'HTTP ' . self::status( $response ) . ': ' . sanitize_text_field( implode( ' ', $parts ) ), ': ' );
	}
}
