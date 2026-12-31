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
use Autonewshost\Render\Core\OwnVideos;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Composer;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\Local\Text;
use Autonewshost\Render\Local\Wav;
use Autonewshost\Render\Sandbox\Editor;
use Autonewshost\Render\Sandbox\Proof;
use Autonewshost\Render\Sandbox\Recorder;
use Autonewshost\Render\Sandbox\RemoteHost;
use Autonewshost\Render\Sandbox\Sandbox;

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
 * counts as paid and is never ordered again without a click (class Clips). Up to half of the
 * clips may fail or not pass the check (class Quality): the start picture stands still in their
 * place while the same sound is heard. If more fail, the episode waits for a click, and if
 * nobody comes, the next renderer takes it.
 *
 * An episode with such a substitute keeps its files for some days after it is finished, so that
 * a clip can still be made again; class Remake calls run() then.
 *
 * State, one option per episode: once (approval), remote, driver, show_id, job_id, refused,
 * unplanned (refused before there was a plan; pieces are those of an earlier approval then),
 * missing (what and name of class Missing, if that was the reason), disclosure, title, several, folder, estimated, checked, pieces (class Pieces). When finished:
 * finished (time), and with a substitute until (time), canvas (size of the video), delivered
 * (cuts of the published video), misses and message (of its exchange).
 *
 * This class adds to a piece: values and verdict (class Quality; missing before the check),
 * checks (attempts), frames (pictures of the clip), still ("", "service" or "check": why the
 * start picture replaces it) and picture (copy of it in the folder).
 *
 * Own videos of the script are no pieces: they are free, nobody checks or orders them, and they
 * do not count for progress or price. They are in `inserts`, by number of the block: video
 * (OwnVideos::data()), source (copy in the folder) and cut (what was made of it).
 *
 * Without FFmpeg on this server, the cut runs in a sandbox (class Editor): assemble() orders and
 * follows it, cut() takes and checks the video. `assembly` then holds of (what it was made of),
 * handle and plan. Clips are not checked there; class Measure needs FFmpeg here.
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
	 * Longest run of the sandbox, in seconds.
	 */
	private const ASSEMBLY = 1800;

	/**
	 * How long a failed clip waits for a click if others are finished and there is another way.
	 */
	private const PATIENCE = 3 * HOUR_IN_SECONDS;

	/**
	 * Seconds a scene lies over the beginning of a block, and a report over each side of a cut.
	 */
	private const INSERT = 2.5;
	private const COVER  = 1.2;

	/**
	 * How long the files of an episode with a substitute stay, and an order that is late.
	 */
	public const KEEP  = 7 * DAY_IN_SECONDS;
	private const LATE = DAY_IN_SECONDS;

	/**
	 * Attempts to measure a clip: one may end with the server.
	 */
	private const CHECKS = 2;

	/**
	 * Pictures of a clip for people.
	 */
	private const FRAMES = 4;

	/**
	 * What a new attempt forgets about a clip.
	 */
	private const UNCHECKED = array(
		'values'  => null,
		'verdict' => array(),
		'checks'  => 0,
		'frames'  => array(),
		'still'   => '',
	);

	/**
	 * Option with the finished episodes whose files are still there: id => until when.
	 */
	private const KEPT = AvatarRenderer::PREFIX . 'kept';

	private const CLICKS = AvatarRenderer::PREFIX . 'again_';

	/**
	 * Beginning of the names of own videos in the folder.
	 */
	private const SOURCE = 'source-';

	/**
	 * Notes the calls for the sandbox while it is set; else ffmpeg runs here.
	 *
	 * @var Recorder|null
	 */
	private ?Recorder $recorder = null;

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
	 * Plans the episode of a job. Finished clips of an earlier approval are taken over; if the
	 * episode is refused, they stay for the next plan.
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
			'unplanned'  => false,
			'missing'    => array(),
			'disclosure' => $job->disclosure,
			'title'      => $job->title,
			'breaking'   => $job->breaking,
			'several'    => count( $job->people() ) > 1,
			'folder'     => '' === ( $old['folder'] ?? '' ) ? Folder::name() : $old['folder'],
			'estimated'  => false,
			'checked'    => false,
			'pieces'     => array(),
			'inserts'    => array(),
		);
		try {
			$state['pieces'] = self::reuse( Pieces::of( $job, $driver, $host, $process ), $old, $driver->id() );
		} catch ( RenderException $error ) {
			$state['refused']   = $error->getMessage();
			$state['unplanned'] = true;
			$state['missing']   = $error instanceof Missing ? array(
				'what' => $error->what,
				'name' => $error->name,
			) : array();
			if ( ( $old['driver'] ?? '' ) === $driver->id() && '' !== ( $old['folder'] ?? '' ) && ! empty( $old['pieces'] ) ) {
				$state['pieces'] = $old['pieces'];
			} else {
				$state['folder'] = '';
				self::forget( $job->episode_id );
			}
		}
		if ( '' === $state['refused'] ) {
			$state['inserts'] = self::inserts( $job, $state['folder'] );
		}
		foreach ( $old['pieces'] ?? array() as $piece ) {
			Clip::clean( $piece['clip'] );
		}
		delete_option( self::CLICKS . $job->episode_id );
		self::keep( $job->episode_id, 0 );
		self::store( $state );
		return $state;
	}

	/**
	 * Whether a refused episode may be planned again for the same approval, as the settings may
	 * have changed: nothing was ordered for it, so nothing can be paid twice.
	 *
	 * @param array<string,mixed> $state State.
	 */
	public static function open_again( array $state ): bool {
		if ( '' === ( $state['refused'] ?? '' ) ) {
			return false;
		}
		if ( ! empty( $state['unplanned'] ) ) {
			return true;
		}
		foreach ( $state['pieces'] as $piece ) {
			if ( $piece['paid'] > 0 || Pieces::DONE === $piece['state'] || ! in_array( $piece['clip']['step'], array( Clip::NEW, Clip::SPOKEN ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The own videos of a job. The files are copied at once, as clips may take hours.
	 *
	 * @param RenderJob $job    Job.
	 * @param string    $folder Folder of the clips.
	 * @return array<int,array{video:array<string,mixed>,source:string,cut:string}> By number of the block.
	 * @throws RenderException If a file cannot be copied; RenderLimit if it is gone.
	 */
	private static function inserts( RenderJob $job, string $folder ): array {
		$inserts = array();
		foreach ( $job->segments as $block => $segment ) {
			if ( empty( $segment['video'] ) ) {
				continue;
			}
			$file   = OwnVideos::file( $segment['video'], $job->show_id );
			$source = self::SOURCE . $file['id'] . '-' . $file['version'] . '.' . $file['type'];
			$target = Folder::path( $folder ) . '/' . $source;
			if ( ( ! is_file( $target ) || filesize( $target ) !== filesize( $file['path'] ) ) && ! copy( $file['path'], $target ) ) {
				throw new RenderException( 'An own video cannot be copied.' );
			}
			$inserts[ (int) $block ] = array(
				'video'  => $segment['video'],
				'source' => $source,
				'cut'    => '',
			);
		}
		return $inserts;
	}

	/**
	 * Clips and own videos in the order of the episode.
	 *
	 * @param callable $piece  Gets number and data of a clip.
	 * @param callable $insert Gets number of the block and data of an own video.
	 */
	private function walk( callable $piece, callable $insert ): void {
		$inserts = $this->state['inserts'] ?? array();
		foreach ( $this->state['pieces'] as $i => $data ) {
			foreach ( $inserts as $block => $own ) {
				if ( $block < $data['block'] ) {
					$insert( $block, $own );
					unset( $inserts[ $block ] );
				}
			}
			$piece( $i, $data );
		}
		foreach ( $inserts as $block => $own ) {
			$insert( $block, $own );
		}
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
		$handle = (string) ( self::read( $episode_id )['assembly']['handle'] ?? '' );
		if ( '' !== $handle ) {
			( new Sandbox() )->cancel( $handle );
		}
		self::tidy( self::read( $episode_id ) );
		self::keep( $episode_id, 0 );
		delete_option( AvatarRenderer::PREFIX . $episode_id );
		delete_option( self::CLICKS . $episode_id );
	}

	/**
	 * The episode is finished: the files go, a short record of the clips stays. With a
	 * substitute in it the files stay for some days.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function finish( int $episode_id ): void {
		$state = self::read( $episode_id );
		if ( empty( $state['pieces'] ) ) {
			self::forget( $episode_id );
			return;
		}
		$state['finished'] = time();
		// Another renderer may have made it.
		if ( '' === $state['refused'] && array_filter( array_column( $state['pieces'], 'still' ) ) ) {
			$state['until']     = time() + self::KEEP;
			$state['canvas']    = self::size( $state );
			$state['delivered'] = self::cuts( $state );
			self::store( $state );
			self::keep( $episode_id, $state['until'] );
			// The excerpts of own videos stay for a new cut, the whole files are not needed for it.
			foreach ( array( 'media.mp4', 'audio.wav', ...array_unique( array_column( $state['inserts'] ?? array(), 'source' ) ) ) as $file ) {
				$path = Folder::root() . '/' . $state['folder'] . '/' . $file;
				if ( is_file( $path ) ) {
					wp_delete_file( $path );
				}
			}
			return;
		}
		self::close( $state );
	}

	/**
	 * Removes the files of a finished episode; the record stays.
	 *
	 * @param array<string,mixed> $state State.
	 */
	public static function close( array $state ): void {
		$episode_id = (int) $state['remote'];
		self::tidy( $state );
		self::keep( $episode_id, 0 );
		delete_option( self::CLICKS . $episode_id );
		foreach ( $state['pieces'] as $i => $piece ) {
			$state['pieces'][ $i ]['clip']     = array_intersect_key( $piece['clip'], array_flip( array( 'step', 'sentences' ) ) );
			$state['pieces'][ $i ]['pictures'] = array();
			$state['pieces'][ $i ]['frames']   = array();
		}
		$state['folder'] = '';
		unset( $state['until'] );
		self::store( $state );
	}

	/**
	 * Finished episodes whose files are still there.
	 *
	 * @return array<int,int> Episode => until when.
	 */
	public static function kept(): array {
		return self::option( self::KEPT );
	}

	/**
	 * Notes how long the files of an episode stay.
	 *
	 * @param int $episode_id Episode.
	 * @param int $until      Time, 0 if they are gone.
	 */
	private static function keep( int $episode_id, int $until ): void {
		$kept = self::kept();
		if ( ( $kept[ $episode_id ] ?? 0 ) !== $until ) {
			$kept[ $episode_id ] = $until;
			update_option( self::KEPT, array_filter( $kept ), false );
		}
	}

	/**
	 * What the video of an episode is made of.
	 *
	 * @param array<string,mixed> $state State.
	 */
	private static function cuts( array $state ): string {
		return md5( implode( '|', array_column( $state['pieces'], 'cut' ) ) );
	}

	/**
	 * Whether the video would be another one than the published one now.
	 */
	public function changed(): bool {
		return self::cuts( $this->state ) !== $this->state['delivered'];
	}

	/**
	 * Notes that the new video is published, or that this will not work.
	 *
	 * @param string $problem Why, empty if it is published.
	 */
	public function delivered( string $problem = '' ): void {
		if ( '' === $problem ) {
			$this->drop_assembly();
		}
		$this->state['misses']  = '' === $problem ? 0 : ( $this->state['misses'] ?? 0 ) + 1;
		$this->state['message'] = $this->mask( $problem );
		if ( '' === $problem || $this->state['misses'] >= self::TRIES ) {
			$this->state['delivered'] = self::cuts( $this->state );
		}
		$this->save();
	}

	/**
	 * Notes why a clip of a finished episode has to wait.
	 *
	 * @param string $message Reason, empty if it does not.
	 */
	public function note( string $message ): void {
		if ( ( $this->state['message'] ?? '' ) !== $message ) {
			$this->state['message'] = $message;
			$this->save();
		}
	}

	/**
	 * Looks after the files of a finished episode: gives up what is on order for too long, and
	 * removes them when their time is over or no substitute is left.
	 *
	 * @return bool Whether there is something to do for run().
	 */
	public function look_after(): bool {
		$open = $this->open_ones() || self::clicks( (int) $this->state['remote'] );
		$over = time() - (int) $this->state['until'];
		if ( $open && $over > ( $this->in_flight() ? self::LATE : 0 ) ) {
			$this->abandon( 'The time to make this clip again is over.' );
			$open = false;
		}
		if ( $open || ( $this->changed() && $over <= self::LATE ) ) {
			return true;
		}
		if ( $over > 0 || ! array_filter( array_column( $this->state['pieces'], 'still' ) ) ) {
			self::close( $this->state );
		}
		return false;
	}

	/**
	 * Stops what is on order for a finished episode; the substitutes stay.
	 *
	 * @param string $reason Why.
	 */
	public function abandon( string $reason ): void {
		delete_option( self::CLICKS . (int) $this->state['remote'] );
		foreach ( $this->open_ones() as $i ) {
			$clip = $this->state['pieces'][ $i ]['clip'];
			$this->fail( $i, $reason );
			if ( Clip::FILMING === $clip['step'] ) {
				$this->clip( $i )->cancel( $clip );
			}
		}
		$this->substitute();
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
		$clip   = $this->again_as( $piece );
		$price  = $this->clip( $number )->price( $clip, $spoken ? $piece['clip']['seconds'] : max( $piece['length'], Pieces::estimate( $piece['clip'] ) ) );
		return $price['video'] + ( $spoken || $this->speaks_here( $piece ) ? 0 : $price['sound'] );
	}

	/**
	 * How a clip is made if it is ordered now. A clip with two presenters that was made and is
	 * ordered again may have moved the wrong mouth, so it is made in two halves, see class Pair.
	 *
	 * @param array<string,mixed> $piece Piece.
	 * @return array<string,mixed> Its clip.
	 */
	private function again_as( array $piece ): array {
		$split = ! empty( $piece['clip']['turns'] ) && Pieces::DONE === $piece['state'];
		return $split ? array( 'split' => true ) + $piece['clip'] : $piece['clip'];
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
		$end     = microtime( true ) + self::BUDGET;
		$limit   = '';
		$checked = true;
		try {
			$this->take_clicks();
			$this->collect();
			$checked = $this->inspect( $end );
			$this->substitute();
			if ( $this->speak( $end ) ) {
				$this->film( $end );
			}
		} catch ( RenderLimit $error ) {
			$limit = $this->mask( $error->getMessage() );
		} catch ( RenderException $error ) {
			if ( empty( $this->state['finished'] ) ) {
				return $this->refuse( $error->getMessage() );
			}
			$this->abandon( $error->getMessage() );
		}
		$this->substitute();
		$failed = $this->failures();
		if ( $this->in_flight() || ! $checked ) {
			return new Status( Status::RUNNING, $this->progress(), 'clips' );
		}
		if ( $failed ) {
			return $this->stuck( $failed );
		}
		if ( '' !== $limit ) {
			return new Status( Status::WAITING, $this->progress(), $limit );
		}
		if ( $this->open_ones() ) {
			return new Status( Status::RUNNING, $this->progress(), 'clips' );
		}
		// The sandbox does all of the cut in one go, see assemble().
		if ( $this->sandbox() ) {
			return new Status( Status::DONE, 100 );
		}
		try {
			return $this->prepare( $end ) ? new Status( Status::DONE, 100 ) : new Status( Status::RUNNING, $this->progress(), 'cut' );
		} catch ( RenderException $error ) {
			return new Status( Status::FAILED, 0, $this->mask( $error->getMessage() ) );
		}
	}

	/**
	 * With all clips there: orders the cut in the sandbox and tells how far it is. With FFmpeg
	 * on this server there is nothing to do, cut() makes the video at once.
	 *
	 * @return Status DONE when cut() can be called.
	 */
	public function assemble(): Status {
		$driver   = $this->sandbox();
		$assembly = $this->state['assembly'] ?? array();
		if ( ! $driver ) {
			return new Status( Status::DONE, 100 );
		}
		if ( $assembly && $assembly['of'] !== $this->made_of() ) {
			( new Sandbox() )->cancel( $assembly['handle'] );
			$assembly = array();
		}
		if ( $assembly ) {
			$status = ( new Sandbox() )->state( $assembly['handle'] );
			if ( Status::FAILED === $status->state ) {
				// The next attempt orders the cut again, never a clip.
				$this->drop_assembly();
				return new Status( Status::FAILED, 0, $this->mask( $status->message ) );
			}
			return Status::DONE === $status->state ? $status : new Status( Status::RUNNING, 90, 'cut' );
		}
		try {
			$this->recorder = new Recorder();
			$this->join();
			$order = Editor::start( $driver, $this->recorder, 'media.mp4', (int) $this->state['show_id'], (int) $this->state['remote'], (int) $this->state['job_id'], self::ASSEMBLY, 'episode' );
		} catch ( RenderLimit $limit ) {
			return new Status( Status::WAITING, 90, $this->mask( $limit->getMessage() ) );
		} catch ( RenderException $error ) {
			return new Status( Status::FAILED, 0, $this->mask( $error->getMessage() ) );
		} finally {
			$this->recorder = null;
		}
		$this->state['assembly'] = $order + array( 'of' => $this->made_of() );
		$this->save();
		return new Status( Status::RUNNING, 90, 'cut' );
	}

	/**
	 * Joins the finished clips.
	 *
	 * @return array{0:string,1:string,2:array<int,array<string,mixed>>} Path of the video, which the caller moves away, WebVTT, and where the own videos are.
	 * @throws RenderException If a clip is missing or ffmpeg fails.
	 */
	public function cut(): array {
		foreach ( $this->state['pieces'] as $piece ) {
			if ( Pieces::DONE !== $piece['state'] && empty( $piece['still'] ) ) {
				throw new RenderException( 'Not all clips are finished.' );
			}
		}
		if ( $this->sandbox() ) {
			$this->take_assembly();
		} else {
			$this->join();
		}
		return array( $this->dir() . '/media.mp4', ...$this->subtitles() );
	}

	/**
	 * Puts the video of the sandbox into the folder, if it carries the disclosure.
	 *
	 * @throws RenderException If there is none that does.
	 */
	private function take_assembly(): void {
		$assembly = $this->state['assembly'] ?? array();
		if ( ! $assembly || $assembly['of'] !== $this->made_of() ) {
			throw new RenderException( 'The cut in the sandbox is not there.' );
		}
		$zip        = ( new Sandbox() )->fetch( $assembly['handle'] );
		$disclosure = (array) $this->state['disclosure'];
		try {
			Proof::video( $zip, $assembly['plan'], (string) ( $disclosure['overlay'] ?? '' ), (string) ( $disclosure['description'] ?? '' ), $this->dir() . '/media.mp4' );
		} catch ( RenderException $error ) {
			$this->drop_assembly();
			throw $error;
		} finally {
			wp_delete_file( $zip );
		}
	}

	/**
	 * Cuts the video, or notes the calls for it in the recorder.
	 *
	 * @throws RenderException If ffmpeg fails.
	 */
	private function join(): void {
		$this->prepare( INF );
		$dir    = $this->dir();
		$voices = array();
		$parts  = array();
		$this->walk(
			static function ( int $i ) use ( $dir, &$voices, &$parts ): void {
				$voices[] = $dir . '/voice-' . $i . '.wav';
				$parts[]  = 'part-' . $i . '.mp4';
			},
			static function ( int $block ) use ( $dir, &$voices, &$parts ): void {
				$voices[] = $dir . '/own-' . $block . '.wav';
				$parts[]  = 'own-' . $block . '.mp4';
			}
		);

		$disclosure = (array) $this->state['disclosure'];
		if ( '' !== $this->breaking() ) {
			$size = $this->state['canvas'] ?? self::size( $this->state );
			$this->composer()->opener( $dir, 'opener.mp4', $size, $this->breaking(), (string) $this->state['title'], (string) ( $disclosure['overlay'] ?? '' ), false, 300 );
			$this->composer()->silence( $dir, 'opener.wav', 300 );
			array_unshift( $parts, 'opener.mp4' );
			array_unshift( $voices, $dir . '/opener.wav' );
		}
		if ( $this->recorder ) {
			$this->composer()->sounds( $dir, array_map( 'basename', $voices ), 'audio.wav', 600 );
		} else {
			Wav::join( $voices, $dir . '/audio.wav', 0.0 );
		}
		$this->composer()->cut(
			$dir,
			$parts,
			'audio.wav',
			array_map( 'strval', (array) ( $disclosure['metadata'] ?? array() ) ) + array(
				'title'   => (string) $this->state['title'],
				'comment' => (string) ( $disclosure['description'] ?? '' ),
			),
			600
		);
	}

	/**
	 * Stops everything at the service. Finished clips stay.
	 */
	public function cancel(): void {
		$reason = 'The order was cancelled.';
		$this->drop_assembly();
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
			if ( ! $piece || Pieces::OPEN === $piece['state'] || $round !== $piece['round'] || $this->price( $i ) > $agreed
				|| ( ! empty( $this->state['finished'] ) && empty( $piece['still'] ) ) ) {
				continue;
			}
			$piece['clip']           = $this->again_as( $piece );
			$piece['clip']['orders'] = array();
			$piece['clip']['step']   = $this->has_sound( $piece ) ? Clip::SPOKEN : Clip::NEW;
			$piece['clip']['order']  = '';
			// Somebody may have replaced the start picture meanwhile; the clip belongs to the old one.
			if ( ! is_file( $piece['clip']['picture'] ) && ! empty( $piece['picture'] ) && is_file( $this->dir() . '/' . $piece['picture'] ) ) {
				$piece['clip']['picture'] = $this->dir() . '/' . $piece['picture'];
			}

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
			) + self::UNCHECKED + $piece;
			array_map( array( $this, 'remove' ), array( $piece['video'], ...( $piece['frames'] ?? array() ) ) );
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
			$this->clip( $i )->fetch( $piece['clip'], $path );
			clearstatcache( true, $path );
			if ( ! is_file( $path ) || filesize( $path ) < 1 || filesize( $path ) > Media::max_bytes() ) {
				throw new RenderException( 'The video of the avatar service is missing or too large.' );
			}
			$size = $this->sandbox() ? self::dimensions( $path ) : $this->composer()->size( $this->dir(), $name, 60 );
		} catch ( Refused $refused ) {
			$this->remove( $name );
			throw new RenderException( $refused->getMessage() . ' ' . Refused::cost() );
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
			) + self::UNCHECKED
		);
	}

	/**
	 * Size of a video from its header, without FFmpeg. Fails if the file is no video.
	 *
	 * @param string $path MP4.
	 * @return array{0:int,1:int}
	 * @throws RenderException If it has no picture.
	 */
	private static function dimensions( string $path ): array {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$data = wp_read_video_metadata( $path );
		$size = array( (int) ( $data['width'] ?? 0 ), (int) ( $data['height'] ?? 0 ) );
		if ( ! $size[0] || ! $size[1] ) {
			throw new RenderException( 'The clip has no picture.' );
		}
		return $size;
	}

	/**
	 * Checks the clips that have arrived.
	 *
	 * @param float $end When to stop starting new work.
	 * @return bool Whether all are checked.
	 */
	private function inspect( float $end ): bool {
		$measure = new Measure( $this->host, $this->process );
		foreach ( $this->state['pieces'] as $i => $piece ) {
			if ( Pieces::DONE !== $piece['state'] || isset( $piece['values'] ) ) {
				continue;
			}
			if ( microtime( true ) > $end ) {
				return false;
			}
			$checks = $piece['checks'] ?? 0;
			$values = array();
			$frames = array();
			if ( $checks < self::CHECKS ) {
				$this->change( $i, array( 'checks' => $checks + 1 ) );
				try {
					$dir    = $this->dir();
					$sound  = $this->has_sound( $piece ) ? $piece['clip']['file'] : '';
					$start  = (string) $piece['clip']['picture'];
					$frames = $measure->frames( $dir, $piece['video'], $piece['length'], 'frame-' . $i . '-' . $piece['round'], self::FRAMES );
					$values = $measure->clip( $dir, $piece['video'], $piece['size'], $piece['length'], $sound, $start, Looks::mouth_in( (int) $piece['person'], $start ) );
				} catch ( \Throwable $error ) {
					$values = array(); // Not measured is not failed.
				}
			}
			$this->change(
				$i,
				array(
					'values'  => $values,
					'verdict' => Quality::judge( $values ),
					'frames'  => $frames,
				)
			);
			if ( $this->rejected( $i ) ) {
				$this->change( $i, array( 'failed_at' => time() ) );
			}
		}
		return true;
	}

	/**
	 * Whether a clip was made but has not passed the check.
	 *
	 * @param int $i Clip.
	 */
	private function rejected( int $i ): bool {
		$piece = $this->state['pieces'][ $i ];
		return Pieces::DONE === $piece['state'] && Quality::failed( $piece['verdict'] ?? array() );
	}

	/**
	 * Decides which clips the start picture stands in for: those that have failed or have not
	 * passed the check, unless they are more than half. Until the episode is finished they are
	 * judged by the limits as they are now.
	 */
	private function substitute(): void {
		$finished = ! empty( $this->state['finished'] );
		$out      = array();
		foreach ( $this->state['pieces'] as $i => $piece ) {
			if ( ! $finished && isset( $piece['values'] ) ) {
				$verdict = Quality::judge( $piece['values'] );
				if ( $verdict !== $piece['verdict'] ) {
					$this->change( $i, array( 'verdict' => $verdict ) );
				}
			}
			if ( Pieces::FAILED === $piece['state'] ) {
				$out[ $i ] = 'service';
			} elseif ( $this->rejected( $i ) ) {
				$out[ $i ] = 'check';
			}
		}
		$few = $finished || 2 * count( $out ) <= count( $this->state['pieces'] );
		foreach ( $this->state['pieces'] as $i => $piece ) {
			$still = $few && isset( $out[ $i ] ) && $this->has_sound( $piece ) && $this->take_picture( $i ) ? $out[ $i ] : '';
			if ( ( $piece['still'] ?? '' ) !== $still ) {
				$this->change( $i, array( 'still' => $still ) );
			}
		}
	}

	/**
	 * Copies the start picture of a clip into the folder, as it may be deleted.
	 *
	 * @param int $i Clip.
	 * @return bool Whether it is there.
	 */
	private function take_picture( int $i ): bool {
		$piece = $this->state['pieces'][ $i ];
		$name  = $piece['picture'] ?? '';
		$from  = (string) $piece['clip']['picture'];
		if ( '' !== $name && is_file( $this->dir() . '/' . $name ) ) {
			return true;
		}
		$name = 'still-' . $i . '.' . strtolower( pathinfo( $from, PATHINFO_EXTENSION ) );
		if ( ! is_file( $from ) || ! copy( $from, $this->dir() . '/' . $name ) ) {
			return false;
		}
		$this->change( $i, array( 'picture' => $name ) );
		return true;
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
			// A clip of two is split between the voices, which keeps what is spoken.
			$halves = $clip['times'] ? Pieces::halve( $piece ) : null;
			if ( ! $halves ) {
				throw new RenderException( sprintf( 'The text takes %d seconds, %s gets at most %d.', (int) ceil( $clip['seconds'] ), $model['label'], $model['max_seconds'] ) );
			}
			// The sounds of the single voices go on in the halves.
			Clip::clean( array( 'file' => $clip['file'] ) );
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
			// No video is paid that could not get its disclosure.
			$driver = $this->sandbox();
			if ( $driver ) {
				Editor::check( $driver, (int) $this->state['show_id'], (int) $this->state['remote'] );
			}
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
			$this->stop_half( $i );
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
			$this->stop_half( $i );
		}
	}

	/**
	 * Stops the one half of a split clip that is on order if the other one cannot be made.
	 *
	 * @param int $i Clip.
	 */
	private function stop_half( int $i ): void {
		$clip = $this->state['pieces'][ $i ]['clip'];
		if ( ! empty( $clip['split'] ) && ! empty( $clip['orders'] ) ) {
			$this->clip( $i )->cancel( array( 'step' => Clip::FILMING ) + $clip );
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
		$message = sprintf( 'Clip %d: %s', $first + 1, $this->rejected( $first ) ? 'The clip has not passed the check.' : $this->state['pieces'][ $first ]['error'] );
		$since   = max( array_map( fn( int $i ): int => $this->state['pieces'][ $i ]['failed_at'], $failed ) );
		if ( ( ! $this->finished_one() || time() - $since > self::PATIENCE ) && AvatarRenderer::another( (int) $this->state['remote'], (bool) $this->state['several'] ) ) {
			return $this->refuse( $message );
		}
		return new Status( Status::WAITING, $this->progress(), $message );
	}

	/**
	 * Words of the insert and the opener for breaking news, else empty.
	 */
	private function breaking(): string {
		return (string) ( $this->state['breaking'] ?? '' );
	}

	/**
	 * Brings all clips to the same size, speed and loudness. What is made is kept.
	 *
	 * @param float $end When to stop starting new work.
	 * @return bool Whether all are ready.
	 * @throws RenderException If ffmpeg fails.
	 */
	private function prepare( float $end ): bool {
		$size   = $this->state['canvas'] ?? self::size( $this->state );
		$time   = 0.0;
		$pieces = $this->state['pieces'];
		foreach ( $pieces as $i => $piece ) {
			$from   = (int) round( $time * Composer::FPS );
			$time  += $piece['length'];
			$frames = max( 1, (int) round( $time * Composer::FPS ) - $from );
			$video  = empty( $piece['still'] ) ? $piece['video'] : $piece['picture'];
			$cut    = $video . ':' . $size[0] . 'x' . $size[1] . ':' . $frames . ( '' === $this->breaking() ? '' : ':' . $this->breaking() );
			$dir    = $this->dir();
			if ( $cut === $piece['cut'] && is_file( $dir . '/part-' . $i . '.mp4' ) && is_file( $dir . '/voice-' . $i . '.wav' ) ) {
				continue;
			}
			if ( microtime( true ) > $end ) {
				return false;
			}
			if ( ! is_file( $dir . '/' . $video ) ) {
				$this->fail( $i, 'The clip is gone.' );
				return false;
			}
			$make = fn( array $pictures ) => $this->composer()->part(
				$dir,
				$video,
				'part-' . $i . '.mp4',
				$size,
				$frames,
				(string) ( $this->state['disclosure']['overlay'] ?? '' ),
				// As worker/anh_render/disclosure.py names a presenter, in the language of the disclosure.
				// With two in the picture the left one is named first.
				implode( ' · ', array_map( fn( string $name ): string => sprintf( 'de' === ( $this->state['disclosure']['language'] ?? '' ) ? '%s (virtuell)' : '%s (virtual)', $name ), array_filter( $piece['names'] ?? array( $piece['name'] ) ) ) ),
				$pictures,
				900,
				$this->breaking()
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
		foreach ( $this->state['inserts'] ?? array() as $block => $own ) {
			$cut  = $own['source'] . ':' . $size[0] . 'x' . $size[1];
			$dir  = $this->dir();
			$name = 'own-' . $block;
			if ( $cut === $own['cut'] && is_file( $dir . '/' . $name . '.mp4' ) && is_file( $dir . '/' . $name . '.wav' ) ) {
				continue;
			}
			if ( microtime( true ) > $end ) {
				return false;
			}
			$this->composer()->excerpt( $dir, $dir . '/' . $own['source'], $own['video'], $name, $size, (string) ( $this->state['disclosure']['overlay'] ?? '' ), 1, null, 900 );
			$this->state['inserts'][ $block ]['cut'] = $cut;
			$this->save();
		}
		return true;
	}

	/**
	 * Size of the episode: that of the largest landscape clip, else of the largest one.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array{0:int,1:int}
	 */
	private static function size( array $state ): array {
		$best  = array( 0, 0 );
		$shown = array_filter( $state['pieces'], static fn( array $piece ): bool => empty( $piece['still'] ) );
		foreach ( array_filter( array_column( $shown, 'size' ) ) as $size ) {
			$wide = $size[0] >= $size[1];
			$held = $best[0] >= $best[1];
			if ( ! $best[0] || ( $wide && ! $held ) || ( $wide === $held && $size[0] * $size[1] > $best[0] * $best[1] ) ) {
				$best = $size;
			}
		}
		// Small clips are scaled up, the longer side never beyond 1920.
		$up    = max( 1, Composer::SHORTER_SIDE / max( 1, min( $best ) ) );
		$scale = min( $up, 1920 / max( 1, ...$best ) );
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
	 *
	 * @return array{0:string,1:array<int,array<string,mixed>>} WebVTT, and where the own videos are.
	 */
	private function subtitles(): array {
		$spoken = array();
		$start  = '' === $this->breaking() ? 0.0 : Composer::OPENER_SECONDS;
		$last   = null;
		$videos = array();
		$this->walk(
			function ( int $i, array $piece ) use ( &$spoken, &$start, &$last ): void {
				$clip  = $piece['clip'];
				$times = $clip['times'] ? $clip['times'] : self::share( $clip['sentences'], $piece['length'] );
				$turns = Pair::speakers( $clip );
				foreach ( $clip['sentences'] as $number => $sentence ) {
					$who      = $turns[ $number ] ?? $piece;
					$speaker  = $this->state['several'] && $who['person'] !== $last ? $who['name'] . ': ' : '';
					$last     = $who['person'];
					$spoken[] = array(
						'start' => $start + $times[ $number ]['start'],
						'end'   => $start + $times[ $number ]['end'],
						'text'  => $speaker . $sentence,
					);
				}
				$start += $piece['length'];
			},
			static function ( int $block, array $own ) use ( &$spoken, &$start, &$last, &$videos ): void {
				array_push( $spoken, ...OwnVideos::cues( $own['video'], $start ) );
				$videos[] = OwnVideos::shown( $block, $own['video'], $start );
				$start   += OwnVideos::frames( $own['video'] ) / Composer::FPS;
				$last     = null;
			}
		);
		return array( Text::vtt( $spoken ), $videos );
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
		$clip  = $this->state['pieces'][ $i ]['clip'];
		$price = Config::price( (string) $clip['model'], (string) ( $clip['size'] ?? '' ) );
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
				if ( $cost < 0 ) {
					Limits::release( -$cost, $show );
					$this->change( $i, array( 'paid' => max( 0, $this->state['pieces'][ $i ]['paid'] + $cost ) ) );
					return;
				}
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
				if ( ! empty( $clip['piper'] ) ) {
					Voiceover::note( (int) $this->state['remote'], (string) $clip['piper'] );
				}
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
	 * Clips that are neither made nor given up.
	 *
	 * @return int[]
	 */
	private function open_ones(): array {
		return array_keys( array_column( $this->state['pieces'], 'state' ), Pieces::OPEN, true );
	}

	/**
	 * Clips that have failed or not passed the check and have no substitute.
	 *
	 * @return int[]
	 */
	private function failures(): array {
		return array_values(
			array_filter(
				array_keys( $this->state['pieces'] ),
				fn( int $i ): bool => empty( $this->state['pieces'][ $i ]['still'] ) && ( Pieces::FAILED === $this->state['pieces'][ $i ]['state'] || $this->rejected( $i ) )
			)
		);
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
	public function in_flight(): int {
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
			$done += Pieces::DONE === $piece['state'] || ! empty( $piece['still'] ) ? ( '' === $piece['cut'] ? 0.9 : 1.0 ) : ( $parts[ $piece['clip']['step'] ] ?? 0.0 );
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
		return $this->recorder ? new Composer( new RemoteHost(), $this->recorder ) : new Composer( $this->host, $this->process );
	}

	/**
	 * The sandbox provider that does the cut, null if it is done here or nobody can.
	 */
	private function sandbox(): ?\Autonewshost\Render\Sandbox\Driver {
		return Editor::driver( $this->host );
	}

	/**
	 * What the video of the sandbox is made of, to tell whether it is still the right one.
	 */
	private function made_of(): string {
		$parts = array_map(
			static fn( array $piece ): array => array( $piece['video'], $piece['still'] ?? '', $piece['picture'] ?? '', $piece['length'] ),
			$this->state['pieces']
		);
		return md5( (string) wp_json_encode( array( $parts, array_column( $this->state['inserts'] ?? array(), 'source' ) ) ) );
	}

	/**
	 * Forgets the order of the cut and removes it at the provider.
	 */
	private function drop_assembly(): void {
		if ( ! empty( $this->state['assembly'] ) ) {
			( new Sandbox() )->cancel( $this->state['assembly']['handle'] );
			unset( $this->state['assembly'] );
			$this->save();
		}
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
		if ( ( $old['driver'] ?? '' ) !== $driver || '' === ( $old['folder'] ?? '' ) ) {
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
			if ( ! empty( $found['still'] ) && $heard ) {
				// Known to be no good, so it is not ordered again without a click.
				$pieces[ $i ] = array_intersect_key( $piece, array_flip( array( 'block', 'type', 'event_id', 'person', 'name', 'pictures', 'paid', 'cut' ) ) ) + $found;
			} elseif ( Pieces::DONE === $found['state'] && is_file( Folder::root() . '/' . $old['folder'] . '/' . $found['video'] ) ) {
				$pieces[ $i ] = array(
					'state'     => Pieces::DONE,
					'video'     => $found['video'],
					'size'      => $found['size'],
					'length'    => $found['length'],
					'round'     => $found['round'],
					'clip'      => $found['clip'],
					'failed_at' => time(), // Only counts if it has not passed the check.
				) + array_intersect_key( $found, self::UNCHECKED ) + $piece;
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
