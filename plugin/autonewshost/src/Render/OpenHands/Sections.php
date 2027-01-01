<?php
/**
 * A long episode in sections, each rendered in a conversation of its own (#557).
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\OpenHands;

use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderJob;

defined( 'ABSPATH' ) || exit;

/**
 * Cuts a plain episode into contiguous sections and keeps what the renderer needs while they
 * run: which blocks belong to a section, which job renders it and where the joined episode is.
 *
 * Only a plain episode is cut. A reel, an audio job, an episode with videos of its own and a
 * short episode are rendered in one go, as before. The render scripts take no more than MAX
 * sections (anh_render/sections.py); the plugin keeps one conversation per section, see
 * Api\Jobs and OpenHands::MAX_SCENES.
 */
final class Sections {

	/**
	 * Prefix of the id that Renderer::submit() returns for a cut episode.
	 */
	public const MARK = 'sections:';

	/**
	 * Most sections an episode is cut into; the render scripts refuse more (sections.py, MAX_PARTS).
	 */
	public const MAX = 4;

	/**
	 * Fewest blocks of an episode that is worth cutting.
	 */
	public const MIN_BLOCKS = 8;

	/**
	 * Fewest blocks a section should hold; with fewer the sections would be mostly overhead.
	 */
	public const PER_SECTION = 3;

	/**
	 * Option per cut episode: the job, its sections, their jobs and the joined result.
	 */
	private const OPTION = 'anh_ep_ohsections_';

	/**
	 * The sections of a job, in order: first and last block of each, counted from 0.
	 *
	 * An empty list means the episode is rendered in one go.
	 *
	 * @param RenderJob $job Job.
	 * @return array<int,array{first:int,last:int}>
	 */
	public function plan( RenderJob $job ): array {
		if ( Availability::VIDEO !== $job->format ) {
			return array();
		}
		// A reel is upright and short, and its label says so; it is never cut.
		if ( 'reel' === (string) ( $job->disclosure['kind'] ?? '' ) ) {
			return array();
		}
		$count = count( $job->segments );
		if ( $count < self::MIN_BLOCKS ) {
			return array();
		}
		foreach ( $job->segments as $segment ) {
			// The own videos of an episode are cut and placed by one job; sections would not know their place.
			if ( ! empty( $segment['video'] ) ) {
				return array();
			}
		}
		$of = min( self::MAX, intdiv( $count, self::PER_SECTION ) );
		if ( $of < 2 ) {
			return array();
		}
		return self::chunks( $count, $of );
	}

	/**
	 * The blocks of each section, as evenly as possible and without a gap.
	 *
	 * @param int $count Blocks.
	 * @param int $of    Sections.
	 * @return array<int,array{first:int,last:int}>
	 */
	private static function chunks( int $count, int $of ): array {
		$out   = array();
		$first = 0;
		for ( $index = 0; $index < $of; $index++ ) {
			$size   = intdiv( $count, $of ) + ( $index < $count % $of ? 1 : 0 );
			$out[]  = array(
				'first' => $first,
				'last'  => $first + $size - 1,
			);
			$first += $size;
		}
		return $out;
	}

	/**
	 * What the job interface of the newsdesk needs to start a conversation below "Video".
	 *
	 * @param RenderJob $job  Job.
	 * @param int       $part Number of the section, counted from 1.
	 * @param int       $of   Number of sections.
	 * @return array{episode:int,part:int,of:int}
	 */
	public static function scene( RenderJob $job, int $part, int $of ): array {
		return array(
			'episode' => $job->episode_id,
			'part'    => $part,
			'of'      => $of,
		);
	}

	/**
	 * Name of the option that holds the state of one cut episode.
	 *
	 * @param RenderJob $job Job.
	 */
	public static function name( RenderJob $job ): string {
		return self::OPTION . $job->episode_id . '_' . $job->job_id;
	}

	/**
	 * Stores the state of a cut episode.
	 *
	 * @param string              $name  Name.
	 * @param array<string,mixed> $state job, parts, jobs, join, result.
	 */
	public static function store( string $name, array $state ): void {
		update_option( $name, $state, false );
	}

	/**
	 * The state of a cut episode, null when it is not known any more.
	 *
	 * @param string $name Name.
	 * @return array<string,mixed>|null
	 */
	public static function load( string $name ): ?array {
		$state = get_option( $name, null );
		return is_array( $state ) && ! empty( $state['job'] ) && ! empty( $state['parts'] ) ? $state : null;
	}

	/**
	 * Forgets a cut episode.
	 *
	 * @param string $name Name.
	 */
	public static function forget( string $name ): void {
		delete_option( $name );
	}
}
