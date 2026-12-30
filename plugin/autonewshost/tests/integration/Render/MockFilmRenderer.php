<?php
/**
 * Renderer for tests that shows own videos.
 *
 * @package Autonewshost
 */

use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\ShowsVideos;

require_once __DIR__ . '/MockRenderer.php';

/**
 * Says that each video runs for a second at the second of its block.
 */
class MockFilmRenderer extends MockRenderer implements ShowsVideos {

	/** @var string Reason why no video is in the media. */
	public string $left_out = '';

	/** Positions of the videos in a job. */
	public static function videos( RenderJob $job ): array {
		return array_keys( array_filter( $job->segments, static fn( array $segment ): bool => 'video' === $segment['type'] ) );
	}

	public function refuses_videos( array $videos ): string {
		return '';
	}

	public function fetch( string $remote ): Result {
		$job    = end( $this->jobs );
		$videos = array();
		foreach ( self::videos( $job ) as $at ) {
			$videos[] = array( 'segment' => $at ) + ( '' === $this->left_out ? array(
				'start' => (float) $at,
				'end'   => $at + 1.0,
			) : array( 'left_out' => $this->left_out ) );
		}
		return Result::file( self::wav(), 'episode.wav', self::vtt( $job ), $job->disclosure, videos: $videos );
	}
}
