<?php
/**
 * One piece of speech and the video made from it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\PiperSpeech;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\Local\Speech;
use Autonewshost\Render\Local\Wav;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- local temporary files.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; AvatarRenderer masks and stores the text.

/**
 * Sound first, then the price of the video from its length, then the video. Nothing here knows
 * about episodes; class Production makes one out of several pieces.
 *
 * A piece is an array that the caller stores whenever $save is called. Its step is set to
 * "sending" before a paid request leaves. A piece found in such a step was interrupted: nobody
 * knows whether the service took the order, so it counts as paid and is never sent again.
 * Everything else can be repeated for free.
 */
final class Clip {

	public const NEW      = 'new';
	public const ASKING   = 'asking';   // The paid order of the sound is on its way.
	public const SPEAKING = 'speaking'; // The service makes the sound.
	public const SPOKEN   = 'spoken';   // The sound is here and its length known.
	public const SENDING  = 'sending';  // The paid order of the video is on its way.
	public const FILMING  = 'filming';  // The service makes the video.

	public const SOUND = 'speech';
	public const VIDEO = 'episode';

	/**
	 * Shortest sound all models take, in seconds.
	 */
	public const MIN_SECONDS = 2.0;

	/**
	 * Nobody speaks faster, in characters per minute: a longer text is refused before the
	 * sound is paid.
	 */
	public const FASTEST = 1500;

	/**
	 * Unanswered questions in a row until the service counts as gone.
	 */
	private const MISSES = 10;

	private const FILES = 'anh-avatar-sound-';

	/**
	 * Constructor.
	 *
	 * @param SoundDriver                 $driver  Service.
	 * @param string                      $key     Key of the account.
	 * @param array<string,mixed>         $prices  usd_per_minute and usd_per_1000.
	 * @param \Closure(int):void          $check   Gets a price in millionths of a US dollar; throws if it does not fit.
	 * @param \Closure(string,int):void   $count   Records a cost: SOUND or VIDEO, millionths of a US dollar.
	 * @param \Closure(array):void        $save    Stores the piece.
	 * @param Host                        $host    Programs.
	 * @param Process                     $process Starts programs.
	 */
	public function __construct(
		private readonly SoundDriver $driver,
		private readonly string $key,
		private readonly array $prices,
		private readonly \Closure $check,
		private readonly \Closure $count,
		private readonly \Closure $save,
		private readonly Host $host,
		private readonly Process $process
	) {}

	/**
	 * A new piece.
	 *
	 * @param array<string,mixed> $order sentences: spoken text; language: code; model: one of the
	 *                                   service; size: of the picture, only if it is not the usual
	 *                                   one of the model; picture: file the video starts with; presenter:
	 *                                   name; voice: voice on this server, may be empty;
	 *                                   paid_voice: voice of the service, may be empty; title: of
	 *                                   the show; overlay: disclosure; motion: directions for
	 *                                   Motion::prompt(), optional; local: false if this server
	 *                                   must not speak it, optional; stand_in: false if it must
	 *                                   not speak it either when the service gives no sound,
	 *                                   optional; voice_settings: speed, pitch and emotion of the paid voice, only if there are some
	 *                                   (PersonVoice::for_order()); server: true if the newsroom lets Piper
	 *                                   speak, so that the service is never asked, optional; attachment and
	 *                                   person: where the picture comes from and who is in it, optional;
	 *                                   figure, appearance and extra_micro: see Figure::for_clip(), optional.
	 * @return array<string,mixed>
	 */
	public static function create( array $order ): array {
		return $order + array(
			'step'    => self::NEW,
			'order'   => '',
			'file'    => '',
			'seconds' => 0.0,
			'times'   => array(),
			'misses'  => 0,
		);
	}

	/**
	 * Takes a piece as far as it gets now.
	 *
	 * @param array<string,mixed> $clip Piece.
	 * @return array<string,mixed> Changed piece.
	 * @throws RenderLimit     If it has to wait; calling again goes on.
	 * @throws RenderException If this service cannot make it; it must not be called again.
	 */
	public function advance( array $clip ): array {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 900 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions
		}
		if ( self::SENDING === $clip['step'] ) {
			// Of a split clip only the order on its way is not counted yet.
			$this->interrupted( self::VIDEO, intdiv( $this->video_price( $clip, $clip['seconds'] ), empty( $clip['split'] ) ? 1 : 2 ) );
		}
		$clip = $this->sound( $clip );
		if ( self::SPOKEN === $clip['step'] ) {
			$clip = $this->film( $clip );
		}
		return $clip;
	}

	/**
	 * Takes the sound of a piece as far as it gets now, and stops before the video.
	 *
	 * @param array<string,mixed> $clip Piece.
	 * @return array<string,mixed> Changed piece; the sound is there if its step is SPOKEN.
	 * @throws RenderLimit|RenderException As advance().
	 */
	public function sound( array $clip ): array {
		if ( ! empty( $clip['turns'] ) ) {
			return $this->turns( $clip );
		}
		try {
			if ( self::ASKING === $clip['step'] ) {
				$this->interrupted( self::SOUND, $this->sound_price( $clip ) );
			}
			if ( self::NEW === $clip['step'] ) {
				$clip = $this->speak( $clip );
			}
			if ( self::SPEAKING === $clip['step'] ) {
				$clip = $this->listen( $clip );
			}
		} catch ( RenderException | RenderLimit $error ) {
			return $this->stand_in( $clip, $error );
		}
		return $clip;
	}

	/**
	 * The sound of a clip with two presenters: one turn after the other, then all in one file.
	 * Each turn is a clip of its own up to its sound, so it is ordered once and stays.
	 *
	 * @param array<string,mixed> $clip Piece with turns.
	 * @return array<string,mixed>
	 * @throws RenderException|RenderLimit As advance().
	 */
	private function turns( array $clip ): array {
		if ( self::SPOKEN === $clip['step'] && is_file( $clip['file'] ) ) {
			return $clip;
		}
		if ( ! in_array( $clip['step'], array( self::NEW, self::ASKING, self::SPEAKING, self::SPOKEN ), true ) ) {
			return $clip;
		}
		foreach ( $clip['turns'] as $i => $turn ) {
			if ( self::SPOKEN === $turn['step'] && is_file( $turn['file'] ) ) {
				continue;
			}
			if ( self::SPOKEN === $turn['step'] ) {
				$turn['step'] = self::NEW;
			}
			$whole = $clip;
			$save  = function ( array $turn ) use ( &$whole, $i ): void {
				$whole['turns'][ $i ] = $turn;
				$whole['step']        = in_array( $turn['step'], array( self::ASKING, self::SPEAKING ), true ) ? $turn['step'] : self::NEW;
				if ( ! empty( $turn['piper'] ) ) {
					$whole['piper'] = $turn['piper'];
				}
				( $this->save )( $whole );
			};
			$part  = new self( $this->driver, $this->key, $this->prices, $this->check, $this->count, $save, $this->host, $this->process );
			$turn  = $part->sound( $turn );
			$save( $turn );
			$clip = $whole;
			if ( self::SPOKEN !== $turn['step'] ) {
				return $clip;
			}
		}
		$file            = self::file();
		$joined          = Pair::join( $clip, $file, $this->host, $this->process );
		$clip['times']   = $joined['times'];
		$clip['spans']   = $joined['spans'];
		$clip['file']    = $file;
		$clip['seconds'] = $joined['seconds'];
		$clip['step']    = self::SPOKEN;
		$clip['misses']  = 0;
		return $this->keep( $clip );
	}

	/**
	 * This server speaks a piece the service gave no sound for. The order is not repeated.
	 *
	 * @param array<string,mixed> $clip  Piece that was for the service (`local` is false).
	 * @param \Throwable          $error Why there is no sound.
	 * @return array<string,mixed>
	 * @throws RenderException|RenderLimit The error again if this server cannot, or must not, speak it.
	 */
	private function stand_in( array $clip, \Throwable $error ): array {
		$local = self::local_speech( $this->host, $this->process );
		if ( false !== ( $clip['local'] ?? true ) || false === ( $clip['stand_in'] ?? true ) || '' !== $local->unavailable_reason() ) {
			throw $error;
		}
		// A limit the video does not fit into either stays a reason to wait.
		if ( $error instanceof RenderLimit ) {
			( $this->check )( $this->video_price( $clip, mb_strlen( implode( ' ', $clip['sentences'] ) ) * 60 / self::FASTEST ) );
		}
		$clip['piper'] = mb_substr( html_entity_decode( $error->getMessage(), ENT_QUOTES ), 0, 300 );
		try {
			return $this->keep( $this->speak_here( $clip, $local ) );
		} catch ( RenderException $failed ) {
			throw $error;
		}
	}

	/**
	 * What a piece costs, in millionths of a US dollar. Nothing is ordered or checked.
	 *
	 * @param array<string,mixed> $clip    Piece.
	 * @param float               $seconds Length of the sound.
	 * @return array{sound:int,video:int} The price of the sound is that of the service.
	 */
	public function price( array $clip, float $seconds ): array {
		$sound = 0;
		foreach ( $clip['turns'] ?? array() as $turn ) {
			$sound += false === $turn['local'] ? $this->sound_price( $turn ) : 0;
		}
		return array(
			'sound' => empty( $clip['turns'] ) ? $this->sound_price( $clip ) : $sound,
			'video' => $this->video_price( $clip, $seconds ),
		);
	}

	/**
	 * Takes a fetched order out of the limits if the service says that it was free. The count
	 * callback gets its price as a negative number.
	 *
	 * @param string $order Order.
	 * @param string $kind  SOUND or VIDEO.
	 * @param int    $cost  Price that was counted.
	 */
	public function settle( string $order, string $kind, int $cost ): void {
		if ( $this->driver instanceof Gratis && $this->driver->was_free( $order ) ) {
			( $this->count )( $kind, -$cost );
		}
	}

	/**
	 * Counts an order nobody knows the end of.
	 *
	 * @param string $kind SOUND or VIDEO.
	 * @param int    $cost Price.
	 * @throws RenderException Always.
	 */
	private function interrupted( string $kind, int $cost ): never {
		( $this->count )( $kind, $cost );
		throw new RenderException( 'The order was interrupted. It counts as paid and is not repeated.' );
	}

	/**
	 * State of a piece at the service. Calls advance() first.
	 *
	 * @param array<string,mixed> $clip Piece; changed.
	 * @throws RenderLimit|RenderException As advance().
	 */
	public function poll( array &$clip ): Status {
		$clip = $this->advance( $clip );
		if ( self::FILMING !== $clip['step'] ) {
			return new Status( Status::RUNNING, 5, 'speaking' );
		}
		$status = $this->ask( $clip );
		return $status ?? new Status( Status::RUNNING, 10, 'The service does not answer at the moment.' );
	}

	/**
	 * Writes the finished video of a piece into a file and takes free orders out of the limits.
	 *
	 * @param array<string,mixed> $clip Piece.
	 * @param string              $path MP4 to write.
	 * @throws \Throwable If it cannot be fetched.
	 */
	public function fetch( array $clip, string $path ): void {
		if ( empty( $clip['split'] ) ) {
			$this->driver->download( $clip['order'], $this->key, $path );
			$this->settle( $clip['order'], self::VIDEO, $this->video_price( $clip, $clip['seconds'] ) );
			return;
		}
		$videos = array( $path . '.left.mp4', $path . '.right.mp4' );
		try {
			foreach ( $clip['orders'] as $side => $order ) {
				$this->driver->download( $order, $this->key, $videos[ $side ] );
			}
			Pair::side_by_side( $clip, $videos, $path, $this->host, $this->process );
		} finally {
			array_map( 'wp_delete_file', array_filter( $videos, 'is_file' ) );
		}
		foreach ( $clip['orders'] as $order ) {
			$this->settle( $order, self::VIDEO, intdiv( $this->video_price( $clip, $clip['seconds'] ), 2 ) );
		}
	}

	/**
	 * Stops what the service is working on, and removes the sound.
	 *
	 * @param array<string,mixed> $clip Piece.
	 */
	public function cancel( array $clip ): void {
		self::clean( $clip );
		if ( in_array( $clip['step'], array( self::SENDING, self::FILMING ), true ) && ! empty( $clip['split'] ) ) {
			foreach ( $clip['orders'] ?? array() as $order ) {
				$this->driver->cancel( $order, $this->key );
			}
		} elseif ( self::SPEAKING === $clip['step'] && ! empty( $clip['turns'] ) ) {
			foreach ( $clip['turns'] as $turn ) {
				if ( self::SPEAKING === $turn['step'] ) {
					$this->driver->cancel( $turn['order'], $this->key );
				}
			}
		} elseif ( in_array( $clip['step'], array( self::SPEAKING, self::FILMING ), true ) ) {
			$this->driver->cancel( $clip['order'], $this->key );
		}
	}

	/**
	 * Removes the sound file of a piece.
	 *
	 * @param array<string,mixed> $clip Piece.
	 */
	public static function clean( array $clip ): void {
		array_map( array( self::class, 'clean' ), $clip['turns'] ?? array() );
		$file = (string) ( $clip['file'] ?? '' );
		if ( str_starts_with( basename( $file ), self::FILES ) && is_file( $file ) ) {
			wp_delete_file( $file );
		}
	}

	/**
	 * Makes or orders the sound.
	 *
	 * @param array<string,mixed> $clip Piece.
	 * @return array<string,mixed>
	 * @throws RenderException|RenderLimit As advance().
	 */
	private function speak( array $clip ): array {
		$text  = implode( ' ', $clip['sentences'] );
		$rough = mb_strlen( $text ) * 60 / self::FASTEST;
		$local = self::local_speech( $this->host, $this->process );
		// A newsroom that lets Piper speak never orders speech, not even after an error (issue #563, part B).
		if ( ! empty( $clip['server'] ) ) {
			if ( '' !== $local->unavailable_reason() ) {
				throw new RenderException( 'The newsroom lets Piper speak, and this server cannot: ' . $local->unavailable_reason() );
			}
			$this->fits( $clip, $rough );
			return $this->keep( $this->speak_here( $clip, $local ) );
		}
		if ( false !== ( $clip['local'] ?? true ) && '' === $local->unavailable_reason() ) {
			$this->fits( $clip, $rough );
			try {
				return $this->keep( $this->speak_here( $clip, $local ) );
			} catch ( RenderLimit $limit ) {
				throw $limit;
			} catch ( RenderException $error ) {
				if ( '' === $clip['paid_voice'] ) {
					throw $error;
				}
			}
		}
		$settings = $clip['voice_settings'] ?? array();
		$rough   /= $settings['speed'] ?? 1;
		$this->fits( $clip, $rough );
		if ( ! isset( $this->driver->speech()['voices'][ $clip['paid_voice'] ] ) ) {
			throw new RenderException( 'No voice of the avatar service is chosen for ' . $clip['presenter'] . '.' );
		}
		if ( (float) $this->prices['usd_per_1000'] <= 0 ) {
			throw new RenderException( 'The price of the speech is missing.' );
		}
		$cost = $this->sound_price( $clip );
		// The sound is worth nothing if the video does not fit any more.
		( $this->check )( $cost + $this->video_price( $clip, $rough ) );
		if ( $this->driver instanceof PcmSpeech ) {
			$clip['pcm'] = true;
		}
		return $this->pay(
			$clip,
			self::ASKING,
			self::SPEAKING,
			self::SOUND,
			$cost,
			fn(): string => $settings && $this->driver instanceof Expressive
				? $this->driver->speak_as( $text, $clip['language'], $clip['paid_voice'], $settings, $this->key )
				: $this->driver->speak( $text, $clip['language'], $clip['paid_voice'], $this->key )
		);
	}

	/**
	 * Speaks on this server.
	 *
	 * @param array<string,mixed> $clip   Piece.
	 * @param Speech              $speech Speech.
	 * @return array<string,mixed>
	 */
	private function speak_here( array $clip, Speech $speech ): array {
		$parts = array();
		$file  = self::file();
		$done  = false;
		try {
			foreach ( $clip['sentences'] as $sentence ) {
				$part    = self::file();
				$parts[] = $part;
				$speech->synthesize( $sentence, $clip['language'], $clip['voice'], $part, 120 );
			}
			$clip['times'] = Wav::join( $parts, $file );
			$done          = true;
		} finally {
			array_map( 'wp_delete_file', array_filter( $done ? $parts : array( ...$parts, $file ), 'is_file' ) );
		}
		return self::heard( $clip, $file );
	}

	/**
	 * Fetches the sound the service has made.
	 *
	 * @param array<string,mixed> $clip Piece.
	 * @return array<string,mixed>
	 * @throws RenderException If the service could not make it.
	 */
	private function listen( array $clip ): array {
		$status = $this->ask( $clip );
		if ( ! $status || Status::RUNNING === $status->state || Status::WAITING === $status->state ) {
			return $clip;
		}
		if ( Status::DONE !== $status->state ) {
			throw new RenderException( 'The speech has failed. ' . $status->message );
		}
		$dir = get_temp_dir() . 'anh-avatar-' . wp_generate_password( 20, false );
		if ( ! wp_mkdir_p( $dir ) ) {
			throw new RenderException( 'The temporary folder cannot be created.' );
		}
		try {
			$this->driver->download( $clip['order'], $this->key, $dir . '/in.mp3' );
			$this->settle( $clip['order'], self::SOUND, $this->sound_price( $clip ) );
			$file = self::file();
			Voiceover::to_wav( $dir . '/in.mp3', $file, ! empty( $clip['pcm'] ), $this->host, $this->process );
			$clip = self::heard( $clip, $file );
		} catch ( Refused $refused ) {
			throw $refused; // There will never be a sound.
		} catch ( \Throwable $error ) {
			// It is paid, so fetching it is tried again.
			return $this->missed( $clip, $error );
		} finally {
			array_map( 'wp_delete_file', (array) glob( $dir . '/*' ) );
			rmdir( $dir );
		}
		return $this->keep( $clip );
	}

	/**
	 * Orders the video for a finished sound.
	 *
	 * @param array<string,mixed> $clip Piece.
	 * @return array<string,mixed>
	 * @throws RenderException|RenderLimit As advance().
	 */
	private function film( array $clip ): array {
		if ( ! is_file( $clip['file'] ) ) {
			throw new RenderException( 'The sound is gone.' );
		}
		$this->fits( $clip, $clip['seconds'] );
		if ( $clip['seconds'] < self::MIN_SECONDS ) {
			throw new RenderException( 'The sound is too short for a video.' );
		}
		$cost = $this->video_price( $clip, $clip['seconds'] );
		if ( ! empty( $clip['split'] ) ) {
			return $this->film_halves( $clip, intdiv( $cost, 2 ) );
		}
		( $this->check )( $cost );
		$request = new Request(
			implode( ' ', $clip['sentences'] ),
			$clip['language'],
			$clip['title'],
			$clip['presenter'],
			$clip['voice'],
			$clip['picture'],
			$clip['overlay'],
			$clip['file'],
			$clip['seconds'],
			$clip['picture'],
			empty( $clip['turns'] ) ? Motion::prompt( $clip['language'], (string) ( $clip['motion'] ?? '' ) ) : Pair::prompt( $clip ),
			$clip['model'],
			(int) ( $clip['attachment'] ?? 0 ),
			(int) ( $clip['person'] ?? 0 ),
			...self::figure( $clip ),
			size: (string) ( $clip['size'] ?? '' )
		);
		$clip    = $this->pay( $clip, self::SENDING, self::FILMING, self::VIDEO, $cost, fn(): string => $this->driver->submit( $request, $this->key ) );
		self::clean( $clip );
		return $clip;
	}

	/**
	 * Orders one video for each half of the picture. An order that has left is noted at once, so
	 * a second try orders only what is missing.
	 *
	 * @param array<string,mixed> $clip Piece with turns.
	 * @param int                 $cost Price of one of the two.
	 * @return array<string,mixed>
	 * @throws RenderException|RenderLimit As advance().
	 */
	private function film_halves( array $clip, int $cost ): array {
		$clip['orders'] ??= array();
		( $this->check )( $cost * ( 2 - count( $clip['orders'] ) ) );
		foreach ( array( 0, 1 ) as $side ) {
			if ( isset( $clip['orders'][ $side ] ) ) {
				continue;
			}
			$half    = Pair::half( $clip, $side, $this->host, $this->process );
			$request = new Request(
				implode( ' ', array_merge( array(), ...array_column( array_filter( $clip['turns'], static fn( array $turn ): bool => $turn['side'] === $side ), 'sentences' ) ) ),
				$clip['language'],
				$clip['title'],
				$clip['presenter'],
				$clip['voice'],
				$half['picture'],
				$clip['overlay'],
				$half['sound'],
				$clip['seconds'],
				$half['picture'],
				Motion::prompt( $clip['language'] ),
				$clip['model'],
				size: (string) ( $clip['size'] ?? '' )
			);
			$clip    = $this->pay( $clip, self::SENDING, self::SENDING, self::VIDEO, $cost, fn(): string => $this->driver->submit( $request, $this->key ) );

			$clip['orders'][ $side ] = $clip['order'];
			$this->keep( $clip );
		}
		$clip['step'] = self::FILMING;
		$clip         = $this->keep( $clip );
		self::clean( $clip );
		return $clip;
	}

	/**
	 * The last fields of the request: the further pictures of the figure that may still leave
	 * this site, with what belongs to them.
	 *
	 * @param array<string,mixed> $clip Piece.
	 * @return array{0:array<string,string>,1:string,2:int}
	 */
	private static function figure( array $clip ): array {
		$images = Figure::usable( (int) ( $clip['person'] ?? 0 ), (array) ( $clip['figure'] ?? array() ) );
		return $images
			? array( array_map( array( Looks::class, 'picture' ), $images ), (string) ( $clip['appearance'] ?? '' ), (int) ( $clip['extra_micro'] ?? 0 ) )
			: array( array(), '', 0 );
	}

	/**
	 * Sends one paid order, once.
	 *
	 * @param array<string,mixed> $clip   Piece.
	 * @param string              $during Step while the order is on its way.
	 * @param string              $after  Step when the service has it.
	 * @param string              $kind   SOUND or VIDEO.
	 * @param int                 $cost   Price.
	 * @param \Closure():string   $send   Sends it.
	 * @return array<string,mixed>
	 * @throws RenderException If it was refused, or if nobody knows.
	 */
	private function pay( array $clip, string $during, string $after, string $kind, int $cost, \Closure $send ): array {
		$clip['step'] = $during;
		$this->keep( $clip );
		try {
			$order = $send();
		} catch ( Rejected $error ) {
			throw $error;
		} catch ( \Throwable $error ) {
			( $this->count )( $kind, $cost );
			throw new RenderException( 'It is not clear whether the service took the order. It counts as paid and is not repeated. ' . $error->getMessage() );
		}
		( $this->count )( $kind, $cost );
		if ( '' === $order ) {
			throw new RenderException( 'The avatar service returned no id.' );
		}
		$clip['step']  = $after;
		$clip['order'] = $order;
		// How the service was asked, if it says so. The next order replaces the handle, not this.
		$told = json_decode( $order, true );
		$via  = $told['via'] ?? '';
		if ( $via ) {
			$clip['via'][ $kind ] = $via;
		}
		// Pictures of the figure that were meant to go along and did not.
		if ( self::VIDEO === $kind && ! empty( $clip['figure'] ) ) {
			$lost = count( $clip['figure'] ) - count( Figure::usable( (int) ( $clip['person'] ?? 0 ), $clip['figure'] ) ) + (int) ( $told['left_out'] ?? 0 );
			if ( $lost ) {
				$clip['left_out'] = $lost;
			}
		}
		$clip['misses'] = 0;
		return $this->keep( $clip );
	}

	/**
	 * Asks the service for the state of the current order.
	 *
	 * @param array<string,mixed> $clip Piece; changed.
	 * @return Status|null Null if it gave no answer.
	 */
	private function ask( array &$clip ): ?Status {
		try {
			if ( self::FILMING === $clip['step'] && ! empty( $clip['split'] ) ) {
				// One half alone is no video: failed if one has failed, done if both are.
				foreach ( $clip['orders'] as $order ) {
					$status = $this->driver->poll( $order, $this->key );
					if ( Status::DONE !== $status->state ) {
						break;
					}
				}
				return $status;
			}
			$status = $this->driver->poll( $clip['order'], $this->key );
		} catch ( \Throwable $error ) {
			$clip = $this->missed( $clip, $error );
			return null;
		}
		return $status;
	}

	/**
	 * Notes that the service gave no usable answer.
	 *
	 * @param array<string,mixed> $clip  Piece.
	 * @param \Throwable          $error What happened.
	 * @return array<string,mixed>
	 * @throws RenderException If that has happened too often.
	 */
	private function missed( array $clip, \Throwable $error ): array {
		++$clip['misses'];
		if ( $clip['misses'] >= self::MISSES ) {
			throw new RenderException( $error->getMessage() );
		}
		return $this->keep( $clip );
	}

	/**
	 * Refuses a sound that is too long for the model.
	 *
	 * @param array<string,mixed> $clip    Piece.
	 * @param float               $seconds Length.
	 * @throws RenderException If it is.
	 */
	private function fits( array $clip, float $seconds ): void {
		$model = $this->driver->models()[ $clip['model'] ] ?? null;
		if ( ! $model ) {
			throw new RenderException( 'The model of the avatar service does not exist any more.' );
		}
		if ( $seconds > $model['max_seconds'] ) {
			throw new RenderException( sprintf( 'The text takes %d seconds or more, %s gets at most %d.', (int) ceil( $seconds ), $model['label'], $model['max_seconds'] ) );
		}
	}

	/**
	 * Price of the sound.
	 *
	 * @param array<string,mixed> $clip Piece.
	 */
	private function sound_price( array $clip ): int {
		return (int) ceil( mb_strlen( implode( ' ', $clip['sentences'] ) ) * (float) $this->prices['usd_per_1000'] * 1000 - 1e-6 );
	}

	/**
	 * Price of the video; services count whole seconds. A split clip is two videos.
	 *
	 * @param array<string,mixed> $clip    Piece.
	 * @param float               $seconds Length.
	 */
	private function video_price( array $clip, float $seconds ): int {
		$one = (int) ceil( ceil( $seconds ) * (float) $this->prices['usd_per_minute'] / 60 * 1000000 - 1e-6 ) + (int) ( $clip['extra_micro'] ?? 0 );
		return empty( $clip['split'] ) ? $one : 2 * $one;
	}

	/**
	 * Speech on this server, as the way "local" uses it.
	 *
	 * @param Host    $host    Programs.
	 * @param Process $process Starts programs.
	 */
	public static function local_speech( Host $host, Process $process ): Speech {
		$own    = new PiperSpeech( $host, $process );
		$speech = apply_filters( 'anh_local_speech', $own );
		return $speech instanceof Speech ? $speech : $own;
	}

	/**
	 * Notes a finished sound.
	 *
	 * @param array<string,mixed> $clip Piece.
	 * @param string              $file WAV file.
	 * @return array<string,mixed>
	 */
	private static function heard( array $clip, string $file ): array {
		$info            = Wav::info( $file );
		$clip['file']    = $file;
		$clip['seconds'] = $info['bytes'] / ( $info['rate'] * $info['channels'] * 2 );
		$clip['step']    = self::SPOKEN;
		$clip['misses']  = 0;
		return $clip;
	}

	/**
	 * Stores the piece.
	 *
	 * @param array<string,mixed> $clip Piece.
	 * @return array<string,mixed> The same.
	 */
	private function keep( array $clip ): array {
		( $this->save )( $clip );
		return $clip;
	}

	/**
	 * Name of a new sound file.
	 */
	private static function file(): string {
		return get_temp_dir() . self::FILES . wp_generate_password( 20, false ) . '.wav';
	}
}
