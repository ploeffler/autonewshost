<?php
/**
 * Rendering in the sandbox of a provider.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Render\Avatar\Voiceover;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\SeveralSpeakers;
use Autonewshost\Render\Core\ShowsVideos;
use Autonewshost\Render\Core\Status;

defined( 'ABSPATH' ) || exit;

/**
 * One renderer per driver, with the id "sandbox-<driver>". The result is the ZIP bundle of
 * the render scripts; the core checks the disclosure in it as for every renderer.
 */
final class Renderer implements SeveralSpeakers, ShowsVideos {

	/**
	 * Start of an id while the avatar service still speaks; the rest is the name of an
	 * option that holds the job and, later, the handle of the sandbox order.
	 */
	private const SPEAKING = 'speaking:';
	private const HELD     = 'anh_sandbox_held_';

	/**
	 * Constructor.
	 *
	 * @param Driver      $driver  Provider.
	 * @param EpisodeTask $tasks   Makes the orders.
	 * @param Sandbox     $sandbox Orders.
	 */
	public function __construct( private readonly Driver $driver, private readonly EpisodeTask $tasks = new EpisodeTask(), private readonly Sandbox $sandbox = new Sandbox() ) {}

	public function id(): string {
		return Limits::CALL . '-' . $this->driver->id();
	}

	public function available(): Availability {
		$available = $this->driver->available();
		if ( $available->ok && ! $this->tasks->ready() ) {
			return new Availability( false, 'The render scripts (folder worker/) are not installed.' );
		}
		return $available;
	}

	public function refuses_videos( array $videos ): string {
		return ''; // The sandbox has ffmpeg.
	}

	public function submit( RenderJob $job ): string {
		$voice = self::voice_of( $job );
		if ( Voiceover::WAITING !== $voice['state'] ) {
			return $this->order( $job, $voice['files'] );
		}
		$name = self::HELD . $job->episode_id . '_' . $job->job_id;
		update_option(
			$name,
			array(
				'job'    => get_object_vars( $job ),
				'remote' => '',
			),
			false
		);
		return self::SPEAKING . $name;
	}

	public function poll( string $remote ): Status {
		if ( str_starts_with( $remote, self::SPEAKING ) && '' === self::handle( $remote ) ) {
			$name = substr( $remote, strlen( self::SPEAKING ) );
			$held = get_option( $name, array() );
			if ( empty( $held['job'] ) ) {
				return new Status( Status::FAILED, 0, 'The order is not known any more.' );
			}
			$job   = new RenderJob( ...$held['job'] );
			$voice = self::voice_of( $job );
			if ( Voiceover::WAITING === $voice['state'] ) {
				return new Status( Status::RUNNING, 1, 'speaking' );
			}
			try {
				$held['remote'] = $this->order( $job, $voice['files'] );
			} catch ( RenderLimit $limit ) {
				return new Status( Status::WAITING, 1, $limit->getMessage() );
			} catch ( RenderException $error ) {
				return new Status( Status::FAILED, 1, $error->getMessage() );
			}
			update_option( $name, $held, false );
		}
		return $this->sandbox->state( self::handle( $remote ) );
	}

	public function fetch( string $remote ): Result {
		return Result::file( $this->sandbox->fetch( self::handle( $remote ) ), 'episode.zip' );
	}

	public function cancel( string $remote ): void {
		$handle = self::handle( $remote );
		if ( str_starts_with( $remote, self::SPEAKING ) ) {
			delete_option( substr( $remote, strlen( self::SPEAKING ) ) );
		}
		$this->sandbox->cancel( $handle );
	}

	/**
	 * The sound of a job from the avatar service.
	 *
	 * @param RenderJob $job Job.
	 * @return array{state:string,reason:string,files:array<int,string>}
	 */
	private static function voice_of( RenderJob $job ): array {
		return ( new Voiceover() )->of( array( 'show_id' => $job->show_id ) + $job->to_array() );
	}

	/**
	 * The handle of the sandbox order behind an id of submit(), empty if there is none yet.
	 *
	 * @param string $remote Result of submit().
	 */
	private static function handle( string $remote ): string {
		return str_starts_with( $remote, self::SPEAKING )
			? (string) ( get_option( substr( $remote, strlen( self::SPEAKING ) ), array() )['remote'] ?? '' )
			: $remote;
	}

	/**
	 * Starts the sandbox order. A template that is out of date gets one step towards being built
	 * anew before it, best effort: the order runs either way, as it did before anything was
	 * prepared, and it never waits for it.
	 *
	 * @param RenderJob         $job    Job.
	 * @param array<int,string> $sounds Sound of the service, may be empty.
	 */
	private function order( RenderJob $job, array $sounds ): string {
		if ( $this->driver instanceof Preparable && 0 === $this->sandbox->open( $this->driver->id() ) ) {
			Prepare::catch_up( $this->driver );
		}
		return $this->sandbox->start( $this->driver, $this->tasks->build( $job, $this->driver->max_result_bytes(), $sounds, $this->id() ) );
	}
}
