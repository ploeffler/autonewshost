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
	 * @return string Name of the file in $dir.
	 * @throws RenderException If ffmpeg fails.
	 */
	public function video( string $dir, string $title, string $overlay, array $metadata, float $seconds, int $timeout ): string {
		if ( ! copy( $this->host->font(), $dir . '/font.ttf' ) ) {
			throw new RenderException( 'The font cannot be read.' );
		}
		file_put_contents( $dir . '/title.txt', implode( "\n", array_slice( Text::lines( $title, 40 ), 0, 3 ) ) );
		file_put_contents( $dir . '/overlay.txt', $overlay );
		$text   = 'drawtext=fontfile=font.ttf:expansion=none:fontcolor=white';
		$filter = $text . ':textfile=title.txt:fontsize=48:line_spacing=16:x=(w-text_w)/2:y=(h-text_h)/2,'
			. $text . ':textfile=overlay.txt:fontsize=26:box=1:boxcolor=black@0.7:boxborderw=12:x=w-text_w-36:y=h-text_h-36';
		$this->ffmpeg(
			$dir,
			array_merge(
				array( '-f', 'lavfi', '-i', 'color=c=0x0b1322:s=1280x720:r=5', '-protocol_whitelist', 'file,pipe', '-i', 'audio.wav' ),
				array( '-vf', $filter . ',format=yuv420p', '-map', '0:v', '-map', '1:a' ),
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
