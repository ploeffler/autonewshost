<?php
/**
 * Clips with two presenters in one picture.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Approval\Episode;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\Local\Wav;
use Autonewshost\Show\Formats;
use Autonewshost\Show\Template;
use Autonewshost\Show\Together;
use Autonewshost\Startbild\Pictures;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- own files.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; AvatarRenderer masks and stores the text.

/**
 * A block in which both are shown (Show\Together::shown()) and for which their picture exists
 * gets that picture and a piece with "turns": one for each voice. The turns are spoken one after
 * the other into one sound, and the model gets the picture with both and that sound.
 *
 * Nobody measures whether the model moved the right mouth. So a clip somebody orders again after
 * it was made is made the other way ("split"): one video for each half of the picture, each with
 * the sound of the others silenced, put side by side here. That costs two videos.
 *
 * The lower staff id stands on the left, as in Startbild\Needs::pair_key().
 */
final class Pair {

	/**
	 * Sample rate of a joined sound if the voices differ.
	 */
	private const RATE = 24000;

	/**
	 * Which blocks of a job show both presenters.
	 *
	 * @param RenderJob $job Job.
	 * @param int[]     $ids Staff ids by place.
	 * @return array<int,int> By number of the block: the picture with both.
	 */
	public static function blocks( RenderJob $job, array $ids ): array {
		$show    = $job->show_id && $job->episode_id ? Template::get( $job->show_id ) : null;
		$format  = $show ? ( Formats::load()[ $show['format'] ?? '' ] ?? null ) : null;
		$episode = $format && Together::applies( $show, $format, count( $ids ) ) ? Episode::load( $job->episode_id ) : null;
		$script  = $episode?->script;
		if ( ! $script || min( $ids ) <= 0 || $ids[0] === $ids[1] ) {
			return array();
		}
		$found = array();
		foreach ( $job->segments as $block => $segment ) {
			$said = $script->segments[ $block ] ?? null;
			if ( ! empty( $segment['video'] ) || ! $said || ( $segment['type'] ?? '' ) !== $said->type ) {
				continue;
			}
			$picture = 'screen' === ( $segment['scene'] ?? '' ) && 'story' === $said->type;
			if ( ! Together::shown( $said, (string) $show['together'], $picture ) ) {
				continue;
			}
			$image = Pictures::pair_image( $job->show_id, min( $ids ), max( $ids ), (string) ( $segment['scene'] ?? '' ) );
			if ( $image ) {
				$found[ (int) $block ] = $image;
			}
		}
		return $found;
	}

	/**
	 * Joins neighbouring blocks that show the same picture, as long as the model takes the text.
	 *
	 * @param array<int,array<string,mixed>> $pieces Pieces.
	 * @param int                            $limit  Characters one clip takes.
	 * @return array<int,array<string,mixed>>
	 */
	public static function merge( array $pieces, int $limit ): array {
		$found = array();
		$last  = -2;
		foreach ( $pieces as $piece ) {
			$i      = count( $found ) - 1;
			$before = $found[ $i ] ?? null;
			if ( $before && ! empty( $piece['clip']['turns'] ) && ! empty( $before['clip']['turns'] )
				&& $piece['block'] === $last + 1 && $piece['type'] === $before['type'] && $piece['event_id'] === $before['event_id']
				&& empty( $piece['pictures']['insert'] ) && $piece['clip']['attachment'] === $before['clip']['attachment']
				&& mb_strlen( implode( ' ', array_merge( $before['clip']['sentences'], $piece['clip']['sentences'] ) ) ) <= $limit ) {
				$turns               = array_merge( $before['clip']['turns'], $piece['clip']['turns'] );
				$found[ $i ]['clip'] = self::clip( $before['clip'], $turns );
				$last                = $piece['block'];
				continue;
			}
			$found[] = $piece;
			$last    = $piece['block'];
		}
		return $found;
	}

	/**
	 * The fields of a clip that follow from its turns.
	 *
	 * @param array<string,mixed>            $clip  Clip.
	 * @param array<int,array<string,mixed>> $turns Turns; each is a clip itself, with "side" and "person".
	 * @return array<string,mixed>
	 */
	public static function clip( array $clip, array $turns ): array {
		$clip['turns']     = $turns;
		$clip['sentences'] = array_merge( ...array_column( $turns, 'sentences' ) );
		// This server speaks the clip for free only if it speaks every turn.
		$clip['local'] = ! in_array( false, array_column( $turns, 'local' ), true );
		return $clip;
	}

	/**
	 * Who says each sentence.
	 *
	 * @param array<string,mixed> $clip Clip.
	 * @return array<int,array{person:int,name:string}> Empty for a clip of one person.
	 */
	public static function speakers( array $clip ): array {
		$found = array();
		foreach ( $clip['turns'] ?? array() as $turn ) {
			foreach ( $turn['sentences'] as $sentence ) {
				$found[] = array(
					'person' => (int) $turn['person'],
					'name'   => (string) $turn['presenter'],
				);
			}
		}
		return $found;
	}

	/**
	 * Puts the spoken turns into one sound.
	 *
	 * @param array<string,mixed> $clip    Clip whose turns all have their sound.
	 * @param string              $target  WAV to write.
	 * @param Host                $host    Programs.
	 * @param Process             $process Starts programs.
	 * @return array{times:array<int,array{start:float,end:float}>,spans:array<int,array{side:int,start:float,end:float}>,seconds:float}
	 * @throws RenderException If that fails.
	 */
	public static function join( array $clip, string $target, Host $host, Process $process ): array {
		$files  = array_column( $clip['turns'], 'file' );
		$shapes = array();
		foreach ( $files as $file ) {
			$info     = Wav::info( $file );
			$shapes[] = $info['rate'] . 'x' . $info['channels'];
		}
		$made = array();
		try {
			if ( count( array_unique( $shapes ) ) > 1 ) {
				foreach ( $files as $i => $file ) {
					$made[ $i ]  = $target . '.' . $i . '.wav';
					$files[ $i ] = $made[ $i ];
					$process->run( array( $host->ffmpeg(), '-y', '-nostdin', '-loglevel', 'error', '-protocol_whitelist', 'file,pipe', '-f', 'wav', '-i', $clip['turns'][ $i ]['file'], '-ac', '1', '-ar', (string) self::RATE, '-c:a', 'pcm_s16le', $made[ $i ] ), 300 );
				}
			}
			$parts = Wav::join( $files, $target );
		} finally {
			array_map( 'wp_delete_file', array_filter( $made, 'is_file' ) );
		}
		$times = array();
		$spans = array();
		foreach ( $clip['turns'] as $i => $turn ) {
			$length = $parts[ $i ]['end'] - $parts[ $i ]['start'];
			// Only the speech of this server tells the times of its sentences.
			$own = count( $turn['times'] ) === count( $turn['sentences'] ) ? $turn['times'] : Production::share( $turn['sentences'], $length );
			foreach ( $own as $time ) {
				$times[] = array(
					'start' => $parts[ $i ]['start'] + $time['start'],
					'end'   => $parts[ $i ]['start'] + $time['end'],
				);
			}
			$spans[] = array(
				'side'  => (int) $turn['side'],
				'start' => $parts[ $i ]['start'],
				'end'   => $parts[ $i ]['end'],
			);
		}
		$info = Wav::info( $target );
		return array(
			'times'   => $times,
			'spans'   => $spans,
			'seconds' => $info['bytes'] / ( $info['rate'] * $info['channels'] * 2 ),
		);
	}

	/**
	 * What the model is told about a clip with both.
	 *
	 * @param array<string,mixed> $clip Clip with turns.
	 */
	public static function prompt( array $clip ): string {
		$order = array();
		foreach ( array_column( $clip['turns'], 'side' ) as $side ) {
			if ( end( $order ) !== $side ) {
				$order[] = $side;
			}
		}
		$words = array_map( static fn( int $side ): string => 'the person on the ' . ( 0 === $side ? 'left' : 'right' ), $order );
		$name  = Motion::LANGUAGES[ $clip['language'] ] ?? '';
		return 'Two news anchors are in the picture and only one of them speaks at a time. '
			. ( 1 === count( $words ) ? 'Only ' . $words[0] . ' speaks' : 'First ' . implode( ', then ', $words ) . ' speaks' )
			. ( '' === $name ? '' : ' in ' . $name ) . ', in precise lip sync to the soundtrack. '
			. 'The other one keeps the mouth closed, listens calmly and may look at the speaker. '
			. 'Natural blinking, subtle head movement, calm expressions, no gestures. Mouths stay fully visible at all times. '
			. 'Static locked-off camera, unchanged framing. Faces, hair, outfits, places and studio stay exactly as in the picture. '
			. 'Continuous single take, no music, no on-screen text.';
	}

	/**
	 * The half of the picture and of the sound that belong to one side, for a split clip.
	 *
	 * @param array<string,mixed> $clip    Clip with sound and spans.
	 * @param int                 $side    0 left, 1 right.
	 * @param Host                $host    Programs.
	 * @param Process             $process Starts programs.
	 * @return array{picture:string,sound:string} Files next to the sound.
	 * @throws RenderException If that fails.
	 */
	public static function half( array $clip, int $side, Host $host, Process $process ): array {
		$dir    = dirname( $clip['file'] );
		$base   = pathinfo( $clip['file'], PATHINFO_FILENAME ) . '-' . $side;
		$source = 'half-source.' . strtolower( pathinfo( $clip['picture'], PATHINFO_EXTENSION ) );
		if ( ! copy( $clip['picture'], $dir . '/' . $source ) ) {
			throw new RenderException( 'The picture with both presenters is gone.' );
		}
		$process->run( array( $host->ffmpeg(), '-y', '-nostdin', '-loglevel', 'error', '-protocol_whitelist', 'file,pipe', '-f', 'image2', '-i', $source, '-vf', 'crop=iw/2:ih:' . ( 0 === $side ? '0' : 'iw/2' ) . ':0', '-frames:v', '1', $base . '.png' ), 120, $dir );

		$info  = Wav::info( $clip['file'] );
		$bytes = (string) file_get_contents( $clip['file'] );
		$frame = 2 * $info['channels'];
		foreach ( $clip['spans'] as $span ) {
			if ( $span['side'] === $side ) {
				continue;
			}
			$from   = min( $info['bytes'], (int) floor( $span['start'] * $info['rate'] ) * $frame );
			$length = min( $info['bytes'] - $from, (int) ceil( ( $span['end'] - $span['start'] ) * $info['rate'] ) * $frame );
			$bytes  = substr_replace( $bytes, str_repeat( "\0", max( 0, $length ) ), $info['offset'] + $from, max( 0, $length ) );
		}
		file_put_contents( $dir . '/' . $base . '.wav', $bytes );
		return array(
			'picture' => $dir . '/' . $base . '.png',
			'sound'   => $dir . '/' . $base . '.wav',
		);
	}

	/**
	 * Puts the videos of the two halves side by side, with the whole sound.
	 *
	 * @param array<string,mixed> $clip    Clip with sound and picture.
	 * @param string[]            $videos  Left and right.
	 * @param string              $target  MP4 to write.
	 * @param Host                $host    Programs.
	 * @param Process             $process Starts programs.
	 * @throws RenderException If that fails.
	 */
	public static function side_by_side( array $clip, array $videos, string $target, Host $host, Process $process ): void {
		$size  = is_file( $clip['picture'] ) ? getimagesize( $clip['picture'] ) : false;
		$size  = $size ? array( $size[0], $size[1] ) : array( 1280, 720 );
		$scale = min( 1, 1920 / max( 1, ...$size ) );
		$half  = max( 2, 2 * (int) round( $size[0] * $scale / 4 ) );
		$high  = max( 2, 2 * (int) round( $size[1] * $scale / 2 ) );
		// The centre of what the model made: it may have added a margin around the half.
		$fit   = "setpts=PTS-STARTPTS,fps=25,scale=$half:$high:force_original_aspect_ratio=increase,crop=$half:$high,setsar=1,tpad=stop_mode=clone:stop=-1";
		$dir   = dirname( $target );
		$input = array( '-protocol_whitelist', 'file,pipe', '-f', 'mov', '-i' );
		$process->run(
			array_merge(
				array( $host->ffmpeg(), '-y', '-nostdin', '-loglevel', 'error' ),
				array( ...$input, basename( $videos[0] ), ...$input, basename( $videos[1] ) ),
				array( '-protocol_whitelist', 'file,pipe', '-f', 'wav', '-i', $clip['file'] ),
				array( '-filter_complex', "[0:v:0]{$fit}[l];[1:v:0]{$fit}[r];[l][r]hstack,format=yuv420p[v]", '-map', '[v]', '-map', '2:a:0' ),
				array( '-t', sprintf( '%.3F', $clip['seconds'] ), '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', '-c:a', 'aac', '-b:a', '128k', basename( $target ) )
			),
			900,
			$dir
		);
	}
}
