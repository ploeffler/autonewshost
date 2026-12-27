<?php
/**
 * Chapter marks from the subtitles.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

defined( 'ABSPATH' ) || exit;

/**
 * The renderer times the subtitles from the speech itself, so the cue in which a story
 * begins is where its chapter begins. No subtitles, no chapter marks.
 */
final class Chapters {

	/**
	 * Characters of a story that have to be found.
	 */
	private const NEEDLE = 40;

	/**
	 * Cues of a VTT or SRT file.
	 *
	 * @param string $content File content.
	 * @return array<int,array{start:float,text:string}>
	 */
	public static function cues( string $content ): array {
		$cues = array();
		foreach ( preg_split( '/\n{2,}/', str_replace( "\r", '', $content ) ) as $block ) {
			$lines = explode( "\n", trim( $block ) );
			foreach ( $lines as $i => $line ) {
				if ( preg_match( '/^\s*(?:(\d+):)?(\d{1,2}):(\d{2})[.,](\d{1,3})\s*-->/', $line, $time ) ) {
					$cues[] = array(
						'start' => (int) $time[1] * 3600 + (int) $time[2] * 60 + (int) $time[3] + (float) ( '0.' . $time[4] ),
						'text'  => html_entity_decode( implode( ' ', array_slice( $lines, $i + 1 ) ), ENT_QUOTES, 'UTF-8' ),
					);
					break;
				}
			}
		}
		return $cues;
	}

	/**
	 * Start of each story in seconds, searched in order.
	 *
	 * @param array<int,array{start:float,text:string}> $cues    Result of cues().
	 * @param string[]                                  $stories Spoken texts in order.
	 * @return array<int,float|null> Null where the story was not found.
	 */
	public static function starts( array $cues, array $stories ): array {
		$all     = '';
		$offsets = array();
		foreach ( $cues as $cue ) {
			$offsets[ strlen( $all ) ] = $cue['start'];
			$all                      .= self::plain( $cue['text'] );
		}
		$from   = 0;
		$starts = array();
		foreach ( $stories as $key => $story ) {
			$needle = function_exists( 'mb_substr' )
				? mb_substr( self::plain( $story ), 0, self::NEEDLE, 'UTF-8' )
				: substr( self::plain( $story ), 0, self::NEEDLE );
			$at     = '' === $needle ? false : strpos( $all, $needle, $from );
			if ( false === $at ) {
				$starts[ $key ] = null;
				continue;
			}
			$start = 0.0;
			foreach ( $offsets as $offset => $time ) {
				if ( $offset > $at ) {
					break;
				}
				$start = $time;
			}
			$starts[ $key ] = $start;
			$from           = $at + strlen( $needle );
		}
		return $starts;
	}

	/**
	 * Letters and digits only, so line breaks and punctuation do not matter.
	 *
	 * @param string $text Text.
	 */
	private static function plain( string $text ): string {
		return (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $text );
	}
}
