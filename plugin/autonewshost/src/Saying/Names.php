<?php
/**
 * Names of people in a saying.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

defined( 'ABSPATH' ) || exit;

/**
 * Models invent quotations and hang them on people who never said them, and a saying that names a
 * person carries rights of that person. A saying with a name of a person therefore never goes on
 * air. This is a plain word check on capitalisation, not a list of names: it holds back what looks
 * like a name and lets the person who releases sayings decide about the rest.
 */
final class Names {

	/**
	 * Capitalised words that are no names of people.
	 */
	private const COMMON = array(
		'montag',
		'dienstag',
		'mittwoch',
		'donnerstag',
		'freitag',
		'samstag',
		'sonntag',
		'januar',
		'februar',
		'märz',
		'april',
		'mai',
		'juni',
		'juli',
		'august',
		'september',
		'oktober',
		'november',
		'dezember',
		'frühling',
		'sommer',
		'herbst',
		'winter',
		'weihnachten',
		'ostern',
		'bauernregel',
		'sprichwort',
		'mundart',
		'dialekt',
		'gott',
		'herr',
		'frau',
		'himmel',
		'erde',
		'sonne',
		'mond',
		'regen',
		'schnee',
		'wind',
		'gewitter',
		'morgen',
		'abend',
		'nacht',
		'jahr',
		'tag',
		'woche',
	);

	/**
	 * Words that name who said it, followed by the name.
	 */
	private const ATTRIBUTION = 'nach|laut|sagt|sagte|sagen|meint|meinte|schrieb|schreibt|zitiert|zufolge';

	/**
	 * The words in the text that look like a name of a person.
	 *
	 * @param string $text Text.
	 * @return string[] Empty when there is likely no name in it.
	 */
	public static function found( string $text ): array {
		$text  = trim( $text );
		$found = array();
		$tests = array(
			// A word that names who said it, then the name.
			'/(?<![\p{L}])(?:' . self::ATTRIBUTION . ')\s+(\p{Lu}[\p{L}\-]+)/u',
			// A name after a dash, the way a quotation names its author.
			'/[—–]\s*(\p{Lu}[\p{L}\-]+)/u',
			// A name before a colon, the way a quotation is introduced.
			'/(?:^|[.!?:„“"»(]\s*)(\p{Lu}[\p{L}\-]+)\s*:/u',
			// Two capitalised words in a row, the shape of a first and a last name.
			'/(\p{Lu}[\p{L}\-]+)\s+(\p{Lu}[\p{L}\-]+)/u',
		);
		foreach ( $tests as $number => $pattern ) {
			if ( ! preg_match_all( $pattern, $text, $matches, PREG_SET_ORDER ) ) {
				continue;
			}
			foreach ( $matches as $match ) {
				$words = array_slice( $match, 1 );
				if ( 3 === $number && self::common( $words[0] ) ) {
					continue;
				}
				if ( 3 === $number && self::common( $words[1] ) ) {
					continue;
				}
				foreach ( $words as $word ) {
					if ( ! self::common( $word ) && ! in_array( $word, $found, true ) ) {
						$found[] = $word;
					}
				}
			}
		}
		return $found;
	}

	/**
	 * Whether the text likely names no person.
	 *
	 * @param string $text Text.
	 */
	public static function none( string $text ): bool {
		return array() === self::found( $text );
	}

	/**
	 * Whether a capitalised word is a common noun and no name.
	 *
	 * @param string $word Word.
	 */
	private static function common( string $word ): bool {
		return in_array( mb_strtolower( $word, 'UTF-8' ), self::COMMON, true );
	}
}
