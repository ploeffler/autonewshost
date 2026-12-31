<?php
/**
 * Videos with a speaking person from fal.ai.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Fal\Importer;
use Autonewshost\Fal\McpJobs;
use Autonewshost\Fal\RelayError;
use Autonewshost\Fal\Shelf\Shows;
use Autonewshost\Newsdesk\AI\Base;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Connections\Status as ConnectionStatus;
use Autonewshost\Newsdesk\Fetch\Drivers\Http;
use Autonewshost\Newsdesk\Publish\Image\Fal;
use Autonewshost\Render\Core\Media;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Status;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- local temporary files.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; AvatarRenderer masks and stores the text.

/**
 * Orders over MCP, else through the queue of fal (see Fal\McpJobs). Picture and sound go into the
 * file storage of fal, where they expire after a day; MCP cannot set that date. A picture kept at
 * fal (Fal\Shelf) is used from there. An order is kept as its status, result and cancel address,
 * with its request number.
 *
 * Fields, prices and limits as read at fal on PRICES_FROM, see docs/avatare.md.
 */
final class FalDriver implements SoundDriver, Checkable, Expressive, Gratis, PcmSpeech {

	public const ID = 'fal';

	public const HEYGEN = 'heygen/avatar-6/turbo/image-to-video';
	public const KLING  = 'fal-ai/kling-video/ai-avatar/v2/standard';
	public const H3     = 'minimax/h3-max/reference-to-video';
	public const LTX    = 'fal-ai/ltx-2.3-22b/distilled/audio-to-video';
	public const SPEECH = 'fal-ai/minimax/speech-2.8-hd';

	public const ELEVEN = 'elevenlabs/tts/eleven-v4';

	/**
	 * Before the name of an ElevenLabs voice, so that it never meets one of MiniMax.
	 */
	public const ELEVEN_PREFIX = 'eleven:';

	public const PRICES_FROM = '2026-12-31';

	/**
	 * Fal names a limit only for H3 Max. HeyGen itself allows 600 seconds. Kling itself allows
	 * 300 seconds and 5 MB, which is 100 seconds of the sound sent here. LTX makes at most 481
	 * frames, which is 20 seconds at LTX_FPS. It is billed by megapixel of video.
	 *
	 * The first size is the one used until another is chosen; its price is that of the model.
	 * Models without `sizes` cannot be told a size.
	 */
	private const MODELS = array(
		self::HEYGEN => array(
			'label'          => 'HeyGen Avatar 6 Turbo',
			'usd_per_minute' => 3.0,
			'max_seconds'    => 300,
			'max_known'      => false,
			// fal also has 2K, which only costs more.
			'sizes'          => array(
				'1080p' => array(
					'label'          => '1080p',
					'usd_per_minute' => 3.0,
				),
			),
		),
		self::KLING  => array(
			'label'          => 'Kling AI Avatar v2 Standard',
			'usd_per_minute' => 3.372,
			'max_seconds'    => 100,
			'max_known'      => false,
		),
		self::H3     => array(
			'label'          => 'MiniMax H3 Max',
			'usd_per_minute' => 4.8,
			'max_seconds'    => 15,
			'max_known'      => true,
			// Reference pictures, the start picture included; see class Figure.
			'references'     => 9,
			'sizes'          => array(
				'768P'  => array(
					'label'          => '768P',
					'usd_per_minute' => 4.8,
				),
				'480P'  => array(
					'label'          => '480P',
					'usd_per_minute' => 3.0,
				),
				'1080P' => array(
					'label'          => '1080P',
					'usd_per_minute' => 9.6,
				),
			),
		),
		self::LTX    => array(
			'label'          => 'LTX-2.3 22B Distilled',
			'usd_per_minute' => 0.72,
			'max_seconds'    => 20,
			'max_known'      => true,
			// Never ordered with this plugin; shown as untested.
			'untested'       => true,
			'sizes'          => array(
				'480p' => array(
					'label'          => '480p (864 × 480)',
					'usd_per_minute' => 0.72,
					'width'          => 864,
					'height'         => 480,
				),
				'720p' => array(
					'label'          => '720p (1280 × 720)',
					'usd_per_minute' => 1.6,
					'width'          => 1280,
					'height'         => 720,
				),
			),
		),
	);

	/**
	 * Voices fal names for the speech model; all of them speak every language.
	 */
	private const VOICES = array( 'Wise_Woman', 'Friendly_Person', 'Inspirational_girl', 'Deep_Voice_Man', 'Calm_Woman', 'Casual_Guy', 'Lively_Girl', 'Patient_Man', 'Young_Knight', 'Determined_Man', 'Lovely_Girl', 'Decent_Boy', 'Imposing_Manner', 'Elegant_Man', 'Abbess', 'Sweet_Girl_2', 'Exuberant_Girl' );

	/**
	 * Preset voices of ElevenLabs as fal names them for Eleven v4, read on 2026-12-31. It takes
	 * neither speed nor pitch nor mood; its list price is 0.08 US dollars per 1000 characters,
	 * below the one of MiniMax.
	 */
	private const ELEVEN_VOICES = array( 'Aria', 'Roger', 'Sarah', 'Laura', 'Charlie', 'George', 'Callum', 'River', 'Liam', 'Charlotte', 'Alice', 'Matilda', 'Will', 'Jessica', 'Eric', 'Chris', 'Brian', 'Daniel', 'Lily', 'Rachel', 'Bill', 'Adam' );

	/**
	 * What the speech model takes, read at fal on 2026-12-30.
	 */
	private const VOICE_LIMITS = array(
		'speed'    => array( 0.5, 2.0 ),
		'pitch'    => array( -12, 12 ),
		'emotions' => array( 'neutral', 'happy', 'sad', 'angry', 'fearful', 'disgusted', 'surprised' ),
	);

	private const LTX_FPS = 24;

	/**
	 * The model's own list rules out "news broadcast", which is what is made here.
	 */
	private const LTX_AVOID = '3d animation, computer graphics, video game, cartoon, childish, watermark, logo, text, on screen text, subtitles, titles, signature, slowmo, camera movement, zoom';

	private const STORAGE       = 'https://rest.fal.ai/storage/upload/initiate?storage_type=fal-cdn-v3';
	private const KEEP          = DAY_IN_SECONDS;
	private const MAX_PROMPT    = 1200; // HeyGen; enough for the others.
	private const MAX_REDIRECTS = 3;

	/**
	 * Orders that fal reported as free, by their request number.
	 *
	 * @var array<string,true>
	 */
	private array $free = array();

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return 'fal.ai';
	}

	public function privacy_url(): string {
		return 'https://fal.ai/privacy';
	}

	public function models(): array {
		return self::MODELS;
	}

	public function speech(): array {
		$names  = array_map( static fn( string $voice ): string => trim( (string) preg_replace( '/[_\d]+/', ' ', $voice ) ), self::VOICES );
		$voices = array_combine( self::VOICES, $names );
		foreach ( self::ELEVEN_VOICES as $voice ) {
			$voices[ self::ELEVEN_PREFIX . $voice ] = $voice . ' (ElevenLabs)';
		}
		return array(
			'voices'       => $voices,
			'usd_per_1000' => 0.1,
		);
	}

	public function prices_from(): string {
		return self::PRICES_FROM;
	}

	public function voice_limits(): array {
		return self::VOICE_LIMITS;
	}

	public function speak( string $text, string $language, string $voice, string $key ): string {
		return $this->speak_as( $text, $language, $voice, array(), $key );
	}

	public function speak_as( string $text, string $language, string $voice, array $settings, string $key ): string {
		if ( str_starts_with( $voice, self::ELEVEN_PREFIX ) ) {
			return $this->order(
				self::ELEVEN,
				array(
					'text'          => $text,
					'voice'         => substr( $voice, strlen( self::ELEVEN_PREFIX ) ),
					'language_code' => $language,
					'output_format' => 'pcm_' . self::RATE,
				),
				$key,
				mb_strlen( $text ) * 0.08 / 1000
			);
		}
		return $this->order(
			self::SPEECH,
			array(
				'prompt'         => $text,
				'language_boost' => Motion::LANGUAGES[ $language ] ?? 'auto',
				'voice_setting'  => array(
					'voice_id' => $voice,
					'speed'    => $settings['speed'] ?? 1,
					'emotion'  => $settings['emotion'] ?? 'neutral',
				) + array_intersect_key( $settings, array( 'pitch' => 0 ) ),
				'audio_setting'  => array(
					'format'      => 'pcm',
					'sample_rate' => self::RATE,
					'channel'     => 1,
				),
				'output_format'  => 'url',
			),
			$key,
			mb_strlen( $text ) * $this->speech()['usd_per_1000'] / 1000
		);
	}

	/**
	 * Reads the price of the model, which needs a valid key and is free.
	 *
	 * @param string $key   Key.
	 * @param string $model Model.
	 */
	public function check( string $key, string $model ): ConnectionStatus {
		$start = microtime( true );
		$name  = self::MODELS[ $model ]['label'] ?? $model;
		try {
			$answer = Http::json( 'GET', Fal::API . 'models/pricing?endpoint_id=' . rawurlencode( $model ), $key, array(), 8, 'Key' );
		} catch ( \RuntimeException $error ) {
			$message = $error->getMessage();
			$refused = 1 === preg_match( '/^HTTP 40[13]\b/', $message );
			$code    = 1 === preg_match( '/^HTTP \d{3}\b/', $message );
			$text    = 1 === preg_match( '/^HTTP 404\b/', $message ) ? self::unknown( $name ) : 'fal.ai: ' . Base::friendly( $message );
			return self::failed( Secrets::mask( $text, self::account( $key ) ), $code, $refused ? false : null );
		}
		foreach ( is_array( $answer['prices'] ?? null ) ? $answer['prices'] : array() as $row ) {
			if ( is_array( $row ) && ( $row['endpoint_id'] ?? '' ) === $model && is_numeric( $row['unit_price'] ?? null ) ) {
				return new ConnectionStatus(
					ConnectionStatus::OK,
					true,
					true,
					/* translators: %s: name of the model */
					sprintf( __( '%s: key valid, model known. Not checked: credit and the right to start models.', 'autonewshost' ), $name ),
					latency_ms: (int) round( ( microtime( true ) - $start ) * 1000 ),
					checked_at: time()
				);
			}
		}
		return self::failed( self::unknown( $name ), true, true );
	}

	/**
	 * Result of a check that failed.
	 *
	 * @param string    $text      Reason, without the key.
	 * @param bool      $reachable Whether fal answered.
	 * @param bool|null $valid     Whether the key was accepted, null if nobody knows.
	 */
	private static function failed( string $text, bool $reachable, ?bool $valid ): ConnectionStatus {
		return new ConnectionStatus( ConnectionStatus::ERROR, $reachable, $valid, error: $text, error_at: time(), checked_at: time() );
	}

	/**
	 * Reason: fal does not know the model.
	 *
	 * @param string $name Name of the model.
	 */
	private static function unknown( string $name ): string {
		/* translators: %s: name of the model */
		return sprintf( __( 'fal.ai does not know the model %s or names no price for it.', 'autonewshost' ), $name );
	}

	public function submit( Request $request, string $key ): string {
		if ( ! isset( self::MODELS[ $request->model ] ) ) {
			throw new Rejected( 'This model is not known.' );
		}
		try {
			$picture = self::picture( $request, $key );
			$sound   = self::store( (string) file_get_contents( $request->sound ), 'audio/wav', 'speech.wav', $key );
		} catch ( \Throwable $error ) {
			throw new Rejected( $error->getMessage() ); // Nothing is ordered yet.
		}
		// A further picture of the figure that cannot be sent does not stop the video.
		$references = array();
		$left_out   = 0;
		$room       = Figure::capacity( self::MODELS[ $request->model ] ) - 1;
		foreach ( array_slice( $request->references, 0, $room, true ) as $role => $file ) {
			try {
				list( $bytes, $type ) = Fitting::content( $file );
				$references[ $role ]  = self::store( $bytes, $type, 'image/png' === $type ? 'figure.png' : 'figure.jpg', $key );
			} catch ( \Throwable $error ) {
				++$left_out;
			}
		}
		// fal cannot estimate LTX, and an order with a highest price it cannot check is refused.
		$usd   = self::LTX === $request->model ? 0.0 : $request->seconds / 60 * self::size_of( $request )['usd_per_minute'] + $request->extra_micro / 1000000;
		$order = $this->order( $request->model, self::body( $request, $picture, $sound, $references ), $key, $usd );
		return $left_out ? (string) wp_json_encode( (array) json_decode( $order, true ) + array( 'left_out' => $left_out ) ) : $order;
	}

	/**
	 * The request in the words of the model.
	 *
	 * @param Request              $request    Request.
	 * @param string               $picture    Address of the picture.
	 * @param string               $sound      Address of the sound.
	 * @param array<string,string> $references Role => address of further pictures of the person.
	 * @return array<string,mixed>
	 */
	private static function body( Request $request, string $picture, string $sound, array $references ): array {
		$prompt = mb_substr( $request->motion, 0, self::MAX_PROMPT );
		if ( self::H3 === $request->model ) {
			// It wants whole seconds, knows the picture as "Image 1" and lip-syncs better with the words.
			return array(
				'prompt'                => str_replace( array( Motion::PERSON, 'as in the picture' ), array( Motion::PERSON . ' from Image 1', 'as in Image 1' ), $prompt )
					. Figure::words( array_keys( $references ), $request->appearance ) . ' Exact words: "' . str_replace( '"', '', $request->text ) . '"',
				'image_url'             => $picture,
				'reference_image_urls'  => array_merge( array( $picture ), array_values( $references ) ),
				'target_audio_url'      => $sound,
				'duration'              => (int) ceil( $request->seconds ),
				'resolution'            => self::size_of( $request )['id'],
				'aspect_ratio'          => 'adaptive',
				'prompt_expansion_mode' => 'disabled',
			);
		}
		$body = array(
			'image_url' => $picture,
			'audio_url' => $sound,
		);
		if ( self::LTX === $request->model ) {
			return $body + array(
				'prompt'                  => $prompt . ' The lips follow the speech. Exact words: "' . str_replace( '"', '', $request->text ) . '"',
				'negative_prompt'         => self::LTX_AVOID,
				'enable_prompt_expansion' => false,
				'match_audio_length'      => true,
				'fps'                     => self::LTX_FPS,
				'video_size'              => self::canvas( self::size_of( $request ), $request->start_picture ),
				'camera_lora'             => 'static',
			);
		}
		return self::HEYGEN === $request->model
			? $body + array(
				'motion_prompt' => $prompt,
				'resolution'    => self::size_of( $request )['id'],
			)
			: $body + array( 'prompt' => $prompt );
	}

	/**
	 * The size a request is for: its own, else the first one of the model.
	 *
	 * @param Request $request Request.
	 * @return array<string,mixed> Entry of `sizes` with its `id`, else the model with an empty id.
	 */
	private static function size_of( Request $request ): array {
		$model = self::MODELS[ $request->model ];
		$sizes = $model['sizes'] ?? array();
		if ( ! $sizes ) {
			return array( 'id' => '' ) + $model;
		}
		$id = isset( $sizes[ $request->size ] ) ? $request->size : (string) array_key_first( $sizes );
		return array( 'id' => $id ) + $sizes[ $id ];
	}

	/**
	 * Width and height in the shape of the start picture, never more pixels than the size is
	 * priced for.
	 *
	 * @param array<string,mixed> $size    Result of size_of().
	 * @param string              $picture Start picture.
	 * @return array{width:int,height:int}
	 */
	private static function canvas( array $size, string $picture ): array {
		$found = is_file( $picture ) ? getimagesize( $picture ) : false;
		$shape = $found && $found[1] > 0 ? $found[0] / $found[1] : 16 / 9;
		$area  = $size['width'] * $size['height'];
		$width = 16 * (int) round( sqrt( $area * $shape ) / 16 );
		$high  = 16 * (int) round( sqrt( $area / $shape ) / 16 );
		while ( $width * $high > $area ) {
			if ( $width / $high > $shape ) {
				$width -= 16;
			} else {
				$high -= 16;
			}
		}
		return array(
			'width'  => max( 16, $width ),
			'height' => max( 16, $high ),
		);
	}

	/**
	 * Sends a paid request.
	 *
	 * @param string              $endpoint Endpoint.
	 * @param array<string,mixed> $body     Input.
	 * @param string              $key      Key.
	 * @param float               $usd      List price.
	 * @return string Addresses of the order.
	 * @throws Rejected|RenderException If it is refused, or if nobody knows.
	 */
	private function order( string $endpoint, array $body, string $key, float $usd ): string {
		$mcp = McpJobs::with_key( $key );
		if ( $mcp->ready() ) {
			try {
				return (string) wp_json_encode( $mcp->submit( $endpoint, $body, wp_generate_uuid4(), $usd ) + array( 'via' => 'mcp' ) );
			} catch ( RelayError $error ) {
				// fal may have it: never a second order. Else the queue may take it.
				if ( $error->unclear ) {
					throw new RenderException( 'fal.ai: ' . $error->getMessage() );
				}
			}
		}
		try {
			$answer = Fal::call( 'POST', Fal::QUEUE . $endpoint, self::account( $key ), $body );
		} catch ( Flagged $flagged ) {
			// Refused before it was taken: nothing is paid.
			$refused = Refused::from( $flagged, self::name( $endpoint ) );
			throw new Rejected( $refused->getMessage(), 0, $refused );
		} catch ( \RuntimeException $error ) {
			// A refused request costs nothing. After any other error fal may have taken it.
			if ( preg_match( '/^HTTP 4(?!08)\d\d\b/', $error->getMessage() ) ) {
				throw new Rejected( 'fal.ai: ' . $error->getMessage() );
			}
			throw new RenderException( 'fal.ai: ' . $error->getMessage() );
		}
		$order = array(
			'via'         => 'queue',
			'endpoint_id' => $endpoint,
		);
		foreach ( array( 'status_url', 'response_url', 'cancel_url' ) as $name ) {
			$url            = (string) ( $answer[ $name ] ?? '' );
			$order[ $name ] = 'cancel_url' === $name && '' === $url ? '' : Fal::own_url( $url );
		}
		return (string) wp_json_encode( $order );
	}

	public function poll( string $remote, string $key ): Status {
		$read = McpJobs::with_key( $key )->read( (array) json_decode( $remote, true ) );
		if ( $read ) {
			return null === $read['result'] ? new Status( Status::RUNNING, 50, 'fal.ai' ) : new Status( Status::DONE, 100 );
		}
		$answer = Fal::call( 'GET', self::address( $remote, 'status_url' ), self::account( $key ) );
		$state  = (string) ( $answer['status'] ?? '' );
		if ( 'COMPLETED' !== $state ) {
			return new Status( Status::RUNNING, 'IN_PROGRESS' === $state ? 50 : 10, 'fal.ai' );
		}
		// A failed order is completed as well.
		$error = $answer['error'] ?? '';
		// download() says why if a content check has refused the order.
		if ( empty( $error ) || $this->flagged( $remote, $key ) ) {
			return new Status( Status::DONE, 100 );
		}
		return new Status( Status::FAILED, 0, 'fal.ai: ' . ( is_string( $error ) ? $error : (string) wp_json_encode( $error ) ) );
	}

	/**
	 * Whether the result of a failed order says that a content check has refused it. Free.
	 *
	 * @param string $remote Result of order().
	 * @param string $key    Key.
	 */
	private function flagged( string $remote, string $key ): bool {
		try {
			Fal::call( 'GET', self::address( $remote, 'response_url' ), self::account( $key ) );
		} catch ( Flagged $flagged ) {
			return true;
		} catch ( \RuntimeException $error ) {
			return false;
		}
		return false;
	}

	public function was_free( string $remote ): bool {
		return isset( $this->free[ self::address( $remote, 'request_id' ) ] );
	}

	public function download( string $remote, string $key, string $path ): void {
		$read = McpJobs::with_key( $key )->read( (array) json_decode( $remote, true ) );
		if ( ! empty( $read['free'] ) ) {
			$this->free[ self::address( $remote, 'request_id' ) ] = true;
		}
		try {
			$result = $read['result'] ?? Fal::call( 'GET', self::address( $remote, 'response_url' ), self::account( $key ) );
		} catch ( Flagged $flagged ) {
			$number = preg_match( '~/requests/([A-Za-z0-9_-]+)~', self::address( $remote, 'response_url' ), $found ) ? $found[1] : '';
			throw Refused::from( $flagged, self::name( self::address( $remote, 'endpoint_id' ) ), $number );
		}
		$url = (string) ( $result['video']['url'] ?? $result['audio']['url'] ?? '' );
		// Redirects are followed by hand, so that each address is checked.
		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			if ( ! Importer::allowed( $url ) ) {
				throw new RenderException( 'fal.ai: the result is not on fal.media.' );
			}
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 300,
					'redirection'         => 0,
					'stream'              => true,
					'filename'            => $path,
					'limit_response_size' => Media::max_bytes() + 1,
				)
			);
			if ( is_wp_error( $response ) ) {
				throw new RenderException( 'fal.ai: ' . $response->get_error_message() );
			}
			$code     = (int) wp_remote_retrieve_response_code( $response );
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( $code >= 300 && $code < 400 && is_string( $location ) && '' !== $location ) {
				$url = \WP_Http::make_absolute_url( $location, $url );
				continue;
			}
			if ( 200 !== $code ) {
				throw new RenderException( 'fal.ai: HTTP ' . $code . ' for the result.' );
			}
			return;
		}
		throw new RenderException( 'fal.ai: too many redirects.' );
	}

	public function cancel( string $remote, string $key ): void {
		if ( McpJobs::with_key( $key )->cancel( (array) json_decode( $remote, true ) ) ) {
			return;
		}
		$url = self::address( $remote, 'cancel_url' );
		if ( '' !== $url ) {
			wp_safe_remote_request(
				$url,
				array(
					'method'  => 'PUT',
					'timeout' => 15,
					'headers' => array( 'Authorization' => 'Key ' . $key ),
				)
			);
		}
	}

	/**
	 * Name of a model for people.
	 *
	 * @param string $endpoint Endpoint.
	 */
	private static function name( string $endpoint ): string {
		return self::MODELS[ $endpoint ]['label'] ?? $endpoint;
	}

	/**
	 * Address of the start picture: that of the library, else a new upload that expires.
	 *
	 * @param Request $request Request.
	 * @param string  $key     Key.
	 * @throws RenderException|RelayError If it cannot be read or uploaded.
	 */
	private static function picture( Request $request, string $key ): string {
		$kept = Shows::for_video( $request->attachment, $request->person, $request->start_picture, $key );
		if ( '' !== $kept ) {
			return $kept;
		}
		list( $bytes, $type ) = Fitting::content( $request->start_picture );
		return self::store( $bytes, $type, 'image/png' === $type ? 'picture.png' : 'picture.jpg', $key );
	}

	/**
	 * Puts a file into the storage of fal. Free. The key is not sent to the upload address.
	 *
	 * @param string   $bytes Content.
	 * @param string   $type  MIME type.
	 * @param string   $name  Name there.
	 * @param string   $key   Key.
	 * @param int|null $keep  Seconds until it expires, null for never.
	 * @return string Address of the file.
	 * @throws RenderException If it fails.
	 */
	public static function store( string $bytes, string $type, string $name, string $key, ?int $keep = self::KEEP ): string {
		$response = wp_safe_remote_post(
			self::STORAGE,
			array(
				'timeout'     => 25,
				'redirection' => 0,
				'headers'     => array(
					'Authorization'                     => 'Key ' . $key,
					'Content-Type'                      => 'application/json',
					'X-Fal-Object-Lifecycle-Preference' => (string) wp_json_encode( array( 'expiration_duration_seconds' => $keep ) ),
				),
				'body'        => (string) wp_json_encode(
					array(
						'file_name'    => $name,
						'content_type' => $type,
					)
				),
			)
		);
		$answer   = json_decode( self::body_of( $response ), true );
		$target   = (string) ( $answer['upload_url'] ?? '' );
		$file     = (string) ( $answer['file_url'] ?? '' );
		if ( '' === $bytes || ! Importer::allowed( $target ) || ! Importer::allowed( $file ) ) {
			throw new RenderException( 'fal.ai: unexpected answer to the upload.' );
		}
		self::body_of(
			wp_safe_remote_request(
				$target,
				array(
					'method'      => 'PUT',
					'timeout'     => 120,
					'redirection' => 0,
					'headers'     => array( 'Content-Type' => $type ),
					'body'        => $bytes,
				)
			)
		);
		return $file;
	}

	/**
	 * Body of a successful answer.
	 *
	 * @param array<string,mixed>|\WP_Error $response Answer.
	 * @throws RenderException If it is none.
	 */
	private static function body_of( $response ): string {
		if ( is_wp_error( $response ) ) {
			throw new RenderException( 'fal.ai: ' . $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code > 299 ) {
			throw new RenderException( 'fal.ai: HTTP ' . $code . ' for the upload.' );
		}
		return wp_remote_retrieve_body( $response );
	}

	/**
	 * One address of an order.
	 *
	 * @param string $remote Result of order().
	 * @param string $name   Name.
	 */
	private static function address( string $remote, string $name ): string {
		$order = json_decode( $remote, true );
		return is_array( $order ) ? (string) ( $order[ $name ] ?? '' ) : '';
	}

	/**
	 * The key in the form Fal::call() takes.
	 *
	 * @param string $key Key.
	 */
	private static function account( string $key ): Connection {
		return new Connection( '', self::ID, 'fal.ai', true, array(), array( 'key' => $key ) );
	}
}
