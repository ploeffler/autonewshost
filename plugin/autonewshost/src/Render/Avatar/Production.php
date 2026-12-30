<?php
/**
 * An episode made of several clips of an avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Data\Usage;
use Autonewshost\Newsdesk\Connections\Usage as ConnectionUsage;
use Autonewshost\Render\Core\Media;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Composer;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\Local\Text;
use Autonewshost\Render\Local\Wav;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- own files.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; the text is masked and stored.

/**
 * Every run() takes the episode a step further and stores what has happened, so any run may be
 * the last one of a server: first all sounds, then the price of the whole episode, then the
 * videos, a few at a time, then the cut. A finished clip is downloaded at once and never ordered
 * again, not even for a new approval of the same words.
 *
 * What costs nothing is repeated without asking. A clip that has failed after it was ordered
 * counts as paid and waits for a click (class Clips); if nobody comes, the next renderer takes
 * the episode.
 *
 * State, one option per episode: once (approval), remote, driver, show_id, job_id, refused,
 * disclosure, title, several, folder, estimated, checked, pieces (class Pieces).
 */
final class Production {

	/**
	 * Orders at the service at the same time. New fal accounts may run two.
	 */
	public const PARALLEL = 2;

	/**
	 * Seconds one run may start new work.
	 */
	private const BUDGET = 40;

	/**
	 * How often something that costs nothing is tried, and the pause between.
	 */
	private const TRIES = 3;
	private const RETRY = 50;

	/**
	 * Unanswered downloads in a row until a clip counts as lost.
	 */
	private const MISSES = 10;

	/**
	 * How long a failed clip waits for a click if others are finished and there is another way.
	 */
	private const PATIENCE = 3 * HOUR_IN_SECONDS;

	/**
	 * Seconds a scene lies over the beginning of a block, and a report over each side of a cut.
	 */
	private const INSERT = 2.5;
	private const COVER  = 1.2;

	private const CLICKS = AvatarRenderer::PREFIX . 'again_';

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $state   State.
	 * @param SoundDriver         $driver  Service.
	 * @param string              $key     Key of the account.
	 * @param Host                $host    Programs.
	 * @param Process             $process Starts programs.
	 */
	public function __construct(
		private array $state,
		private readonly SoundDriver $driver,
		private readonly string $key,
		private readonly Host $host,
		private readonly Process $process
	) {}

	/**
	 * Plans the episode of a job. Finished clips of an earlier approval are taken over.
	 *
	 * @param RenderJob   $job     Job.
	 * @param SoundDriver $driver  Service.
	 * @param Host        $host    Programs.
	 * @param Process     $process Starts programs.
	 * @return array<string,mixed> State, already stored.
	 */
	public static function plan( RenderJob $job, SoundDriver $driver, Host $host, Process $process ): array {
		$old   = self::read( $job->episode_id );
		$state = array(
			'once'       => self::once( $job ),
			'remote'     => $job->episode_id . ':' . wp_generate_password( 20, false ),
			'driver'     => $driver->id(),
			'show_id'    => $job->show_id,
			'job_id'     => $job->job_id,
			'refused'    => '',
			'disclosure' => $job->disclosure,
			'title'      => $job->title,
			'several'    => count( $job->people() ) > 1,
			'folder'     => '' === ( $old['folder'] ?? '' ) ? Folder::name() : $old['folder'],
			'estimated'  => false,
			'checked'    => false,
			'pieces'     => array(),
		);
		try {
			$state['pieces'] = self::reuse( Pieces::of( $job, $driver, $host, $process ), $old, $driver->id() );
		} catch ( RenderException $error ) {
			$state['refused'] = $error->getMessage();
			$state['folder']  = '';
			self::forget( $job->episode_id );
		}
		foreach ( $old['pieces'] ?? array() as $piece ) {
			Clip::clean( $piece['clip'] );
		}
		delete_option( self::CLICKS . $job->episode_id );
		self::store( $state );
		return $state;
	}

	/**
	 * Which approval a job belongs to.
	 *
	 * @param RenderJob $job Job.
	 */
	public static function once( RenderJob $job ): string {
		return $job->job_id . ':' . $job->script_hash;
	}

	/**
	 * State as stored now, also if another request changed it. An episode ordered by version
	 * 1.1 has one clip for everything and goes on as an episode with one piece.
	 *
	 * @param int $episode_id Episode.
	 * @return array<string,mixed> Empty if there is none.
	 */
	public static function read( int $episode_id ): array {
		$state = self::option( AvatarRenderer::PREFIX . $episode_id );
		if ( ! isset( $state['clip'] ) ) {
			return $state;
		}
		$clip    = $state['clip'];
		$ordered = in_array( $clip['step'], array( Clip::SENDING, Clip::FILMING ), true );
		unset( $state['clip'] );
		return $state + array(
			'several'   => false,
			'folder'    => Folder::name(),
			'estimated' => Clip::NEW !== $clip['step'],
			'checked'   => $ordered,
			'pieces'    => array(
				array( 'length' => $clip['seconds'] ) + Pieces::piece(
					array(
						'block'    => 0,
						'type'     => '',
						'event_id' => 0,
						'person'   => 0,
						'name'     => (string) $clip['presenter'],
						'pictures' => array(),
					),
					$clip
				),
			),
		);
	}

	/**
	 * Stores the state of an episode.
	 *
	 * @param array<string,mixed> $state State.
	 */
	public static function store( array $state ): void {
		update_option( AvatarRenderer::PREFIX . (int) $state['remote'], $state, false );
	}

	/**
	 * Removes the state of an episode with its files.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function forget( int $episode_id ): void {
		self::tidy( self::read( $episode_id ) );
		delete_option( AvatarRenderer::PREFIX . $episode_id );
		delete_option( self::CLICKS . $episode_id );
	}

	/**
	 * The episode is finished: the files go, a short record of the clips stays.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function finish( int $episode_id ): void {
		$state = self::read( $episode_id );
		if ( empty( $state['pieces'] ) ) {
			self::forget( $episode_id );
			return;
		}
		self::tidy( $state );
		delete_option( self::CLICKS . $episode_id );
		foreach ( $state['pieces'] as $i => $piece ) {
			$state['pieces'][ $i ]['clip']     = array_intersect_key( $piece['clip'], array_flip( array( 'step', 'sentences' ) ) );
			$state['pieces'][ $i ]['pictures'] = array();
		}
		$state['folder']   = '';
		$state['finished'] = time();
		self::store( $state );
	}

	/**
	 * No renderer could make the episode. What is paid is kept for a new approval.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function failed( int $episode_id ): void {
		$state = self::read( $episode_id );
		if ( ! in_array( Pieces::DONE, array_column( $state['pieces'] ?? array(), 'state' ), true ) ) {
			self::forget( $episode_id );
			return;
		}
		$state['refused'] = '' === $state['refused'] ? 'The episode could not be rendered.' : $state['refused'];
		self::store( $state );
	}

	/**
	 * Notes that somebody wants a clip again and agrees to its price. The next run orders it.
	 *
	 * @param int $episode_id Episode.
	 * @param int $number     Clip.
	 * @param int $round      How often it was asked for so far.
	 * @param int $price      Millionths of a US dollar.
	 */
	public static function ask_again( int $episode_id, int $number, int $round, int $price ): void {
		update_option( self::CLICKS . $episode_id, array( $number => array( $round, $price ) ) + self::clicks( $episode_id ), false );
	}

	/**
	 * Clips asked for that no run has seen yet.
	 *
	 * @param int $episode_id Episode.
	 * @return array<int,array{0:int,1:int}> Clip => round and price.
	 */
	public static function clicks( int $episode_id ): array {
		return self::option( self::CLICKS . $episode_id );
	}

	/**
	 * State.
	 *
	 * @return array<string,mixed>
	 */
	public function state(): array {
		return $this->state;
	}

	/**
	 * Whether anything was paid that would be lost.
	 */
	public function paid(): bool {
		return $this->finished_one() || array_sum( array_column( $this->state['pieces'], 'paid' ) ) > 0;
	}

	/**
	 * What it costs to make a clip again: the video, and the sound if it is gone as well.
	 *
	 * @param int $number Clip.
	 */
	public function price( int $number ): int {
		$piece  = $this->state['pieces'][ $number ];
		$spoken = $this->has_sound( $piece );
		$price  = $this->clip( $number )->price( $piece['clip'], $spoken ? $piece['clip']['seconds'] : max( $piece['length'], Pieces::estimate( $piece['clip']['sentences'] ) ) );
		return $price['video'] + ( $spoken || $this->speaks_here( $piece ) ? 0 : $price['sound'] );
	}

	/**
	 * Takes the episode as far as it gets now.
	 *
	 * @return Status FAILED with a reason in state()['refused'] means that this renderer will
	 *                not make it; without one, trying again may help.
	 */
	public function run(): Status {
		if ( '' !== $this->state['refused'] ) {
			return new Status( Status::FAILED, 0, $this->state['refused'] );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 900 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions
		}
		$end   = microtime( true ) + self::BUDGET;
		$limit = '';
		try {
			$this->take_clicks();
			$this->collect();
			if ( $this->speak( $end ) ) {
				$this->film( $end );
			}
		} catch ( RenderLimit $error ) {
			$limit = $this->mask( $error->getMessage() );
		} catch ( RenderException $error ) {
			return $this->refuse( $error->getMessage() );
		}
		$failed = $this->failures();
		if ( $this->in_flight() ) {
			return new Status( Status::RUNNING, $this->progress(), 'clips' );
		}
		if ( $failed ) {
			return $this->stuck( $failed );
		}
		if ( '' !== $limit ) {
			return new Status( Status::WAITING, $this->progress(), $limit );
		}
		if ( array_filter( $this->state['pieces'], static fn( array $piece ): bool => Pieces::DONE !== $piece['state'] ) ) {
			return new Status( Status::RUNNING, $this->progress(), 'clips' );
		}
		try {
			return $this->prepare( $end ) ? new Status( Status::DONE, 100 ) : new Status( Status::RUNNING, $this->progress(), 'cut' );
		} catch ( RenderException $error ) {
			return new Status( Status::FAILED, 0, $this->mask( $error->getMessage() ) );
		}
	}

	/**
	 * Joins the finished clips.
	 *
	 * @return array{0:string,1:string} Path of the video, which the caller moves away, and WebVTT.
	 * @throws RenderException If a clip is missing or ffmpeg fails.
	 */
	public function cut(): array {
		foreach ( $this->state['pieces'] as $piece ) {
			if ( Pieces::DONE !== $piece['state'] ) {
				throw new RenderException( 'Not all clips are finished.' );
			}
		}
		$this->prepare( INF );
		$dir     = $this->dir();
		$numbers = array_keys( $this->state['pieces'] );
		Wav::join( array_map( static fn( int $i ): string => $dir . '/voice-' . $i . '.wav', $numbers ), $dir . '/audio.wav', 0.0 );
		$disclosure = (array) $this->state['disclosure'];
		$this->composer()->cut(
			$dir,
			array_map( static fn( int $i ): string => 'part-' . $i . '.mp4', $numbers ),
			'audio.wav',
			array_map( 'strval', (array) ( $disclosure['metadata'] ?? array() ) ) + array(
				'title'   => (string) $this->state['title'],
				'comment' => (string) ( $disclosure['description'] ?? '' ),
			),
			600
		);
		return array( $dir . '/media.mp4', $this->subtitles() );
	}

	/**
	 * Stops everything at the service. Finished clips stay.
	 */
	public function cancel(): void {
		$reason = 'The order was cancelled.';
		foreach ( $this->state['pieces'] as $i => $piece ) {
			if ( Pieces::OPEN === $piece['state'] && in_array( $piece['clip']['step'], array( Clip::SPEAKING, Clip::FILMING ), true ) ) {
				$this->fail( $i, $reason );
				$this->clip( $i )->cancel( $piece['clip'] );
			}
		}
		$this->refuse( $reason );
	}

	/**
	 * Notes that this renderer will not make the episode.
	 *
	 * @param string $reason Why.
	 */
	public function refuse( string $reason ): Status {
		$this->state['refused'] = $this->mask( $reason );
		foreach ( $this->state['pieces'] as $piece ) {
			Clip::clean( $piece['clip'] );
		}
		$this->save();
		return new Status( Status::FAILED, 0, $this->state['refused'] );
	}

	/**
	 * Takes over what a click has asked for.
	 */
	private function take_clicks(): void {
		$episode_id = (int) $this->state['remote'];
		$clicks     = self::clicks( $episode_id );
		foreach ( $clicks as $i => list( $round, $agreed ) ) {
			$piece = $this->state['pieces'][ $i ] ?? null;
			if ( ! $piece || Pieces::OPEN === $piece['state'] || $round !== $piece['round'] || $this->price( $i ) > $agreed ) {
				continue;
			}
			$piece['clip']['step']  = $this->has_sound( $piece ) ? Clip::SPOKEN : Clip::NEW;
			$piece['clip']['order'] = '';

			$this->state['pieces'][ $i ] = array(
				'state'     => Pieces::OPEN,
				'round'     => $round + 1,
				'agreed'    => $agreed,
				'tries'     => 0,
				'retry_at'  => 0,
				'failed_at' => 0,
				'error'     => '',
				'video'     => '',
				'cut'       => '',
			) + $piece;
			$this->remove( $piece['video'] );
		}
		if ( $clicks ) {
			$this->save();
			delete_option( self::CLICKS . $episode_id );
		}
	}

	/**
	 * Asks for all videos on order and downloads what is finished.
	 */
	private function collect(): void {
		foreach ( $this->open( Clip::FILMING ) as $i ) {
			$this->step(
				$i,
				function () use ( $i ): void {
					$clip   = $this->state['pieces'][ $i ]['clip'];
					$status = $this->clip( $i )->poll( $clip );
					if ( Status::FAILED === $status->state ) {
						throw new RenderException( '' === $status->message ? 'The service could not make the clip.' : $status->message );
					}
					if ( Status::DONE === $status->state ) {
						$this->download( $i );
					}
				}
			);
		}
	}

	/**
	 * Fetches a finished video. It is paid, so that is tried several times.
	 *
	 * @param int $i Clip.
	 * @throws RenderException If it has failed too often.
	 */
	private function download( int $i ): void {
		$piece = $this->state['pieces'][ $i ];
		$name  = 'video-' . $i . '-' . strtolower( wp_generate_password( 8, false ) ) . '.mp4';
		$path  = $this->dir() . '/' . $name;
		try {
			$this->driver->download( $piece['clip']['order'], $this->key, $path );
			clearstatcache( true, $path );
			if ( ! is_file( $path ) || filesize( $path ) < 1 || filesize( $path ) > Media::max_bytes() ) {
				throw new RenderException( 'The video of the avatar service is missing or too large.' );
			}
			$size = $this->composer()->size( $this->dir(), $name, 60 );
		} catch ( \Throwable $error ) {
			$this->remove( $name );
			$misses = ( $piece['misses'] ?? 0 ) + 1;
			if ( $misses >= self::MISSES ) {
				throw new RenderException( $error->getMessage() );
			}
			$this->change( $i, array( 'misses' => $misses ) );
			return;
		}
		$this->change(
			$i,
			array(
				'state'  => Pieces::DONE,
				'video'  => $name,
				'size'   => $size,
				'cut'    => '',
				'error'  => '',
				'misses' => 0,
			)
		);
	}

	/**
	 * Makes or orders all sounds that are missing.
	 *
	 * @param float $end When to stop starting new work.
	 * @return bool Whether every clip in work has its sound.
	 * @throws RenderLimit     If the episode does not fit today.
	 * @throws RenderException If it can never be made here.
	 */
	private function speak( float $end ): bool {
		$ready = true;
		for ( $i = 0; $i < count( $this->state['pieces'] ); $i++ ) { // phpcs:ignore Generic.CodeAnalysis.ForLoopWithTestFunctionCall, Squiz.PHP.DisallowSizeFunctionsInLoops -- a clip may be split on the way.
			$piece = $this->state['pieces'][ $i ];
			$step  = $piece['clip']['step'];
			if ( Pieces::OPEN !== $piece['state'] || in_array( $step, array( Clip::SENDING, Clip::FILMING ), true ) ) {
				continue;
			}
			if ( Clip::SPOKEN !== $step ) {
				if ( Clip::NEW === $step && ( microtime( true ) > $end || ! $this->may_order( $i ) || ( ! $this->speaks_here( $piece ) && ! $this->may_buy_speech() ) ) ) {
					$ready = false;
					continue;
				}
				$this->step( $i, fn() => $this->change( $i, array( 'clip' => $this->clip( $i )->sound( $this->state['pieces'][ $i ]['clip'] ) ) ) );
			}
			$piece = $this->state['pieces'][ $i ];
			if ( Pieces::OPEN === $piece['state'] && Clip::SPOKEN === $piece['clip']['step'] ) {
				if ( ! $this->settle( $i ) ) {
					--$i; // Split: both halves are spoken again.
				}
			} elseif ( Pieces::OPEN === $piece['state'] ) {
				$ready = false;
			}
		}
		return $ready;
	}

	/**
	 * Whether a paid sound may be ordered now. Before the first one the whole episode has to
	 * fit into the limits by its estimated price.
	 *
	 * @throws RenderLimit|RenderException If it does not.
	 */
	private function may_buy_speech(): bool {
		if ( ! $this->state['estimated'] ) {
			$cost   = 0;
			$orders = 0;
			foreach ( $this->state['pieces'] as $i => $piece ) {
				if ( Pieces::OPEN === $piece['state'] ) {
					$cost   += $this->price( $i );
					$orders += $this->has_sound( $piece ) || $this->speaks_here( $piece ) ? 1 : 2;
				}
			}
			Limits::check( $cost, (int) $this->state['show_id'], $orders );
			$this->state['estimated'] = true;
			$this->save();
		}
		return $this->in_flight() < self::PARALLEL;
	}

	/**
	 * Moves a new sound to the clips, where it stays for another try. A very short one gets
	 * silence at the end, as no model takes it; the cut leaves that out again.
	 *
	 * @param int $i Clip.
	 * @return bool False if the clip was too long and is two clips now.
	 * @throws RenderException If it is too long and cannot be split.
	 */
	private function settle( int $i ): bool {
		$piece = $this->state['pieces'][ $i ];
		$clip  = $piece['clip'];
		if ( $this->has_sound( $piece ) && dirname( $clip['file'] ) === $this->dir() ) {
			return true;
		}
		$model = $this->driver->models()[ $clip['model'] ] ?? null;
		if ( $model && $clip['seconds'] > $model['max_seconds'] ) {
			// Only the speech of this server knows the times of the sentences, and only that is free.
			$halves = $clip['times'] ? Pieces::halve( $piece ) : null;
			if ( ! $halves ) {
				throw new RenderException( sprintf( 'The text takes %d seconds, %s gets at most %d.', (int) ceil( $clip['seconds'] ), $model['label'], $model['max_seconds'] ) );
			}
			Clip::clean( $clip );
			array_splice( $this->state['pieces'], $i, 1, $halves );
			$this->state['pieces'] = Pieces::cover( $this->state['pieces'] );
			$this->save();
			return false;
		}
		$file = $this->dir() . '/sound-' . strtolower( wp_generate_password( 12, false ) ) . '.wav';
		$rest = max( 0.0, Clip::MIN_SECONDS - $clip['seconds'] );
		if ( is_file( $clip['file'] ) ) {
			Wav::join( array( $clip['file'] ), $file, $rest );
			Clip::clean( $clip );
			$clip['file'] = $file;
		}
		$this->change(
			$i,
			array(
				'length' => $clip['seconds'],
				'clip'   => array( 'seconds' => $clip['seconds'] + $rest ) + $clip,
			)
		);
		return true;
	}

	/**
	 * Orders the videos, a few at a time. Before the first one the whole episode has to fit into
	 * the limits; class Clip checks each one again.
	 *
	 * @param float $end When to stop starting new work.
	 * @throws RenderLimit     If the next one has to wait.
	 * @throws RenderException If the episode costs more than a limit.
	 */
	private function film( float $end ): void {
		foreach ( $this->open( Clip::SENDING ) as $i ) {
			$this->order( $i ); // Interrupted, so this only notes that it counts as paid.
		}
		$open = $this->open( Clip::SPOKEN );
		if ( ! $this->state['checked'] && $open ) {
			Limits::check( (int) array_sum( array_map( array( $this, 'price' ), $open ) ), (int) $this->state['show_id'], count( $open ) );
			$this->state['checked'] = true;
			$this->save();
		}
		foreach ( $open as $i ) {
			if ( $this->in_flight() >= self::PARALLEL || microtime( true ) > $end ) {
				return;
			}
			if ( $this->may_order( $i ) ) {
				$this->order( $i );
			}
		}
	}

	/**
	 * Orders one video.
	 *
	 * @param int $i Clip.
	 */
	private function order( int $i ): void {
		$this->step( $i, fn() => $this->change( $i, array( 'clip' => $this->clip( $i )->advance( $this->state['pieces'][ $i ]['clip'] ) ) ) );
	}

	/**
	 * Whether new work may start for a clip. After a failure nothing is ordered any more, except
	 * what somebody has clicked.
	 *
	 * @param int $i Clip.
	 */
	private function may_order( int $i ): bool {
		$piece = $this->state['pieces'][ $i ];
		return $piece['retry_at'] <= time() && ( $piece['agreed'] || ! $this->failures() );
	}

	/**
	 * Does something with one clip and sorts what goes wrong: free to try again, or paid.
	 *
	 * @param int      $i    Clip.
	 * @param callable $work Work.
	 * @throws RenderLimit     If it has to wait.
	 * @throws RenderException If nothing is paid yet and another renderer can take over at once.
	 */
	private function step( int $i, callable $work ): void {
		try {
			$work();
			return;
		} catch ( RenderLimit $limit ) {
			throw $limit;
		} catch ( \Throwable $error ) {
			$message = $error->getMessage();
			$refused = $error instanceof Rejected;
		}
		// Class Clip stores the piece before an order leaves, so its step tells whether one did.
		$piece = $this->state['pieces'][ $i ];
		$step  = $piece['clip']['step'];
		if ( ! $refused && in_array( $step, array( Clip::ASKING, Clip::SPEAKING, Clip::SENDING, Clip::FILMING ), true ) ) {
			$this->fail( $i, $message );
			return;
		}
		$piece['clip']['step'] = array(
			Clip::ASKING  => Clip::NEW,
			Clip::SENDING => Clip::SPOKEN,
		)[ $step ] ?? $step;
		++$piece['tries'];
		$piece['retry_at'] = time() + self::RETRY;
		$piece['error']    = $this->mask( $message );
		$this->change( $i, $piece );
		if ( ! $this->paid() && AvatarRenderer::another( (int) $this->state['remote'], (bool) $this->state['several'] ) ) {
			throw new RenderException( $message );
		}
		if ( $piece['tries'] >= self::TRIES ) {
			$this->fail( $i, $message );
		}
	}

	/**
	 * Notes that a clip has failed for good.
	 *
	 * @param int    $i      Clip.
	 * @param string $reason Why.
	 */
	private function fail( int $i, string $reason ): void {
		$this->change(
			$i,
			array(
				'state'     => Pieces::FAILED,
				'failed_at' => time(),
				'error'     => $this->mask( $reason ),
			)
		);
	}

	/**
	 * Nothing is on order any more and some clips have failed: they wait for a click as long as
	 * that makes sense.
	 *
	 * @param int[] $failed Clips.
	 */
	private function stuck( array $failed ): Status {
		$first   = $failed[0];
		$message = sprintf( 'Clip %d: %s', $first + 1, $this->state['pieces'][ $first ]['error'] );
		$since   = max( array_map( fn( int $i ): int => $this->state['pieces'][ $i ]['failed_at'], $failed ) );
		if ( ( ! $this->finished_one() || time() - $since > self::PATIENCE ) && AvatarRenderer::another( (int) $this->state['remote'], (bool) $this->state['several'] ) ) {
			return $this->refuse( $message );
		}
		return new Status( Status::WAITING, $this->progress(), $message );
	}

	/**
	 * Brings all clips to the same size, speed and loudness. What is made is kept.
	 *
	 * @param float $end When to stop starting new work.
	 * @return bool Whether all are ready.
	 * @throws RenderException If ffmpeg fails.
	 */
	private function prepare( float $end ): bool {
		$size   = $this->size();
		$time   = 0.0;
		$pieces = $this->state['pieces'];
		foreach ( $pieces as $i => $piece ) {
			$from   = (int) round( $time * Composer::FPS );
			$time  += $piece['length'];
			$frames = max( 1, (int) round( $time * Composer::FPS ) - $from );
			$cut    = $piece['video'] . ':' . $size[0] . 'x' . $size[1] . ':' . $frames;
			$dir    = $this->dir();
			if ( $cut === $piece['cut'] && is_file( $dir . '/part-' . $i . '.mp4' ) && is_file( $dir . '/voice-' . $i . '.wav' ) ) {
				continue;
			}
			if ( microtime( true ) > $end ) {
				return false;
			}
			if ( ! is_file( $dir . '/' . $piece['video'] ) ) {
				$this->fail( $i, 'The clip is gone.' );
				return false;
			}
			$make = fn( array $pictures ) => $this->composer()->part(
				$dir,
				$piece['video'],
				'part-' . $i . '.mp4',
				$size,
				$frames,
				(string) ( $this->state['disclosure']['overlay'] ?? '' ),
				// As worker/anh_render/disclosure.py names a presenter, in the language of the disclosure.
				'' === $piece['name'] ? '' : sprintf( 'de' === ( $this->state['disclosure']['language'] ?? '' ) ? '%s (virtuell)' : '%s (virtual)', $piece['name'] ),
				$pictures,
				900
			);

			$pictures = $this->pictures( $piece, $frames );
			try {
				$make( $pictures );
			} catch ( RenderException $error ) {
				if ( ! $pictures ) {
					throw $error;
				}
				$make( array() ); // A broken picture is left out.
			}
			$sound = $this->has_sound( $piece ) ? basename( $piece['clip']['file'] ) : $piece['video'];
			$this->composer()->voice( $dir, $sound, 'voice-' . $i . '.wav', $piece['length'], 300 );
			$this->change( $i, array( 'cut' => $cut ) );
		}
		return true;
	}

	/**
	 * Size of the episode: that of the largest landscape clip, else of the largest one.
	 *
	 * @return array{0:int,1:int}
	 */
	private function size(): array {
		$best = array( 0, 0 );
		foreach ( array_column( $this->state['pieces'], 'size' ) as $size ) {
			$wide = $size[0] >= $size[1];
			$held = $best[0] >= $best[1];
			if ( ! $best[0] || ( $wide && ! $held ) || ( $wide === $held && $size[0] * $size[1] > $best[0] * $best[1] ) ) {
				$best = $size;
			}
		}
		$scale = min( 1, 1920 / max( 1, ...$best ) );
		return array_map( static fn( int $side ): int => max( 2, 2 * (int) round( $side * $scale / 2 ) ), $best );
	}

	/**
	 * Pictures over a clip: the scene at the beginning of a block, else the report at the cuts.
	 *
	 * @param array<string,mixed> $piece  Piece.
	 * @param int                 $frames Its length.
	 * @return array<int,array<string,mixed>> For Composer::part().
	 */
	private function pictures( array $piece, int $frames ): array {
		$found  = array();
		$insert = $piece['pictures']['insert'] ?? '';
		$cover  = min( (int) round( self::COVER * Composer::FPS ), intdiv( $frames, 4 ) );
		$add    = static function ( string $path, int $from, int $length, float $start, float $stop ) use ( &$found ): void {
			if ( $length > 0 && is_readable( $path ) ) {
				$found[] = array(
					'path'   => $path,
					'from'   => $from,
					'frames' => $length,
					'zoom'   => array( $start, $stop ),
				);
			}
		};
		if ( '' !== $insert && $piece['length'] >= Clip::MIN_SECONDS ) {
			$add( $insert, 0, min( $frames, (int) round( self::INSERT * Composer::FPS ) ), 1.0, 1.08 );
		} elseif ( isset( $piece['pictures']['head'] ) ) {
			$add( $piece['pictures']['head'], 0, $cover, 1.04, 1.08 );
		}
		if ( isset( $piece['pictures']['tail'] ) ) {
			$from = $frames - $cover;
			// Never two pictures one after the other.
			if ( ! $found || $from > $found[0]['frames'] + $cover ) {
				$add( $piece['pictures']['tail'], $from, $cover, 1.0, 1.04 );
			}
		}
		return $found;
	}

	/**
	 * WebVTT of the whole episode. In a talk a cue starts with the name when somebody else
	 * begins to speak.
	 */
	private function subtitles(): string {
		$spoken = array();
		$start  = 0.0;
		$last   = null;
		foreach ( $this->state['pieces'] as $piece ) {
			$clip  = $piece['clip'];
			$times = $clip['times'] ? $clip['times'] : self::share( $clip['sentences'], $piece['length'] );
			foreach ( $clip['sentences'] as $number => $sentence ) {
				$speaker  = $this->state['several'] && $piece['person'] !== $last ? $piece['name'] . ': ' : '';
				$last     = $piece['person'];
				$spoken[] = array(
					'start' => $start + $times[ $number ]['start'],
					'end'   => $start + $times[ $number ]['end'],
					'text'  => $speaker . $sentence,
				);
			}
			$start += $piece['length'];
		}
		return Text::vtt( $spoken );
	}

	/**
	 * Each sentence's share of the time by its length; a service reports no timing.
	 *
	 * @param string[] $sentences Sentences.
	 * @param float    $seconds   Length of all.
	 * @return array<int,array{start:float,end:float}>
	 */
	public static function share( array $sentences, float $seconds ): array {
		$total = max( 1, array_sum( array_map( 'mb_strlen', $sentences ) ) );
		$time  = 0.0;
		$times = array();
		foreach ( $sentences as $sentence ) {
			$end     = $time + $seconds * mb_strlen( $sentence ) / $total;
			$times[] = array(
				'start' => $time,
				'end'   => $end,
			);
			$time    = $end;
		}
		return $times;
	}

	/**
	 * One clip at the service, with everything class Clip needs to order and store it.
	 *
	 * @param int $i Clip.
	 * @throws RenderException If its price is not known any more.
	 */
	private function clip( int $i ): Clip {
		$show  = (int) $this->state['show_id'];
		$price = Config::price( (string) $this->state['pieces'][ $i ]['clip']['model'] );
		if ( $price <= 0 ) {
			throw new RenderException( 'The price of the model is missing.' );
		}
		return new Clip(
			$this->driver,
			$this->key,
			array(
				'usd_per_minute' => $price,
				'usd_per_1000'   => (float) Config::all()['usd_per_1000'],
			),
			static function ( int $cost ) use ( $show ): void {
				try {
					Limits::check( $cost, $show );
				} catch ( RenderLimit $limit ) {
					throw $limit;
				} catch ( RenderException $error ) {
					// The whole episode did fit, so a limit was changed or used up meanwhile.
					throw new RenderLimit( $error->getMessage() );
				}
			},
			function ( string $kind, int $cost ) use ( $i, $show ): void {
				Usage::add(
					AvatarRenderer::CALL,
					array(
						'purpose'    => $kind,
						'connection' => AvatarRenderer::ID . ':' . $this->state['driver'],
						'cost_micro' => $cost,
						'currency'   => 'USD',
						'show_id'    => $show,
						'episode_id' => (int) $this->state['remote'],
						'job_id'     => (int) $this->state['job_id'],
					)
				);
				$borrowed = Config::borrowed();
				if ( $borrowed ) {
					ConnectionUsage::record( $borrowed, $cost / 1000000 );
				}
				$this->change( $i, array( 'paid' => $this->state['pieces'][ $i ]['paid'] + $cost ) );
			},
			function ( array $clip ) use ( $i ): void {
				$this->change( $i, array( 'clip' => $clip ) );
			},
			$this->host,
			$this->process
		);
	}

	/**
	 * Whether this server speaks a clip itself.
	 *
	 * @param array<string,mixed> $piece Piece.
	 */
	private function speaks_here( array $piece ): bool {
		return false !== ( $piece['clip']['local'] ?? true ) && '' === Clip::local_speech( $this->host, $this->process )->unavailable_reason();
	}

	/**
	 * Whether the sound of a clip is there.
	 *
	 * @param array<string,mixed> $piece Piece.
	 */
	private function has_sound( array $piece ): bool {
		return '' !== (string) ( $piece['clip']['file'] ?? '' ) && is_file( $piece['clip']['file'] );
	}

	/**
	 * Clips in work at a step.
	 *
	 * @param string $step Step of class Clip.
	 * @return int[]
	 */
	private function open( string $step ): array {
		return array_keys( array_filter( $this->state['pieces'], static fn( array $piece ): bool => Pieces::OPEN === $piece['state'] && $piece['clip']['step'] === $step ) );
	}

	/**
	 * Clips that have failed.
	 *
	 * @return int[]
	 */
	private function failures(): array {
		return array_keys( array_column( $this->state['pieces'], 'state' ), Pieces::FAILED, true );
	}

	/**
	 * Whether at least one clip is finished.
	 */
	private function finished_one(): bool {
		return in_array( Pieces::DONE, array_column( $this->state['pieces'], 'state' ), true );
	}

	/**
	 * Number of orders the service is working on.
	 */
	private function in_flight(): int {
		return count( $this->open( Clip::SPEAKING ) ) + count( $this->open( Clip::FILMING ) );
	}

	/**
	 * How far the episode is, in percent. It only grows when a clip gets further.
	 */
	private function progress(): int {
		$done  = 0.0;
		$parts = array(
			Clip::SPEAKING => 0.05,
			Clip::SPOKEN   => 0.1,
			Clip::SENDING  => 0.1,
			Clip::FILMING  => 0.3,
		);
		foreach ( $this->state['pieces'] as $piece ) {
			$done += Pieces::DONE === $piece['state'] ? ( '' === $piece['cut'] ? 0.9 : 1.0 ) : ( $parts[ $piece['clip']['step'] ] ?? 0.0 );
		}
		return 2 + (int) floor( 96 * $done / max( 1, count( $this->state['pieces'] ) ) );
	}

	/**
	 * Changes a clip and stores everything.
	 *
	 * @param int                 $i      Clip.
	 * @param array<string,mixed> $change New values.
	 */
	private function change( int $i, array $change ): void {
		$this->state['pieces'][ $i ] = $change + $this->state['pieces'][ $i ];
		$this->save();
	}

	/**
	 * Stores the state.
	 */
	private function save(): void {
		self::store( $this->state );
	}

	/**
	 * Folder of the clips.
	 */
	private function dir(): string {
		return Folder::path( $this->state['folder'] );
	}

	/**
	 * Removes a file of the folder.
	 *
	 * @param string $name Name, may be empty.
	 */
	private function remove( string $name ): void {
		$path = $this->dir() . '/' . basename( $name );
		if ( '' !== $name && is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Cutting tools.
	 */
	private function composer(): Composer {
		return new Composer( $this->host, $this->process );
	}

	/**
	 * A message without the key.
	 *
	 * @param string $text Message.
	 */
	private function mask( string $text ): string {
		return AvatarRenderer::mask( $text, $this->key );
	}

	/**
	 * Takes finished clips and sounds of an earlier approval that say the same.
	 *
	 * @param array<int,array<string,mixed>> $pieces New pieces.
	 * @param array<string,mixed>            $old    Earlier state.
	 * @param string                         $driver Service.
	 * @return array<int,array<string,mixed>>
	 */
	private static function reuse( array $pieces, array $old, string $driver ): array {
		$known = array();
		if ( ( $old['driver'] ?? '' ) !== $driver || ! empty( $old['finished'] ) ) {
			return $pieces;
		}
		foreach ( $old['pieces'] ?? array() as $piece ) {
			$known[ Pieces::mark( $piece['clip'] ) ][] = $piece;
		}
		foreach ( $pieces as $i => $piece ) {
			$mark  = Pieces::mark( $piece['clip'] );
			$found = isset( $known[ $mark ] ) ? array_shift( $known[ $mark ] ) : null;
			if ( ! $found ) {
				continue;
			}
			// A sound that is not in the folder yet is still a temporary file.
			$sound = (string) $found['clip']['file'];
			$heard = '' !== $sound && is_file( $sound ) && basename( dirname( $sound ) ) === (string) $old['folder'];
			if ( Pieces::DONE === $found['state'] && is_file( Folder::root() . '/' . $old['folder'] . '/' . $found['video'] ) ) {
				$pieces[ $i ] = array(
					'state'  => Pieces::DONE,
					'video'  => $found['video'],
					'size'   => $found['size'],
					'length' => $found['length'],
					'round'  => $found['round'],
					'clip'   => $found['clip'],
				) + $piece;
			} elseif ( $heard ) {
				$pieces[ $i ] = array(
					'length' => $found['length'],
					'clip'   => array(
						'step'  => Clip::SPOKEN,
						'order' => '',
					) + $found['clip'],
				) + $piece;
			}
		}
		return $pieces;
	}

	/**
	 * Removes all files of a state.
	 *
	 * @param array<string,mixed> $state State, may be empty.
	 */
	private static function tidy( array $state ): void {
		foreach ( $state['pieces'] ?? array() as $piece ) {
			Clip::clean( $piece['clip'] );
		}
		Folder::remove( (string) ( $state['folder'] ?? '' ) );
	}

	/**
	 * An option as stored now.
	 *
	 * @param string $name Name.
	 * @return array<mixed>
	 */
	private static function option( string $name ): array {
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$value = get_option( $name, array() );
		return is_array( $value ) ? $value : array();
	}
}
