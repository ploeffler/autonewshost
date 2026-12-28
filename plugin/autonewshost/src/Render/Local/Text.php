<?php
/**
 * Sentences and subtitle lines.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

defined( 'ABSPATH' ) || exit;

/**
 * Splits like worker/anh_render/subtitles.py. Each sentence is spoken on its own, so its
 * time in the audio is known without any speech recognition.
 */
final class Text {

	private const ABBREVIATION = '/^(?:\d+\.|\p{L}\.|(?:bzw|ca|vgl|usw|etc|inkl|exkl|evtl|ggf|bspw|sog|u\.a|z\.B|Nr|Dr|Prof|St|Mio|Mrd|Abs|Art|Jh|Jän|Feb|Okt|Nov|Dez|Std|Min|Mag|Ing)\.)$/iu';

	/**
	 * Sentences as spoken.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function sentences( string $text ): array {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( '' === $text ) {
			return array();
		}
		$parts   = preg_split( '/(?<=[.!?…]|[.!?…]["»“”\')]) /u', $text );
		$result  = array();
		$pending = '';
		foreach ( $parts as $part ) {
			if ( '' !== $pending ) {
				$words = explode( ' ', $pending );
				// Ordinals, single letters and known or lower-case abbreviations go on.
				if ( preg_match( self::ABBREVIATION, (string) end( $words ) ) || preg_match( '/^\p{Ll}/u', $part ) ) {
					$pending .= ' ' . $part;
					continue;
				}
				$result[] = $pending;
			}
			$pending = $part;
		}
		$result[] = $pending;
		return $result;
	}

	/**
	 * Lines of at most $width characters; a longer word keeps its own line.
	 *
	 * @param string $text  Text.
	 * @param int    $width Characters.
	 * @return string[]
	 */
	public static function lines( string $text, int $width = 42 ): array {
		$lines = array();
		$line  = '';
		foreach ( explode( ' ', trim( (string) preg_replace( '/\s+/u', ' ', $text ) ) ) as $word ) {
			if ( '' !== $line && mb_strlen( $line . ' ' . $word ) > $width ) {
				$lines[] = $line;
				$line    = $word;
			} else {
				$line = '' === $line ? $word : $line . ' ' . $word;
			}
		}
		if ( '' !== $line ) {
			$lines[] = $line;
		}
		return $lines;
	}

	/**
	 * WebVTT file from spoken sentences; a long sentence shares its time by length.
	 *
	 * @param array<int,array{start:float,end:float,text:string}> $spoken Sentences.
	 * @param bool                                                $top    Whether the cues show at the top.
	 */
	public static function vtt( array $spoken, bool $top = false ): string {
		$vtt = "WEBVTT\n\n";
		foreach ( $spoken as $sentence ) {
			$cues  = array_map( static fn( array $pair ): string => implode( "\n", $pair ), array_chunk( self::lines( $sentence['text'] ), 2 ) );
			$total = max( 1, array_sum( array_map( 'mb_strlen', $cues ) ) );
			$time  = $sentence['start'];
			foreach ( $cues as $cue ) {
				$end = min( $sentence['end'], $time + ( $sentence['end'] - $sentence['start'] ) * mb_strlen( $cue ) / $total );
				// "<" and "&" start markup in cue text.
				$vtt .= self::stamp( $time ) . ' --> ' . self::stamp( $end ) . ( $top ? ' line:0' : '' ) . "\n" . str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $cue ) . "\n\n";
				$time = $end;
			}
		}
		return $vtt;
	}

	/**
	 * Time as 00:00:00.000.
	 *
	 * @param float $seconds Seconds.
	 */
	private static function stamp( float $seconds ): string {
		$ms = (int) round( $seconds * 1000 );
		return sprintf( '%02d:%02d:%02d.%03d', intdiv( $ms, 3600000 ), intdiv( $ms, 60000 ) % 60, intdiv( $ms, 1000 ) % 60, $ms % 1000 );
	}
}
