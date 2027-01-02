<?php
/**
 * Films and tones that a service would send, made once for all tests of a run.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- test files.

use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;

/**
 * Stand-in for the rendering of a service: the start picture with a small moving dot instead of
 * film grain, so the picture is not called frozen and nothing has to be encoded twice. The sound
 * of an order is muxed in without touching the picture.
 */
final class FastFilm {

	/**
	 * Side of the dot that shows that the picture does not stand still, in pixels. Grain would do
	 * the same, but x264 cannot compress it: a still picture with grain takes seconds.
	 */
	private const DOT = 8;

	/**
	 * Frames per second of the stand-in. The renderer makes its own rate.
	 */
	private const RATE = 12;

	/**
	 * Where the dot moves, as a share of the width and the height of the picture. No test looks at
	 * this part: not the colour in the upper middle, not the disclosure and the name in the lower
	 * corners, not the brightness of the lower third.
	 */
	private const AT_X = 0.62;
	private const AT_Y = 0.40;

	/** @var array<string,string> Films that are already made. */
	private static array $films = array();

	/** @var array<string,string> Tones that are already made. */
	private static array $tones = array();

	private static string $dir = '';

	/**
	 * Folder of the films, removed at the end of the run.
	 */
	public static function dir(): string {
		if ( '' === self::$dir ) {
			self::$dir = get_temp_dir() . 'anh-fastfilm-' . getmypid() . '/';
			wp_mkdir_p( self::$dir );
			register_shutdown_function( static fn() => self::clean() );
		}
		return self::$dir;
	}

	/**
	 * A film of a start picture, without a sound.
	 *
	 * @param string $picture Picture the clip starts with.
	 * @param float  $seconds Length.
	 * @param string $size    Width and height, "320x180".
	 * @param string $fault   What is wrong with it: black, frozen or flicker.
	 */
	public static function film( string $picture, float $seconds, string $size, string $fault = '' ): string {
		$key = array( $picture, (string) filemtime( $picture ), (string) filesize( $picture ), $picture );
		return self::make( '', $key, $seconds, $size, $fault, $picture );
	}

	/**
	 * A film of one colour, without a sound.
	 *
	 * @param string $color   Colour as ffmpeg reads it, "teal" or "0x0ac80a".
	 * @param float  $seconds Length.
	 * @param string $size    Width and height, "320x180".
	 */
	public static function color( string $color, float $seconds, string $size ): string {
		$source = 'color=c=' . $color . ':s=' . str_replace( 'x', ':', $size ) . ':r=' . self::RATE;
		return self::make( $source, array( $color ), $seconds, $size, '' );
	}

	/**
	 * A tone of a length, as a service would send it as sound.
	 *
	 * @param float  $seconds   Length.
	 * @param string $extension File name ending, "wav" or "mp3".
	 */
	public static function tone( float $seconds, string $extension = 'wav' ): string {
		$key = md5( $seconds . $extension );
		if ( ! isset( self::$tones[ $key ] ) ) {
			$file                = self::dir() . $key . '.' . $extension;
			self::$tones[ $key ] = $file;
			( new Process() )->run(
				array(
					( new Host() )->ffmpeg(),
					'-y',
					'-loglevel',
					'error',
					'-f',
					'lavfi',
					'-i',
					'sine',
					'-t',
					sprintf( '%.3F', $seconds ),
					$file,
				),
				60
			);
		}
		return self::$tones[ $key ];
	}

	/**
	 * Muxes a sound into a film, without encoding the picture again.
	 *
	 * @param string $film    Film of FastFilm.
	 * @param string $sound   Sound, empty for a tone of the length.
	 * @param float  $seconds Length.
	 * @param string $target  Where the film goes.
	 * @param string $filter  Filter of the sound.
	 * @param bool   $silent  Whether the film gets no sound at all.
	 */
	public static function mux( string $film, string $sound, float $seconds, string $target, string $filter = 'apad', bool $silent = false ): void {
		( new Process() )->run(
			array(
				( new Host() )->ffmpeg(),
				'-y',
				'-loglevel',
				'error',
				'-i',
				$film,
				...( $silent ? array() : array( '-i', '' === $sound ? self::tone( $seconds ) : $sound ) ),
				...( $silent ? array( '-an' ) : array( '-af', $filter ) ),
				'-t',
				sprintf( '%.3F', $seconds ),
				'-c:v',
				'copy',
				...( $silent ? array() : array( '-c:a', 'aac' ) ),
				$target,
			),
			60
		);
	}

	/**
	 * Removes the films of this run.
	 */
	public static function clean(): void {
		if ( '' === self::$dir ) {
			return;
		}
		foreach ( (array) glob( self::$dir . '*', GLOB_NOSORT ) as $file ) {
			@unlink( (string) $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		@rmdir( self::$dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		self::$dir   = '';
		self::$films = array();
		self::$tones = array();
	}

	/**
	 * Makes a film once and hands out the same file for every test of the run.
	 *
	 * @param string                  $source  lavfi source, empty for a picture.
	 * @param array<int,string|float> $key     Parts of the key.
	 * @param float                   $seconds Length.
	 * @param string                  $size    Width and height.
	 * @param string                  $fault   What is wrong with it.
	 * @param string                  $picture Start picture, empty for a colour.
	 */
	private static function make( string $source, array $key, float $seconds, string $size, string $fault, string $picture = '' ): string {
		$hash = md5( implode( '|', array( ...$key, (string) $seconds, $size, $fault ) ) );
		if ( isset( self::$films[ $hash ] ) ) {
			return self::$films[ $hash ];
		}
		$file    = self::dir() . $hash . '.mp4';
		$dot     = sprintf( "drawbox=x='iw*%F+mod(n\\,4)*3':y='ih*%F':w=%d:h=%d:c=white:t=fill", self::AT_X, self::AT_Y, self::DOT, self::DOT );
		$filters = array(
			'scale=' . str_replace( 'x', ':', $size ),
			'setsar=1',
			...( 'frozen' === $fault ? array() : array( $dot ) ),
			...( 'black' === $fault ? array( "drawbox=c=black:t=fill:enable='gt(t,1)'" ) : array() ),
			...( 'flicker' === $fault ? array( "drawbox=c=white:t=fill:enable='lt(mod(n,4),2)'" ) : array() ),
			'format=yuv420p',
		);
		$input   = '' === $picture ? array( '-f', 'lavfi', '-i', $source ) : array( '-loop', '1', '-framerate', (string) self::RATE, '-i', $picture );
		( new Process() )->run(
			array(
				( new Host() )->ffmpeg(),
				'-y',
				'-loglevel',
				'error',
				...$input,
				'-t',
				sprintf( '%.3F', $seconds ),
				'-vf',
				implode( ',', $filters ),
				'-an',
				'-c:v',
				'libx264',
				'-preset',
				'ultrafast',
				'-crf',
				'30',
				$file,
			),
			120
		);
		self::$films[ $hash ] = $file;
		return $file;
	}
}
