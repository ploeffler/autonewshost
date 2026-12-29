<?php
/**
 * Dates in a text that are still to come.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

defined( 'ABSPATH' ) || exit;

/**
 * Knows dates in figures and with the name of a month. "On Friday" is left out: nobody can
 * tell which Friday a report meant.
 */
final class Dates {

	/**
	 * A date without a year counts as coming only within this time; later it is more likely
	 * to be long past.
	 */
	private const NEAR = 90 * 86400;

	private const MONTHS = array(
		'de' => array( 'januar|jänner', 'februar|feber', 'märz', 'april', 'mai', 'juni', 'juli', 'august', 'september', 'oktober', 'november', 'dezember' ),
		'en' => array( 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december' ),
		'fr' => array( 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre' ),
		'es' => array( 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' ),
		'it' => array( 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre' ),
	);

	/**
	 * Sentences with a date after a day.
	 *
	 * @param string $text     Text.
	 * @param string $language Result of Language::of().
	 * @param int    $now      Unix time.
	 * @return string[] Each sentence once.
	 */
	public static function sentences( string $text, string $language, int $now ): array {
		// "12. März" and "12.03." do not end a sentence.
		$parts = preg_split( '/(?<=[.!?])(?<!\d\.)\s+|\n+/u', $text );
		return array_values(
			array_unique(
				array_filter(
					array_map( 'trim', $parts ? $parts : array() ),
					static fn( string $sentence ): bool => array() !== self::coming( $sentence, $language, $now )
				)
			)
		);
	}

	/**
	 * Days after the current one that a text names.
	 *
	 * @param string $text     Text.
	 * @param string $language Result of Language::of().
	 * @param int    $now      Unix time.
	 * @return string[] Month and day, "03-12".
	 */
	public static function coming( string $text, string $language, int $now ): array {
		$found = array();
		preg_match_all( '/(?<!\d)(\d{4})-(\d{2})-(\d{2})(?!\d)/', $text, $iso, PREG_SET_ORDER );
		foreach ( $iso as $m ) {
			$found[] = array( (int) $m[3], (int) $m[2], (int) $m[1] );
		}
		preg_match_all( '/(?<![\d.])(\d{1,2})\.\s?(\d{1,2})\.(?:\s?(\d{4}))?(?!\d)/', $text, $figures, PREG_SET_ORDER );
		foreach ( $figures as $m ) {
			$found[] = array( (int) $m[1], (int) $m[2], (int) ( $m[3] ?? 0 ) );
		}
		foreach ( self::MONTHS[ $language ] ?? array() as $i => $name ) {
			preg_match_all( '/(?<!\d)(\d{1,2})(?:\.|er|st|nd|rd|th)?\s(?:de\s|of\s)?(?:' . $name . ')(?!\p{L})(?:,?\s(?:de\s|del\s)?(\d{4}))?/iu', $text, $after, PREG_SET_ORDER );
			foreach ( $after as $m ) {
				$found[] = array( (int) $m[1], $i + 1, (int) ( $m[2] ?? 0 ) );
			}
			if ( 'en' === $language ) {
				preg_match_all( '/(?<!\p{L})' . $name . '\s(\d{1,2})(?:st|nd|rd|th)?(?!\d)(?:,?\s(\d{4}))?/iu', $text, $before, PREG_SET_ORDER );
				foreach ( $before as $m ) {
					$found[] = array( (int) $m[1], $i + 1, (int) ( $m[2] ?? 0 ) );
				}
			}
		}

		$today = gmdate( 'Y-m-d', $now );
		$year  = (int) gmdate( 'Y', $now );
		$last  = gmdate( 'Y-m-d', $now + self::NEAR );
		$days  = array();
		foreach ( $found as list( $day, $month, $in ) ) {
			foreach ( $in ? array( $in ) : array( $year, $year + 1 ) as $candidate ) {
				$date = sprintf( '%04d-%02d-%02d', $candidate, $month, $day );
				if ( checkdate( $month, $day, $candidate ) && $date > $today && ( $in || $date <= $last ) ) {
					$days[] = sprintf( '%02d-%02d', $month, $day );
				}
			}
		}
		return array_values( array_unique( $days ) );
	}
}
