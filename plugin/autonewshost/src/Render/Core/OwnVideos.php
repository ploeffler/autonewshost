<?php
/**
 * What all renderers need for the own videos of a job.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

use Autonewshost\Approval\Videos;
use Autonewshost\Render\Local\Composer;
use Autonewshost\Script\OwnVideo;
use Autonewshost\Script\Segment;
use Autonewshost\Show\Template;
use Autonewshost\Video\Library;
use Autonewshost\Video\Subtitles;

defined( 'ABSPATH' ) || exit;

/**
 * A block of a job with an own video has the type "video", no text and the key "video": data().
 * The path of the file is never part of it.
 */
final class OwnVideos {

	/**
	 * Why a video is not in the media: it has no sound for an episode without picture, or this
	 * server cannot read it.
	 */
	public const SILENT    = 'silent';
	public const NO_FFMPEG = 'no_ffmpeg';

	/**
	 * Longest time the title is shown as a subtitle if the video has none of its own.
	 */
	private const TITLE = 5.0;

	/**
	 * The key "video" of a block.
	 *
	 * @param Segment $segment  Block of a script.
	 * @param int     $newsroom Newsroom of the show.
	 * @param string  $language Language of the episode.
	 * @return array{id:int,version:int,title:string,label:string,start:float,end:float,sound:bool,volume:int,fit:string,missing:string,cues:array<int,array{start:float,end:float,text:string}>}
	 *         `label` is shown in the picture; `sound` is false as well if the video has none; `cues` are its subtitles, counted from the start of the excerpt.
	 */
	public static function data( Segment $segment, int $newsroom, string $language ): array {
		$data = $segment->video;
		$file = Library::usable( $data['id'], $newsroom, $data['version'] );
		$file = is_wp_error( $file ) ? array() : $file;
		$cues = array();
		foreach ( empty( $file['subtitles'] ) ? array() : Subtitles::parse( (string) file_get_contents( $file['subtitles']['path'] ) ) as $cue ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
			$start = max( 0.0, $cue['start'] - $data['start'] );
			$end   = min( $data['end'], $cue['end'] ) - $data['start'];
			if ( $end - $start > 0.05 ) {
				$cues[] = array(
					'start' => round( $start, 3 ),
					'end'   => round( $end, 3 ),
					'text'  => trim( (string) preg_replace( '/\s+/u', ' ', $cue['text'] ) ),
				);
			}
		}
		return array(
			'label' => OwnVideo::label( $data['source'], $language ),
			'sound' => $data['sound'] && ! empty( $file['sound'] ),
			'cues'  => $cues,
		) + array_diff_key( $data, array_flip( array( 'seal', 'source' ) ) );
	}

	/**
	 * The stored file of a video.
	 *
	 * @param array<string,mixed> $video   Result of data().
	 * @param int                 $show_id Show.
	 * @return array<string,mixed> Result of Library::usable().
	 * @throws RenderLimit If it is gone since the runner looked.
	 */
	public static function file( array $video, int $show_id ): array {
		$file = Library::usable( (int) $video['id'], (int) ( Template::get( $show_id )['newsroom_id'] ?? 0 ), (int) $video['version'] );
		if ( is_wp_error( $file ) ) {
			throw new RenderLimit( Videos::WAITS . ': ' . $file->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output.
		}
		return $file;
	}

	/**
	 * Length of an excerpt in frames of the episode.
	 *
	 * @param array<string,mixed> $video Result of data().
	 */
	public static function frames( array $video ): int {
		return max( 1, (int) round( OwnVideo::seconds( $video ) * Composer::FPS ) );
	}

	/**
	 * Subtitles while a video runs: its own, or its title for a moment.
	 *
	 * @param array<string,mixed> $video  Result of data().
	 * @param float               $offset When it starts in the episode.
	 * @return array<int,array{start:float,end:float,text:string}>
	 */
	public static function cues( array $video, float $offset ): array {
		$seconds = self::frames( $video ) / Composer::FPS;
		$cues    = $video['cues'] ? $video['cues'] : array(
			array(
				'start' => 0.0,
				'end'   => self::TITLE,
				'text'  => $video['title'],
			),
		);
		return array_map(
			static fn( array $cue ): array => array(
				'start' => $offset + min( $cue['start'], $seconds ),
				'end'   => $offset + min( $cue['end'], $seconds ),
				'text'  => $cue['text'],
			),
			$cues
		);
	}

	/**
	 * What a Result says about a video that is in the media.
	 *
	 * @param int                 $segment Position of the block.
	 * @param array<string,mixed> $video   Result of data().
	 * @param float               $start   When it starts in the episode.
	 * @return array{segment:int,start:float,end:float}
	 */
	public static function shown( int $segment, array $video, float $start ): array {
		return array(
			'segment' => $segment,
			'start'   => round( $start, 3 ),
			'end'     => round( $start + self::frames( $video ) / Composer::FPS, 3 ),
		);
	}

	/**
	 * What a Result says about a video that is not in the media.
	 *
	 * @param int    $segment Position of the block.
	 * @param string $reason  SILENT or NO_FFMPEG.
	 * @return array{segment:int,left_out:string}
	 */
	public static function left_out( int $segment, string $reason ): array {
		return array(
			'segment'  => $segment,
			'left_out' => $reason,
		);
	}

	/**
	 * The statements of a renderer with the right types; one is needed for each video.
	 *
	 * @param mixed     $entries  Entries from shown() or left_out().
	 * @param Segment[] $segments Blocks of the script.
	 * @return array<int,array<string,mixed>>
	 * @throws RenderException If one is missing, so that no video is left out unnoticed.
	 */
	public static function checked( $entries, array $segments ): array {
		$found = array();
		foreach ( is_array( $entries ) ? $entries : array() as $entry ) {
			$at = is_array( $entry ) ? (int) ( $entry['segment'] ?? -1 ) : -1;
			if ( ! isset( $segments[ $at ] ) || ! $segments[ $at ]->is_video() ) {
				continue;
			}
			$left = (string) ( $entry['left_out'] ?? '' );
			if ( '' !== $left ) {
				$found[ $at ] = self::left_out( $at, sanitize_key( $left ) );
			} elseif ( is_numeric( $entry['start'] ?? null ) && is_numeric( $entry['end'] ?? null ) && $entry['end'] > $entry['start'] && $entry['start'] >= 0 ) {
				$found[ $at ] = array(
					'segment' => $at,
					'start'   => round( (float) $entry['start'], 3 ),
					'end'     => round( (float) $entry['end'], 3 ),
				);
			}
		}
		foreach ( $segments as $at => $segment ) {
			if ( $segment->is_video() && ! isset( $found[ $at ] ) ) {
				throw new RenderException( 'The renderer does not say where the own video is.' );
			}
		}
		ksort( $found );
		return array_values( $found );
	}
}
