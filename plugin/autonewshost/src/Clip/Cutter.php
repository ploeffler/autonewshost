<?php
/**
 * The finished clip out of the video of the avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Clip;

use Autonewshost\Render\Avatar\Production;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Local\Composer;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\Local\Text as Lines;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- own files in a temporary folder.

/**
 * Composer::part() brings size, name and disclosure; then subtitles and sources are burnt in,
 * and Composer::cut() adds the sound and the disclosure to the metadata.
 */
final class Cutter {

	private const TIMEOUT = 600;

	/**
	 * Constructor.
	 *
	 * @param Host    $host    Programs.
	 * @param Process $process Starts programs.
	 */
	public function __construct( private readonly Host $host, private readonly Process $process ) {}

	/**
	 * Writes media.mp4 in a folder.
	 *
	 * @param string               $dir     Folder with raw.mp4 and sound.wav.
	 * @param array<string,mixed>  $record  format, text, overlay, person_name, sources, metadata.
	 * @param float                $seconds Length of the sound.
	 * @param array<int,array{start:float,end:float}> $times Times of the sentences, may be empty.
	 * @return string VTT of the subtitles.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function cut( string $dir, array $record, float $seconds, array $times ): string {
		$composer = new Composer( $this->host, $this->process );
		$size     = Settings::PORTRAIT === $record['format'] ? array( 1080, 1920 ) : array( 1920, 1080 );
		$frames   = (int) ceil( $seconds * Composer::FPS );
		$composer->part( $dir, 'raw.mp4', 'part.mp4', $size, $frames, $record['overlay'], $record['person_name'], array(), self::TIMEOUT );

		$sentences = Lines::sentences( $record['text'] );
		if ( count( $times ) !== count( $sentences ) ) {
			$times = Production::share( $sentences, $seconds );
		}
		$spoken = array();
		foreach ( $sentences as $i => $sentence ) {
			$spoken[] = array(
				'start' => $times[ $i ]['start'],
				'end'   => $times[ $i ]['end'],
				'text'  => $sentence,
			);
		}
		$this->burn( $dir, $size, $spoken, $record['sources'], 'de' === $record['language'] ? 'Quelle: ' : 'Source: ' );
		$composer->voice( $dir, 'sound.wav', 'audio.wav', $frames / Composer::FPS, self::TIMEOUT );
		$composer->cut( $dir, array( 'text.mp4' ), 'audio.wav', $record['metadata'], self::TIMEOUT );
		return Lines::vtt( $spoken, false );
	}

	/**
	 * Burns subtitles and the names of the sources into part.mp4, giving text.mp4.
	 *
	 * @param string                                             $dir     Folder.
	 * @param array{0:int,1:int}                                 $size    Width and height.
	 * @param array<int,array{start:float,end:float,text:string}> $spoken  Sentences.
	 * @param array<int,array{publisher:string}>                 $sources Sources.
	 * @param string                                             $word    Word before the names.
	 * @throws RenderException If ffmpeg fails.
	 */
	private function burn( string $dir, array $size, array $spoken, array $sources, string $word ): void {
		list( $width, $height ) = $size;
		$letter                 = intdiv( min( $width, $height ), 22 );
		$chars                  = (int) floor( $width * 0.88 / ( 0.6 * $letter ) );
		$draw                   = array();
		$number                 = 0;
		$line                   = static function ( string $words, int $font, string $place ) use ( $dir, &$number ): string {
			$file = 'line-' . ( ++$number ) . '.txt';
			file_put_contents( $dir . '/' . $file, $words );
			return "drawtext=fontfile=font.ttf:expansion=none:fontcolor=white:textfile=$file:fontsize=$font:box=1:boxcolor=black@0.7:boxborderw=" . intdiv( $font, 4 ) . ":x=(w-text_w)/2:$place";
		};
		// Above the name and the disclosure, which Composer::part() draws at the bottom.
		foreach ( $spoken as $sentence ) {
			$cues  = array_chunk( Lines::lines( $sentence['text'], $chars ), 2 );
			$total = max( 1, array_sum( array_map( static fn( array $cue ): int => mb_strlen( implode( ' ', $cue ) ), $cues ) ) );
			$from  = $sentence['start'];
			foreach ( $cues as $cue ) {
				$to = $from + ( $sentence['end'] - $sentence['start'] ) * mb_strlen( implode( ' ', $cue ) ) / $total;
				foreach ( $cue as $row => $words ) {
					$place  = 'y=' . ( (int) ( $height * 0.68 ) + $row * (int) ( $letter * 1.6 ) );
					$draw[] = $line( $words, $letter, $place ) . sprintf( ":enable='between(t,%.3F,%.3F)'", $from, $to );
				}
				$from = $to;
			}
		}
		$names = array_values( array_unique( array_filter( array_column( $sources, 'publisher' ) ) ) );
		if ( $names ) {
			$small  = intdiv( $letter * 2, 3 );
			$text   = $word . implode( ', ', array_slice( $names, 0, 3 ) );
			$text   = mb_substr( $text, 0, (int) floor( $width * 0.9 / ( 0.6 * $small ) ) );
			$draw[] = $line( $text, $small, 'y=' . intdiv( $height, 30 ) );
		}
		$this->process->run(
			array(
				$this->host->ffmpeg(),
				'-y',
				'-nostdin',
				'-loglevel',
				'error',
				'-protocol_whitelist',
				'file,pipe',
				'-f',
				'mov',
				'-i',
				'part.mp4',
				'-vf',
				( $draw ? implode( ',', $draw ) : 'null' ) . ',format=yuv420p',
				'-an',
				'-c:v',
				'libx264',
				'-preset',
				'veryfast',
				'-crf',
				'21',
				'-bf',
				'0',
				'-profile:v',
				'high',
				'-video_track_timescale',
				'12800',
				'text.mp4',
			),
			self::TIMEOUT,
			$dir
		);
	}
}
