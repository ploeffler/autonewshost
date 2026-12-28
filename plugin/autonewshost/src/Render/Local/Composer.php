<?php
/**
 * Makes the media file with ffmpeg.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- local temporary files.

/**
 * Still picture with title and disclosure plus sound, or MP3. Texts reach ffmpeg only
 * through text files and all file names in the filter are fixed, so nothing from a show
 * or a report can change what ffmpeg does.
 */
final class Composer {

	private const BASE = array( '-y', '-nostdin', '-loglevel', 'error', '-protocol_whitelist', 'file,pipe' );

	/**
	 * Longest part of a clip or jingle that is used.
	 */
	private const CLIP_SECONDS = 30;

	/**
	 * Reader of ffmpeg by ending: fixed, so that no file can pose as a playlist.
	 */
	private const READERS = array(
		'mp4'  => 'mp4',
		'webm' => 'matroska',
		'mp3'  => 'mp3',
		'm4a'  => 'mp4',
		'wav'  => 'wav',
		'ogg'  => 'ogg',
	);

	private const SOUND = 'aresample=48000,aformat=channel_layouts=stereo';

	/**
	 * Constructor.
	 *
	 * @param Host    $host    Programs.
	 * @param Process $process Starts programs.
	 */
	public function __construct( private readonly Host $host, private readonly Process $process ) {}

	/**
	 * MP4 with a still picture. The disclosure is visible in every frame.
	 *
	 * @param string               $dir      Folder with audio.wav; the video is written there.
	 * @param string               $title    Title of the show.
	 * @param string               $overlay  Disclosure in the picture.
	 * @param array<string,string> $metadata Tags of the file.
	 * @param float                $seconds  Length of the audio.
	 * @param int                  $timeout  Seconds.
	 * @param array<string,string> $look     Studio: color, accent, station, and the names of
	 *                                       background and logo in $dir. Empty: plain picture.
	 * @return string Name of the file in $dir.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function video( string $dir, string $title, string $overlay, array $metadata, float $seconds, int $timeout, array $look = array() ): string {
		if ( ! copy( $this->host->font(), $dir . '/font.ttf' ) ) {
			throw new RenderException( 'The font cannot be read.' );
		}
		file_put_contents( $dir . '/title.txt', implode( "\n", array_slice( Text::lines( $title, 40 ), 0, 3 ) ) );
		file_put_contents( $dir . '/overlay.txt', $overlay );
		$text   = 'drawtext=fontfile=font.ttf:expansion=none:fontcolor=white';
		$color  = self::color( $look['color'] ?? '', '0x0b1322' );
		$inputs = array( '-f', 'lavfi', '-i', 'color=c=' . $color . ':s=1280x720:r=5', '-protocol_whitelist', 'file,pipe', '-i', 'audio.wav' );
		$graph  = '';
		$last   = '0:v';
		$number = 2;
		$places = array(
			'background' => array( 'scale=1280:720:force_original_aspect_ratio=increase,crop=1280:720', '0:0' ),
			'logo'       => array( 'scale=180:90:force_original_aspect_ratio=decrease', 'W-w-30:30' ),
		);
		foreach ( $places as $key => $place ) {
			if ( empty( $look[ $key ] ) ) {
				continue;
			}
			array_push( $inputs, '-protocol_whitelist', 'file,pipe', '-f', 'image2', '-loop', '1', '-framerate', '5', '-i', $look[ $key ] );
			$graph .= '[' . $number . ':v]' . $place[0] . '[p' . $number . '];[' . $last . '][p' . $number . ']overlay=' . $place[1] . '[b' . $number . '];';
			$last   = 'b' . $number;
			++$number;
		}
		$draw = array();
		if ( $look ) {
			$draw[] = 'drawbox=x=0:y=0:w=12:h=ih:color=' . self::color( $look['accent'] ?? '', '0x19b9b0' ) . ':t=fill';
			if ( '' !== (string) ( $look['station'] ?? '' ) ) {
				file_put_contents( $dir . '/station.txt', (string) ( Text::lines( $look['station'], 50 )[0] ?? '' ) );
				$draw[] = $text . ':textfile=station.txt:fontsize=28:x=48:y=40';
			}
		}
		$draw[] = $text . ':textfile=title.txt:fontsize=48:line_spacing=16:x=(w-text_w)/2:y=(h-text_h)/2';
		$draw[] = $text . ':textfile=overlay.txt:fontsize=26:box=1:boxcolor=black@0.7:boxborderw=12:x=w-text_w-36:y=h-text_h-36';
		$graph .= '[' . $last . ']' . implode( ',', $draw ) . ',format=yuv420p[v]';
		$this->ffmpeg(
			$dir,
			array_merge(
				$inputs,
				array( '-filter_complex', $graph, '-map', '[v]', '-map', '1:a' ),
				array( '-c:v', 'libx264', '-preset', 'veryfast', '-tune', 'stillimage', '-crf', '23' ),
				array( '-c:a', 'aac', '-ar', '48000', '-b:a', '128k', '-t', sprintf( '%.3F', $seconds ) ),
				array( '-movflags', '+faststart+use_metadata_tags' ),
				$this->tags( $metadata ),
				array( 'media.mp4' )
			),
			$timeout
		);
		return 'media.mp4';
	}

	/**
	 * The jingle as a WAV in the format of the speech.
	 *
	 * @param string $dir      Folder with the file.
	 * @param string $name     Name of the jingle in $dir.
	 * @param int    $channels Channels of the speech.
	 * @param int    $rate     Sample rate of the speech.
	 * @param int    $timeout  Seconds.
	 * @return string Path of the WAV.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function jingle( string $dir, string $name, int $channels, int $rate, int $timeout ): string {
		$this->ffmpeg(
			$dir,
			array_merge( $this->clip_input( $name ), array( '-vn', '-ac', (string) $channels, '-ar', (string) $rate, '-c:a', 'pcm_s16le', 'jingle.wav' ) ),
			$timeout
		);
		return $dir . '/jingle.wav';
	}

	/**
	 * An intro or outro at the size of the episode, with sound and the disclosure on every
	 * frame. video() must have written the font and the disclosure into $dir.
	 *
	 * @param string $dir     Folder with the file.
	 * @param string $name    Name of the clip in $dir.
	 * @param string $target  Name without ending, "intro" or "outro".
	 * @param int    $timeout Seconds.
	 * @return float Length in seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function clip( string $dir, string $name, string $target, int $timeout ): float {
		$this->ffmpeg(
			$dir,
			array_merge(
				$this->clip_input( $name ),
				array(
					'-filter_complex',
					'[0:v:0]scale=1280:720:force_original_aspect_ratio=decrease,pad=1280:720:(ow-iw)/2:(oh-ih)/2,setsar=1,fps=25,'
						. 'drawtext=fontfile=font.ttf:expansion=none:fontcolor=white:textfile=overlay.txt:fontsize=26:box=1:boxcolor=black@0.85:boxborderw=12:x=w-text_w-36:y=h-text_h-36,'
						. 'format=yuv420p[v]',
				),
				array( '-map', '[v]', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', $target . '-picture.mp4' )
			),
			$timeout
		);
		// One line per frame gives the exact length; the sound is cut or filled to it.
		$this->ffmpeg( $dir, array( '-i', $target . '-picture.mp4', '-c', 'copy', '-f', 'framecrc', $target . '.frames' ), $timeout );
		$seconds = count( preg_grep( '/^[^#]/', (array) file( $dir . '/' . $target . '.frames' ) ) ) / 25;
		if ( ! $seconds ) {
			throw new RenderException( 'The clip has no picture.' );
		}
		$mux = function ( array $sound, string $stream ) use ( $dir, $target, $seconds, $timeout ): void {
			$this->ffmpeg(
				$dir,
				array_merge(
					array( '-i', $target . '-picture.mp4' ),
					$sound,
					array( '-map', '0:v', '-map', $stream, '-af', self::SOUND . ',apad' ),
					array( '-c:v', 'copy', '-c:a', 'aac', '-b:a', '160k', '-t', sprintf( '%.3F', $seconds ), $target . '.mp4' )
				),
				$timeout
			);
		};
		try {
			$mux( array_merge( array( '-protocol_whitelist', 'file,pipe' ), $this->clip_input( $name ) ), '1:a:0' );
		} catch ( RenderException $error ) {
			// A clip without sound gets silence.
			$mux( array( '-f', 'lavfi', '-i', 'anullsrc=r=48000:cl=stereo' ), '1:a' );
		}
		return $seconds;
	}

	/**
	 * Joins clips and episode into media.mp4.
	 *
	 * @param string               $dir      Folder.
	 * @param string[]             $videos   Names in $dir, in order.
	 * @param array<string,string> $metadata Tags of the file.
	 * @param int                  $timeout  Seconds.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function join( string $dir, array $videos, array $metadata, int $timeout ): void {
		$inputs = array();
		$graph  = '';
		$pads   = '';
		foreach ( $videos as $number => $video ) {
			array_push( $inputs, '-protocol_whitelist', 'file,pipe', '-i', $video );
			$graph .= "[$number:v]setsar=1,fps=25[v$number];[$number:a]" . self::SOUND . "[a$number];";
			$pads  .= "[v$number][a$number]";
		}
		$this->ffmpeg(
			$dir,
			array_merge(
				$inputs,
				array( '-filter_complex', $graph . $pads . 'concat=n=' . count( $videos ) . ':v=1:a=1[v][a]', '-map', '[v]', '-map', '[a]', '-map_metadata', '-1' ),
				array( '-c:v', 'libx264', '-preset', 'veryfast', '-tune', 'stillimage', '-crf', '23' ),
				array( '-c:a', 'aac', '-ar', '48000', '-b:a', '128k', '-movflags', '+faststart+use_metadata_tags' ),
				$this->tags( $metadata ),
				array( 'media.mp4' )
			),
			$timeout
		);
	}

	/**
	 * Input arguments of a clip or jingle.
	 *
	 * @param string $name Name with a known ending.
	 * @return string[]
	 */
	private function clip_input( string $name ): array {
		$reader = self::READERS[ strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ] ?? 'mp4';
		return array( '-f', $reader, '-t', (string) self::CLIP_SECONDS, '-i', $name );
	}

	/**
	 * A colour as ffmpeg takes it; anything else gives the default.
	 *
	 * @param string $value    #rrggbb.
	 * @param string $fallback Default.
	 */
	private static function color( string $value, string $fallback ): string {
		return preg_match( '/^#[0-9a-f]{6}$/i', $value ) ? '0x' . substr( $value, 1 ) : $fallback;
	}

	/**
	 * MP3 of the audio.
	 *
	 * @param string               $dir      Folder with audio.wav.
	 * @param array<string,string> $metadata Tags of the file.
	 * @param int                  $timeout  Seconds.
	 * @return string Name of the file in $dir.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function mp3( string $dir, array $metadata, int $timeout ): string {
		$this->ffmpeg(
			$dir,
			array_merge( array( '-i', 'audio.wav', '-c:a', 'libmp3lame', '-b:a', '128k' ), $this->tags( $metadata ), array( 'media.mp3' ) ),
			$timeout
		);
		return 'media.mp3';
	}

	/**
	 * Runs ffmpeg in the folder.
	 *
	 * @param string   $dir       Folder.
	 * @param string[] $arguments Arguments.
	 * @param int      $timeout   Seconds.
	 */
	private function ffmpeg( string $dir, array $arguments, int $timeout ): void {
		$this->process->run( array_merge( array( $this->host->ffmpeg() ), self::BASE, $arguments ), $timeout, $dir );
	}

	/**
	 * One -metadata pair per tag.
	 *
	 * @param array<string,string> $metadata Tags.
	 * @return string[]
	 */
	private function tags( array $metadata ): array {
		$arguments = array();
		foreach ( $metadata as $key => $value ) {
			array_push( $arguments, '-metadata', $key . '=' . $value );
		}
		return $arguments;
	}
}
