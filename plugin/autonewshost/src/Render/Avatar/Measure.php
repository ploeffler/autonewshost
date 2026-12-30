<?php
/**
 * Measures a finished clip of an avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- own files.

/**
 * Only ffmpeg and arithmetic: small grey pictures of the frame, the mouth and the face, and the
 * loudness of both sounds. Nothing is judged here, see class Quality. What cannot be measured is
 * null.
 *
 * Lips: an open mouth is darker inside than a closed one. The darkness follows the loudness of
 * the speech, and the shift at which both fit best is the delay. That sees whether a mouth
 * moves with the words, not whether it forms the right sounds.
 */
final class Measure {

	private const FPS = 25;

	/**
	 * Largest shift that is looked for, in frames.
	 */
	private const SHIFT = 20;

	/**
	 * Side of the small pictures of the mouth and the face.
	 */
	private const MOUTH = 24;
	private const FACE  = 32;

	/**
	 * How far a face may be from its place in the start picture, in pixels of the small one.
	 */
	private const REACH = 5;

	/**
	 * Pictures that are compared with the start picture.
	 */
	private const SAMPLES = 9;

	/**
	 * Brightness of a frame, 16 to 235: up to here it is black; a jump is larger than this.
	 */
	private const BLACK = 28.0;
	private const JUMP  = 4.0;

	/**
	 * Average difference between two frames up to which the picture stands still.
	 */
	private const STILL = 0.02;

	/**
	 * Shortest speech in seconds that says something about lips.
	 */
	private const SPEECH = 2.5;

	/**
	 * How well two courses have to fit before their delay means anything, and how much better
	 * than without a delay: words have a rhythm, so other places fit a little as well.
	 */
	private const SURE   = 0.5;
	private const MARGIN = 0.15;
	private const NEAR   = 3;

	private const VIDEO = array( '-protocol_whitelist', 'file,pipe', '-f', 'mov', '-i' );

	/**
	 * Constructor.
	 *
	 * @param Host    $host    Programs.
	 * @param Process $process Starts programs.
	 */
	public function __construct( private readonly Host $host, private readonly Process $process ) {}

	/**
	 * Measures a clip.
	 *
	 * @param string                   $dir     Folder of the clip; helper files are written there and removed.
	 * @param string                   $video   MP4 in $dir.
	 * @param array{0:int,1:int}       $size    Its size.
	 * @param float                    $seconds Length of the speech.
	 * @param string                   $sound   WAV the clip was ordered with, empty if it is gone.
	 * @param string                   $picture Picture the clip starts with.
	 * @param array<string,float>|null $mouth   Place of the mouth in $picture, null if unknown.
	 * @return array<string,float|null> black and frozen (longest stretch in seconds), flicker
	 *                                  (jumps in a second), missing (seconds), sound (0 to 1, -1
	 *                                  without a sound track), offset (seconds, above 0 if the
	 *                                  picture or the sound is late), lips and face (0 to 1).
	 * @throws RenderException If ffmpeg cannot read the clip.
	 */
	public function clip( string $dir, string $video, array $size, float $seconds, string $sound, string $picture, ?array $mouth ): array {
		$prefix = 'check-' . strtolower( wp_generate_password( 8, false ) );
		try {
			$boxes = $mouth ? self::boxes( $size, $picture, $mouth ) : null;
			$found = $this->picture( $dir, $prefix, $video, $seconds, $boxes );
			$heard = $this->sound( $dir, $prefix, $video, $sound );
			$lips  = array( null, null );
			if ( $boxes && $heard['ordered'] ) {
				$lips = self::match( self::openings( (string) file_get_contents( $dir . '/' . $prefix . '-mouth.raw' ), $seconds ), $heard['ordered'] );
			}
			// The cut uses the ordered sound, so what counts is the delay between it and the lips. If
			// that cannot be seen, the sound track tells it: the lips belong to it.
			if ( null !== $lips[0] && $lips[0] >= self::SURE ) {
				$offset = $lips[1];
			} else {
				$offset = $heard['match'] >= self::SURE ? $heard['late'] : null;
			}
			$found += array(
				'sound'  => $heard['match'],
				'offset' => $offset,
				'lips'   => $lips[0],
				'face'   => $boxes ? $this->face( $dir, $prefix, $picture, $boxes['picture'], $seconds ) : null,
			);
			return array_map( static fn( $value ) => null === $value ? null : round( (float) $value, 3 ), $found );
		} finally {
			array_map( 'wp_delete_file', (array) glob( $dir . '/' . $prefix . '-*' ) );
		}
	}

	/**
	 * Some small pictures of a clip, evenly spread.
	 *
	 * @param string $dir     Folder.
	 * @param string $video   MP4 in $dir.
	 * @param float  $seconds Length of the speech.
	 * @param string $name    Beginning of the names; "-1.jpg" and so on is added.
	 * @param int    $number  How many.
	 * @return string[] Names in $dir.
	 */
	public function frames( string $dir, string $video, float $seconds, string $name, int $number ): array {
		$found = array();
		for ( $i = 1; $i <= $number; $i++ ) {
			$file = $name . '-' . $i . '.jpg';
			try {
				$this->ffmpeg( $dir, array( '-ss', sprintf( '%.3F', $seconds * ( $i - 0.5 ) / $number ), ...self::VIDEO, $video, '-map', '0:v:0', '-frames:v', '1', '-vf', "scale='min(480,iw)':-2", '-q:v', '5', '-f', 'mjpeg', $file ), 60 );
			} catch ( RenderException $error ) {
				continue; // The clip may be too short.
			}
			if ( is_file( $dir . '/' . $file ) && filesize( $dir . '/' . $file ) > 0 ) {
				$found[] = $file;
			}
		}
		return $found;
	}

	/**
	 * Goes through all frames once and leaves small pictures of mouth and face.
	 *
	 * @param string                  $dir     Folder.
	 * @param string                  $prefix  Beginning of the helper files.
	 * @param string                  $video   Clip.
	 * @param float                   $seconds Length of the speech.
	 * @param array<string,int[]>|null $boxes  Result of boxes().
	 * @return array{black:float,frozen:float,flicker:float,missing:float}
	 * @throws RenderException If there is no picture.
	 */
	private function picture( string $dir, string $prefix, string $video, float $seconds, ?array $boxes ): array {
		$crop  = static fn( array $box, int $side ): string => sprintf( 'crop=%d:%d:%d:%d,scale=%d:%d:flags=area,format=gray', $box[0], $box[1], $box[2], $box[3], $side, $side );
		$graph = '[0:v:0]setpts=PTS-STARTPTS,fps=' . self::FPS . ( $boxes ? ',split=3[a][b][c];[b]' . $crop( $boxes['mouth'], self::MOUTH ) . '[mouth];[c]' . $crop( $boxes['face'], self::FACE ) . '[face];[a]' : ',' )
			. 'scale=160:90:flags=area,format=yuv420p,signalstats,metadata=mode=print:file=' . $prefix . '-frames.txt[all]';
		$this->ffmpeg(
			$dir,
			array_merge(
				self::VIDEO,
				array( $video, '-filter_complex', $graph, '-map', '[all]', '-f', 'null', '-' ),
				$boxes ? array( '-map', '[mouth]', '-f', 'rawvideo', $prefix . '-mouth.raw', '-map', '[face]', '-f', 'rawvideo', $prefix . '-face.raw' ) : array()
			),
			600
		);
		$values = array();
		preg_match_all( '/signalstats\.(YAVG|YHIGH|YDIF)=([\d.]+)/', (string) file_get_contents( $dir . '/' . $prefix . '-frames.txt' ), $lines, PREG_SET_ORDER );
		foreach ( $lines as $line ) {
			$values[ $line[1] ][] = (float) $line[2];
		}
		$count = count( $values['YAVG'] ?? array() );
		if ( ! $count ) {
			throw new RenderException( 'The clip has no picture.' );
		}
		// What comes after the speech is cut off anyway.
		$used    = min( $count, max( 1, (int) round( $seconds * self::FPS ) ) );
		$black   = array();
		$still   = array();
		$jumps   = array();
		$before  = 0.0;
		$flicker = 0;
		for ( $i = 0; $i < $used; $i++ ) {
			$black[] = $values['YHIGH'][ $i ] <= self::BLACK;
			$still[] = $i > 0 && ! $black[ $i ] && $values['YDIF'][ $i ] <= self::STILL;
			$jump    = $i > 0 ? $values['YAVG'][ $i ] - $values['YAVG'][ $i - 1 ] : 0.0;
			if ( abs( $jump ) > self::JUMP ) {
				// Back and forth: a single change of the picture is no flicker.
				if ( $jump * $before < 0 ) {
					$jumps[] = $i;
				}
				$before = $jump;
			}
		}
		foreach ( $jumps as $i => $from ) {
			$flicker = max( $flicker, count( array_filter( array_slice( $jumps, $i ), static fn( int $at ): bool => $at < $from + self::FPS ) ) );
		}
		return array(
			'black'   => self::longest( $black ) / self::FPS,
			'frozen'  => self::longest( $still ) / self::FPS,
			'flicker' => (float) $flicker,
			'missing' => max( 0.0, $seconds - $count / self::FPS ),
		);
	}

	/**
	 * Compares the sound track with the sound that was ordered.
	 *
	 * @param string $dir    Folder.
	 * @param string $prefix Beginning of the helper files.
	 * @param string $video  Clip.
	 * @param string $sound  WAV, may be empty.
	 * @return array{match:float|null,late:float|null,ordered:float[]} ordered: loudness for each frame.
	 */
	private function sound( string $dir, string $prefix, string $video, string $sound ): array {
		$ordered = array();
		if ( '' !== $sound && is_file( $sound ) ) {
			$ordered = $this->loudness( $dir, $prefix . '-ordered.raw', array( '-protocol_whitelist', 'file,pipe', '-f', 'wav', '-i', $sound ) );
		}
		try {
			$track = $this->loudness( $dir, $prefix . '-track.raw', array( ...self::VIDEO, $video ) );
		} catch ( RenderException $error ) {
			$track = array();
		}
		if ( ! $track ) {
			return array(
				'match'   => -1.0,
				'late'    => null,
				'ordered' => $ordered,
			);
		}
		list( $match, $late ) = $ordered ? self::match( $track, $ordered ) : array( null, null );
		return compact( 'match', 'late', 'ordered' );
	}

	/**
	 * How loud a sound is during each frame.
	 *
	 * @param string   $dir    Folder.
	 * @param string   $target Helper file.
	 * @param string[] $input  Input arguments of ffmpeg.
	 * @return float[]
	 * @throws RenderException If there is no sound.
	 */
	private function loudness( string $dir, string $target, array $input ): array {
		$rate = 8000;
		$this->ffmpeg( $dir, array( ...$input, '-map', '0:a:0', '-ac', '1', '-ar', (string) $rate, '-f', 's16le', $target ), 300 );
		$levels = array();
		$file   = fopen( $dir . '/' . $target, 'rb' );
		while ( $file ) {
			$bytes = (string) fread( $file, 2 * intdiv( $rate, self::FPS ) );
			if ( strlen( $bytes ) < 2 ) {
				break;
			}
			$sum     = 0;
			$samples = (array) unpack( 'v*', $bytes );
			foreach ( $samples as $sample ) {
				$sample = $sample > 32767 ? $sample - 65536 : $sample;
				$sum   += $sample * $sample;
			}
			// Between linear and logarithmic, as an opening mouth.
			$levels[] = ( $sum / count( $samples ) ) ** 0.25;
		}
		if ( $file ) {
			fclose( $file );
		}
		return $levels;
	}

	/**
	 * How dark the inside of the mouth is in each frame, compared with its surroundings.
	 *
	 * @param string $bytes   Small pictures one after the other.
	 * @param float  $seconds Length of the speech.
	 * @return float[]
	 */
	private static function openings( string $bytes, float $seconds ): array {
		$found  = array();
		$pixels = self::MOUTH * self::MOUTH;
		foreach ( str_split( substr( $bytes, 0, $pixels * (int) round( $seconds * self::FPS ) ), $pixels ) as $frame ) {
			// Counting is faster than sorting.
			$counts = count_chars( $frame, 1 );
			$middle = 0;
			$dark   = 0;
			$seen   = 0;
			$tenth  = intdiv( $pixels, 10 );
			foreach ( $counts as $value => $count ) {
				$dark  += $value * max( 0, min( $count, $tenth - $seen ) );
				$middle = $seen < $pixels / 2 ? $value : $middle;
				$seen  += $count;
			}
			$found[] = $middle - $dark / $tenth;
		}
		return $found;
	}

	/**
	 * At which shift two courses fit best, and how well.
	 *
	 * @param float[] $found    Course that was measured.
	 * @param float[] $expected Course it should follow.
	 * @return array{0:float|null,1:float|null} Correlation (0 to 1) and delay in seconds; null if
	 *                                          the speech is too short or too even.
	 */
	private static function match( array $found, array $expected ): array {
		$length = min( count( $found ), count( $expected ) );
		if ( $length < self::SPEECH * self::FPS || self::spread( $expected ) <= 0.1 * array_sum( $expected ) / count( $expected ) ) {
			return array( null, null );
		}
		$found    = self::course( $found );
		$expected = self::course( $expected );
		$best     = 0.0;
		$at       = 0;
		$near     = array( 0.0, 0 );
		for ( $shift = -self::SHIFT; $shift <= self::SHIFT; $shift++ ) {
			$fit = self::correlation( array_slice( $found, max( 0, $shift ) ), array_slice( $expected, max( 0, -$shift ) ) );
			if ( $fit > $best ) {
				$best = $fit;
				$at   = $shift;
			}
			if ( abs( $shift ) <= self::NEAR && $fit > $near[0] ) {
				$near = array( $fit, $shift );
			}
		}
		if ( $near[0] > $best - self::MARGIN ) {
			list( $best, $at ) = $near;
		}
		return array( $best, $best > 0 ? $at / self::FPS : null );
	}

	/**
	 * A course without its slow changes and its jitter.
	 *
	 * @param float[] $values Values.
	 * @return float[]
	 */
	private static function course( array $values ): array {
		$sums = array( 0.0 );
		foreach ( $values as $i => $value ) {
			$sums[] = $sums[ $i ] + $value;
		}
		$count = count( $values );
		$mean  = static function ( int $i, int $reach ) use ( $sums, $count ): float {
			$from = max( 0, $i - $reach );
			$to   = min( $count, $i + $reach + 1 );
			return ( $sums[ $to ] - $sums[ $from ] ) / ( $to - $from );
		};
		return array_map( static fn( int $i ): float => $mean( $i, 1 ) - $mean( $i, self::FPS ), array_keys( $values ) );
	}

	/**
	 * Correlation of two courses over their common length.
	 *
	 * @param array<int,float|int> $a One.
	 * @param array<int,float|int> $b The other.
	 */
	private static function correlation( array $a, array $b ): float {
		$count = min( count( $a ), count( $b ) );
		if ( $count < 2 ) {
			return 0.0;
		}
		$one   = array_sum( array_slice( $a, 0, $count ) ) / $count;
		$two   = array_sum( array_slice( $b, 0, $count ) ) / $count;
		$both  = 0.0;
		$left  = 0.0;
		$right = 0.0;
		for ( $i = 0; $i < $count; $i++ ) {
			$x      = $a[ $i ] - $one;
			$y      = $b[ $i ] - $two;
			$both  += $x * $y;
			$left  += $x * $x;
			$right += $y * $y;
		}
		return $left > 1e-6 && $right > 1e-6 ? $both / sqrt( $left * $right ) : 0.0;
	}

	/**
	 * Standard deviation.
	 *
	 * @param float[] $values Values.
	 */
	private static function spread( array $values ): float {
		$mean = array_sum( $values ) / count( $values );
		return sqrt( array_sum( array_map( static fn( float $value ): float => ( $value - $mean ) ** 2, $values ) ) / count( $values ) );
	}

	/**
	 * How much the face still looks like the one in the start picture: the lowest value of
	 * several moments, the largest difference left out, as it may be a turn of the head.
	 *
	 * @param string $dir     Folder.
	 * @param string $prefix  Beginning of the helper files.
	 * @param string $picture Start picture.
	 * @param int[]  $box     Place of the face there.
	 * @param float  $seconds Length of the speech.
	 */
	private function face( string $dir, string $prefix, string $picture, array $box, float $seconds ): ?float {
		$side = self::FACE;
		try {
			$this->ffmpeg( $dir, array( '-protocol_whitelist', 'file,pipe', '-f', 'image2', '-i', $picture, '-frames:v', '1', '-vf', sprintf( 'crop=%d:%d:%d:%d,scale=%d:%d:flags=area,format=gray', $box[0], $box[1], $box[2], $box[3], $side, $side ), '-f', 'rawvideo', $prefix . '-start.raw' ), 60 );
		} catch ( RenderException $error ) {
			return null;
		}
		$bytes  = (string) file_get_contents( $dir . '/' . $prefix . '-face.raw' );
		$start  = self::part( (string) file_get_contents( $dir . '/' . $prefix . '-start.raw' ), self::REACH, self::REACH );
		$frames = min( intdiv( strlen( $bytes ), $side * $side ), (int) round( $seconds * self::FPS ) );
		$found  = array();
		for ( $i = 0; $i < self::SAMPLES && $frames; $i++ ) {
			$frame = substr( $bytes, $side * $side * (int) floor( $frames * ( $i + 0.5 ) / self::SAMPLES ), $side * $side );
			$best  = 0.0;
			for ( $x = 0; $x <= 2 * self::REACH; $x++ ) {
				for ( $y = 0; $y <= 2 * self::REACH; $y++ ) {
					$best = max( $best, self::correlation( $start, self::part( $frame, $x, $y ) ) );
				}
			}
			$found[] = $best;
		}
		sort( $found );
		return $found[1] ?? null;
	}

	/**
	 * A part of a small picture of the face.
	 *
	 * @param string $bytes Picture.
	 * @param int    $x     Left.
	 * @param int    $y     Top.
	 * @return int[] Brightness.
	 */
	private static function part( string $bytes, int $x, int $y ): array {
		$side = self::FACE - 2 * self::REACH;
		$rows = '';
		for ( $row = 0; $row < $side; $row++ ) {
			$rows .= substr( $bytes, ( $y + $row ) * self::FACE + $x, $side );
		}
		return array_values( (array) unpack( 'C*', $rows ) );
	}

	/**
	 * Where mouth and face are in the clip and the face in the start picture.
	 *
	 * @param array{0:int,1:int}  $size    Size of the clip.
	 * @param string              $picture Start picture.
	 * @param array<string,float> $mouth   Centre and size in shares of the picture.
	 * @return array{mouth:int[],face:int[],picture:int[]}|null Width, height, left and top each;
	 *         null if the clip shows another section of the picture.
	 */
	private static function boxes( array $size, string $picture, array $mouth ): ?array {
		$known = is_file( $picture ) ? getimagesize( $picture ) : false;
		if ( ! $known || ! $known[0] || ! $known[1] || abs( $size[0] * $known[1] / ( $size[1] * $known[0] ) - 1 ) > 0.04 ) {
			return null;
		}
		$box  = static function ( array $all, float $width, float $height, float $x, float $y ): array {
			$width  = (int) max( 8, min( $all[0], round( $width ) ) );
			$height = (int) max( 8, min( $all[1], round( $height ) ) );
			return array( $width, $height, (int) max( 0, min( $all[0] - $width, round( $x - $width / 2 ) ) ), (int) max( 0, min( $all[1] - $height, round( $y - $height / 2 ) ) ) );
		};
		$face = static function ( array $all ) use ( $box, $mouth ): array {
			$width = 3.2 * $mouth['width'] * $all[0];
			return $box( $all, $width, 1.25 * $width, $mouth['x'] * $all[0], $mouth['y'] * $all[1] - 0.35 * $width );
		};
		$lips = $mouth['width'] * $size[0] * 1.3;
		return array(
			'mouth'   => $box( $size, $lips, max( 0.7 * $lips, 1.6 * $mouth['height'] * $size[1] ), $mouth['x'] * $size[0], $mouth['y'] * $size[1] ),
			'face'    => $face( $size ),
			'picture' => $face( $known ),
		);
	}

	/**
	 * Length of the longest stretch.
	 *
	 * @param bool[] $flags One for each frame.
	 */
	private static function longest( array $flags ): int {
		$best = 0;
		$run  = 0;
		foreach ( $flags as $flag ) {
			$run  = $flag ? $run + 1 : 0;
			$best = max( $best, $run );
		}
		return $best;
	}

	/**
	 * Runs ffmpeg in the folder.
	 *
	 * @param string   $dir       Folder.
	 * @param string[] $arguments Arguments.
	 * @param int      $timeout   Seconds.
	 */
	private function ffmpeg( string $dir, array $arguments, int $timeout ): void {
		$this->process->run( array_merge( array( $this->host->ffmpeg(), '-y', '-nostdin', '-loglevel', 'error' ), $arguments ), $timeout, $dir );
	}
}
