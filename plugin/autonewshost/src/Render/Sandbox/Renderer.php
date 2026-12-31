<?php
/**
 * Rendering in the sandbox of a provider.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderJob;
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
		return $this->sandbox->start( $this->driver, $this->tasks->build( $job, $this->driver->max_result_bytes() ) );
	}

	public function poll( string $remote ): Status {
		return $this->sandbox->state( $remote );
	}

	public function fetch( string $remote ): Result {
		return Result::file( $this->sandbox->fetch( $remote ), 'episode.zip' );
	}

	public function cancel( string $remote ): void {
		$this->sandbox->cancel( $remote );
	}
}
