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
	 * Time line of a cue.
	 */
	private const TIME = '/^\s*(?:(\d+):)?(\d{1,2}):(\d{2})[.,](\d{1,3})\s*-->/';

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
				if ( preg_match( self::TIME, $line, $time ) ) {
					$cues[] = array(
						'start' => self::seconds( $time ),
						'text'  => html_entity_decode( implode( ' ', array_slice( $lines, $i + 1 ) ), ENT_QUOTES, 'UTF-8' ),
					);
					break;
				}
			}
		}
		return $cues;
	}

	/**
	 * Without the cues of own videos: what is said there is no story, even if it has the same words.
	 *
	 * @param array<int,array{start:float,text:string}> $cues   Result of cues().
	 * @param array<int,array<string,mixed>>            $videos Entries with `start` and `end`, see Render\Core\OwnVideos::shown().
	 * @return array<int,array{start:float,text:string}>
	 */
	public static function spoken( array $cues, array $videos ): array {
		foreach ( $videos as $video ) {
			if ( isset( $video['start'] ) ) {
				$cues = array_filter( $cues, static fn( array $cue ): bool => $cue['start'] < $video['start'] - 0.002 || $cue['start'] > $video['end'] - 0.002 );
			}
		}
		return array_values( $cues );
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
	 * A VTT file that names the speaker in the cue where somebody else begins, unless the
	 * renderer has written the name there already.
	 *
	 * @param string                                          $content File content.
	 * @param array<int,array{name:string,start:float|null}> $turns   Speakers in order, null if their begin is not known.
	 */
	public static function name( string $content, array $turns ): string {
		$lines = explode( "\n", str_replace( "\r", '', $content ) );
		foreach ( $lines as $i => $line ) {
			if ( ! isset( $lines[ $i + 1 ] ) || ! preg_match( self::TIME, $line, $time ) ) {
				continue;
			}
			foreach ( $turns as $turn ) {
				if ( null !== $turn['start'] && abs( $turn['start'] - self::seconds( $time ) ) < 0.0005 ) {
					// "<" and "&" start markup in cue text; WordPress may have stored the name with entities.
					$name = html_entity_decode( $turn['name'], ENT_QUOTES, 'UTF-8' );
					if ( ! self::names( $lines[ $i + 1 ], $name ) ) {
						$lines[ $i + 1 ] = str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $name ) . ': ' . $lines[ $i + 1 ];
					}
					break;
				}
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Whether the text of a cue begins with the name of its speaker, with or without the
	 * remark in brackets, or has it as a voice tag.
	 *
	 * @param string $line First line of the cue.
	 * @param string $name Name as shown to the audience.
	 */
	private static function names( string $line, string $name ): bool {
		if ( preg_match( '/^\s*<v[ .]/', $line ) ) {
			return true;
		}
		$bare = static fn( string $text ): string => trim( (string) preg_replace( '/\s*\([^()]*\)\s*$/u', '', $text ) );
		$name = $bare( $name );
		// Not up to the first colon: a name may contain one.
		$text = trim( html_entity_decode( (string) preg_replace( '/<[^>]*>/', '', $line ), ENT_QUOTES, 'UTF-8' ) );
		return '' !== $name && 1 === preg_match( '/^' . preg_quote( $name, '/' ) . '\s*(?:\([^()]*\))?\s*:/u', $text );
	}

	/**
	 * Start of a cue in seconds.
	 *
	 * @param string[] $time Match of self::TIME.
	 */
	private static function seconds( array $time ): float {
		return (int) $time[1] * 3600 + (int) $time[2] * 60 + (int) $time[3] + (float) ( '0.' . $time[4] );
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
