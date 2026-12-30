<?php
/**
 * Subtitles that come with an own video.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Video;

use Autonewshost\Admin\NewsroomGuard;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- small local text files.

/**
 * Reads SubRip and WebVTT into plain cues and writes WebVTT again, so that styles, positions,
 * markup and anything else in an uploaded file never reach a page or a program.
 */
final class Subtitles {

	private const TIME = '(?:(\d{1,3}):)?([0-5]?\d):([0-5]\d)[.,](\d{3})';

	/**
	 * Reads an uploaded file.
	 *
	 * @param string $path    File.
	 * @param string $name    Name it was sent with.
	 * @param float  $seconds Length of the video.
	 * @return string|\WP_Error WebVTT.
	 */
	public static function convert( string $path, string $name, float $seconds ) {
		if ( ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), array( 'vtt', 'srt' ), true ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose subtitles in the format VTT or SRT.', 'autonewshost' ) ) );
		}
		if ( ! is_file( $path ) || filesize( $path ) > Limits::SUBTITLE_BYTES ) {
			return NewsroomGuard::invalid( array( __( 'The subtitle file must not be larger than 1 MB.', 'autonewshost' ) ) );
		}
		$text = (string) file_get_contents( $path );
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			return NewsroomGuard::invalid( array( __( 'The subtitle file must be saved as UTF-8.', 'autonewshost' ) ) );
		}
		$cues = self::parse( $text );
		if ( ! $cues ) {
			return NewsroomGuard::invalid( array( __( 'No subtitles were found in the file.', 'autonewshost' ) ) );
		}
		if ( end( $cues )['start'] >= $seconds ) {
			return NewsroomGuard::invalid( array( __( 'The subtitles are longer than the video, so they belong to another one.', 'autonewshost' ) ) );
		}
		$vtt = "WEBVTT\n";
		foreach ( $cues as $cue ) {
			$vtt .= "\n" . self::time( $cue['start'] ) . ' --> ' . self::time( min( $cue['end'], $seconds ) ) . "\n" . htmlspecialchars( $cue['text'], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . "\n";
		}
		return $vtt;
	}

	/**
	 * Cues of a text, by start.
	 *
	 * @param string $text SubRip or WebVTT.
	 * @return array<int,array{start:float,end:float,text:string}> Seconds, and plain text with line breaks.
	 */
	public static function parse( string $text ): array {
		$cues = array();
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) preg_replace( '/^\xEF\xBB\xBF/', '', $text ) );
		foreach ( (array) preg_split( '/\n[ \t]*\n/', $text ) as $block ) {
			// The number or name of a cue may stand before its times; notes and styles have none.
			if ( ! preg_match( '/^\s*(?:[^\n]*\n)?[ \t]*' . self::TIME . '[ \t]+-->[ \t]+' . self::TIME . '[^\n]*(?:\n(.*))?$/s', (string) $block, $m ) ) {
				continue;
			}
			$start = self::seconds( array_slice( $m, 1, 4 ) );
			$end   = self::seconds( array_slice( $m, 5, 4 ) );
			$lines = html_entity_decode( (string) preg_replace( '/<[^>\n]*>|\{\\\\[^}\n]*\}/', '', $m[9] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$lines = array_filter( array_map( static fn( string $line ): string => trim( (string) preg_replace( '/[\p{Cc}\s]+/u', ' ', $line ) ), explode( "\n", $lines ) ), 'strlen' );
			if ( $end > $start && $lines ) {
				$cues[] = array(
					'start' => $start,
					'end'   => $end,
					'text'  => implode( "\n", $lines ),
				);
			}
		}
		usort( $cues, static fn( array $a, array $b ): int => $a['start'] <=> $b['start'] );
		return $cues;
	}

	/**
	 * Seconds of a matched time.
	 *
	 * @param string[] $parts Hours, minutes, seconds, thousandths.
	 */
	private static function seconds( array $parts ): float {
		return (int) $parts[0] * 3600 + (int) $parts[1] * 60 + (int) $parts[2] + (int) $parts[3] / 1000;
	}

	/**
	 * A time as WebVTT writes it.
	 *
	 * @param float $seconds Seconds.
	 */
	private static function time( float $seconds ): string {
		$ms = (int) round( $seconds * 1000 );
		return sprintf( '%02d:%02d:%02d.%03d', intdiv( $ms, 3600000 ), intdiv( $ms, 60000 ) % 60, intdiv( $ms, 1000 ) % 60, $ms % 1000 );
	}
}
