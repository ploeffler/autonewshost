<?php
/**
 * Text for speech.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

use Autonewshost\I18n\Language;
use Autonewshost\I18n\Profile;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites written text so that a speech engine can read it: no brackets, addresses,
 * digits, abbreviations or special signs.
 */
final class Normalizer {

	private const MONTHS = array(
		'de' => array(
			1 => 'Januar',
			'Februar',
			'März',
			'April',
			'Mai',
			'Juni',
			'Juli',
			'August',
			'September',
			'Oktober',
			'November',
			'Dezember',
		),
		'en' => array(
			1 => 'January',
			'February',
			'March',
			'April',
			'May',
			'June',
			'July',
			'August',
			'September',
			'October',
			'November',
			'December',
		),
	);

	// Written form => spoken form. Matched as whole words, case-sensitive.
	private const ABBREVIATIONS = array(
		'de' => array(
			'z. B.' => 'zum Beispiel',
			'z.B.'  => 'zum Beispiel',
			'd. h.' => 'das heißt',
			'd.h.'  => 'das heißt',
			'u. a.' => 'unter anderem',
			'u.a.'  => 'unter anderem',
			'bzw.'  => 'beziehungsweise',
			'ca.'   => 'circa',
			'rd.'   => 'rund',
			'usw.'  => 'und so weiter',
			'etc.'  => 'und so weiter',
			'inkl.' => 'inklusive',
			'ggf.'  => 'gegebenenfalls',
			'vgl.'  => 'vergleiche',
			'Dr.'   => 'Doktor',
			'Prof.' => 'Professor',
			'Mag.'  => 'Magister',
			'Nr.'   => 'Nummer',
			'St.'   => 'Sankt',
			'Mio.'  => 'Millionen',
			'Mrd.'  => 'Milliarden',
			'km/h'  => 'Kilometer pro Stunde',
			'km²'   => 'Quadratkilometer',
			'km'    => 'Kilometer',
			'm²'    => 'Quadratmeter',
			'cm'    => 'Zentimeter',
			'mm'    => 'Millimeter',
			'kg'    => 'Kilogramm',
			'MW'    => 'Megawatt',
			'GW'    => 'Gigawatt',
			'kWh'   => 'Kilowattstunden',
			'°C'    => 'Grad Celsius',
			'°'     => 'Grad',
			'%'     => 'Prozent',
			'‰'     => 'Promille',
			'€'     => 'Euro',
			'EUR'   => 'Euro',
			'$'     => 'Dollar',
			'USD'   => 'Dollar',
			'£'     => 'Pfund',
			'CHF'   => 'Franken',
			'§§'    => 'Paragrafen',
			'§'     => 'Paragraf',
			'&'     => 'und',
			'+'     => 'plus',
			'='     => 'gleich',
			'×'     => 'mal',
			'±'     => 'plus minus',
		),
		'en' => array(
			'e.g.'    => 'for example',
			'i.e.'    => 'that is',
			'approx.' => 'approximately',
			'etc.'    => 'and so on',
			'vs.'     => 'versus',
			'Dr.'     => 'Doctor',
			'Prof.'   => 'Professor',
			'Mr.'     => 'Mister',
			'Mrs.'    => 'Missus',
			'No.'     => 'number',
			'St.'     => 'Saint',
			'bn'      => 'billion',
			'mn'      => 'million',
			'km/h'    => 'kilometres per hour',
			'mph'     => 'miles per hour',
			'km²'     => 'square kilometres',
			'km'      => 'kilometres',
			'm²'      => 'square metres',
			'cm'      => 'centimetres',
			'mm'      => 'millimetres',
			'kg'      => 'kilograms',
			'MW'      => 'megawatts',
			'GW'      => 'gigawatts',
			'kWh'     => 'kilowatt hours',
			'°C'      => 'degrees Celsius',
			'°F'      => 'degrees Fahrenheit',
			'°'       => 'degrees',
			'%'       => 'percent',
			'‰'       => 'per mille',
			'€'       => 'euros',
			'EUR'     => 'euros',
			'$'       => 'dollars',
			'USD'     => 'dollars',
			'£'       => 'pounds',
			'CHF'     => 'francs',
			'§§'      => 'sections',
			'§'       => 'section',
			'&'       => 'and',
			'+'       => 'plus',
			'='       => 'equals',
			'×'       => 'times',
			'±'       => 'plus or minus',
		),
	);

	/**
	 * Spoken form of a text.
	 *
	 * @param string $text     Text or HTML.
	 * @param string $language Language code.
	 */
	public static function speakable( string $text, string $language ): string {
		$language = Language::of( $language );
		$text     = self::clean( $text );
		// Other languages keep their figures and abbreviations: the speech engine knows them.
		if ( ! Profile::spells_numbers( $language ) ) {
			return self::tidy( $text );
		}
		$text = self::currencies( $text );
		$text = self::dates( $text, $language );
		$text = self::times( $text, $language );
		$text = self::abbreviations( $text, $language );
		$text = self::numbers( $text, $language );
		return self::tidy( $text );
	}

	/**
	 * Name of a medium as it is said: domain endings are dropped.
	 *
	 * @param string $publisher Name.
	 * @param string $language  de or en.
	 */
	public static function publisher( string $publisher, string $language ): string {
		$name = (string) preg_replace( '#^(https?://)?(www\.)?#i', '', trim( $publisher ) );
		$name = (string) preg_replace( '#\.(at|de|ch|com|org|net|eu|info|uk|co\.uk)(/\S*)?$#i', '', $name );
		return self::speakable( $name, $language );
	}

	/**
	 * Removes markup, addresses, bracketed parts and symbols without a spoken form.
	 *
	 * @param string $text Text.
	 */
	private static function clean( string $text ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- pure function, no WordPress needed.
		$text = strip_tags( (string) preg_replace( '#<(script|style)\b.*?</\1>#is', ' ', $text ) );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( array( "\u{00A0}", "\u{202F}", "\u{2009}" ), ' ', $text );
		$text = (string) preg_replace( '#\S+@\S+\.\p{L}{2,}#u', ' ', $text );
		// An address goes with the words that only point to it.
		$text = (string) preg_replace( '#\\b(?:(?:mehr|weitere|infos?|informationen|details)(?: \\p{L}+)? (?:unter|auf)|see|more (?:at|on)|visit):? (?=https?://|www\\.)\\S+?(?=[.,;:!?]?(?:\\s|$))[.!?]?#iu', ' ', $text );
		$text = (string) preg_replace( '#\b(?:https?://|www\.)[^\s()<>\[\]]*[^\s()<>\[\].,;:!?"\']#iu', ' ', $text );
		$text = (string) preg_replace( '#\b[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)*\.(?:at|de|ch|com|org|net|eu|info)\b(?:/\S*[^\s.,;:!?])?#u', ' ', $text );
		do {
			$text = (string) preg_replace( '#\([^()]*\)|\[[^\[\]]*\]|\{[^{}]*\}#u', ' ', $text, -1, $count );
		} while ( $count > 0 );
		$text = str_replace( array( '(', ')', '[', ']', '{', '}', '<', '>', '*', '_', '#', '|', '~', '^', '`', '\\', '•', '→', '©', '®', '™' ), ' ', $text );
		return (string) preg_replace( '#[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]#u', ' ', $text );
	}

	/**
	 * Puts currency signs behind the amount, as they are said.
	 *
	 * @param string $text Text.
	 */
	private static function currencies( string $text ): string {
		return (string) preg_replace( '#(€|\$|£|\bEUR|\bUSD|\bCHF)\s?(\d+(?:[.,]\d+)*(?:\s?(?:Mio\.|Mrd\.|(?:Millionen|Milliarden|million|billion|bn|mn|m)(?!\p{L})))?)#u', '$2 $1', $text );
	}

	/**
	 * Dates in figures or with a month name.
	 *
	 * @param string $text     Text.
	 * @param string $language de or en.
	 */
	private static function dates( string $text, string $language ): string {
		$months = self::MONTHS[ $language ];
		$say    = static function ( int $day, int $month, int $year, string $before ) use ( $months, $language ): string {
			$suffix = $year ? ' ' . Numbers::year( $year, $language ) : '';
			if ( 'en' === $language ) {
				return $before . $months[ $month ] . ' ' . Numbers::ordinal( $day, 'en' ) . $suffix;
			}
			$n = preg_match( '/\b(am|vom|zum|beim|seit dem|ab dem|bis|den|dem)\s$/iu', $before ) ? 'n' : '';
			return $before . Numbers::ordinal( $day, 'de', $n ) . ' ' . $months[ $month ] . $suffix;
		};
		$lead   = '((?:\b(?:am|vom|zum|beim|seit dem|ab dem|bis|den|dem|der|the)\s)?)';

		// 2026-03-12 and 12.03.2026 or 12.03.
		$text = (string) preg_replace_callback(
			'#' . $lead . '\b(\d{4})-(0?[1-9]|1[0-2])-(0?[1-9]|[12]\d|3[01])\b#iu',
			static fn( array $m ): string => $say( (int) $m[4], (int) $m[3], (int) $m[2], $m[1] ),
			$text
		);
		$text = (string) preg_replace_callback(
			'#' . $lead . '(?<![\d.])(0?[1-9]|[12]\d|3[01])\.(0?[1-9]|1[0-2])\.((?:19|20)\d{2})?(?!\d)#iu',
			static fn( array $m ): string => $say( (int) $m[2], (int) $m[3], (int) ( $m[4] ?? 0 ), $m[1] ),
			$text
		);

		$names = implode( '|', $months );
		if ( 'de' === $language ) {
			return (string) preg_replace_callback(
				'#' . $lead . '(?<![\d.])(0?[1-9]|[12]\d|3[01])\.\s?(' . $names . '|Jänner)\b(\s(?:19|20)\d{2})?#iu',
				static function ( array $m ): string {
					$n = preg_match( '/\b(am|vom|zum|beim|seit dem|ab dem|bis|den|dem)\s$/iu', $m[1] ) ? 'n' : '';
					return $m[1] . Numbers::ordinal( (int) $m[2], 'de', $n ) . ' ' . $m[3] . ( isset( $m[4] ) ? ' ' . Numbers::year( (int) $m[4], 'de' ) : '' );
				},
				$text
			);
		}
		return (string) preg_replace_callback(
			'#\b(' . $names . ')\s(0?[1-9]|[12]\d|3[01])(?:st|nd|rd|th)?\b(?![.,]\d)(,?\s(?:19|20)\d{2})?#u',
			static fn( array $m ): string => $m[1] . ' ' . Numbers::ordinal( (int) $m[2], 'en' ) . ( isset( $m[3] ) ? ' ' . Numbers::year( (int) trim( $m[3], ', ' ), 'en' ) : '' ),
			$text
		);
	}

	/**
	 * Times of day.
	 *
	 * @param string $text     Text.
	 * @param string $language de or en.
	 */
	private static function times( string $text, string $language ): string {
		if ( 'en' === $language ) {
			return (string) preg_replace_callback(
				'#(?<![\d:])([01]?\d|2[0-3]):([0-5]\d)(?!\d)(\s?[ap]\.?m\.?(?!\p{L}))?#iu',
				static function ( array $m ): string {
					$minutes = (int) $m[2];
					$said    = Numbers::words( (int) $m[1], 'en' );
					$said   .= 0 === $minutes ? ( isset( $m[3] ) ? '' : " o'clock" ) : ' ' . ( $minutes < 10 ? 'oh ' : '' ) . Numbers::words( $minutes, 'en' );
					return $said . ( isset( $m[3] ) ? ' ' . ( 'a' === strtolower( trim( $m[3] )[0] ) ? 'a m' : 'p m' ) : '' );
				},
				$text
			);
		}
		return (string) preg_replace_callback(
			'#(?<![\d:.,])([01]?\d|2[0-4])(?::([0-5]\d)(?!\d)(?:\s?Uhr\b)?|\.([0-5]\d)\s?Uhr\b|\s?Uhr\b)#u',
			static function ( array $m ): string {
				$hour    = 1 === (int) $m[1] ? 'ein' : Numbers::words( (int) $m[1], 'de' );
				$minutes = (int) ( ( $m[2] ?? '' ) !== '' ? $m[2] : ( $m[3] ?? 0 ) );
				return $hour . ' Uhr' . ( $minutes ? ' ' . Numbers::words( $minutes, 'de' ) : '' );
			},
			$text
		);
	}

	/**
	 * Abbreviations, units and signs.
	 *
	 * @param string $text     Text.
	 * @param string $language de or en.
	 */
	private static function abbreviations( string $text, string $language ): string {
		foreach ( self::ABBREVIATIONS[ $language ] as $short => $long ) {
			$start = preg_match( '/^\p{L}/u', $short ) ? '(?<![\p{L}])' : '';
			$end   = preg_match( '/\p{L}$/u', $short ) ? '(?![\p{L}])' : '';
			// "usw." and "etc." often end a sentence: the full stop stays then.
			if ( 'etc.' === $short || 'usw.' === $short ) {
				$text = (string) preg_replace( '#' . $start . preg_quote( $short, '#' ) . '(?=\s+\p{Lu}|\s*$)#u', $long . '.', $text );
			}
			$text = (string) preg_replace( '#' . $start . preg_quote( $short, '#' ) . $end . '#u', ' ' . $long . ' ', $text );
		}
		if ( 'en' === $language ) {
			// "5m" and "$5 m" mean million here, not metres.
			$text = (string) preg_replace( '#(?<=\d)\s?m\b#u', ' million', $text );
		}
		return $text;
	}

	/**
	 * All remaining figures.
	 *
	 * @param string $text     Text.
	 * @param string $language de or en.
	 */
	private static function numbers( string $text, string $language ): string {
		$de      = 'de' === $language;
		$group   = $de ? '[. ]' : ',';
		$decimal = $de ? ',' : '.';

		// Ordinals.
		if ( $de ) {
			$text = (string) preg_replace_callback(
				'#\b(der|die|das|den|dem|des|am|im|zum|zur|vom|beim)\s(\d{1,3})\.(?=\s+\p{L})#iu',
				static fn( array $m ): string => $m[1] . ' ' . Numbers::ordinal( (int) $m[2], 'de', preg_match( '/^(der|die|das)$/i', $m[1] ) ? '' : 'n' ),
				$text
			);
		} else {
			$text = (string) preg_replace_callback(
				'#(?<!\d)(\d{1,6})(?:st|nd|rd|th)\b#iu',
				static fn( array $m ): string => Numbers::ordinal( (int) $m[1], 'en' ),
				$text
			);
		}

		// Scores and ratios, ranges, negative numbers.
		$text = (string) preg_replace( '#(?<=\d):(?=\d)#', $de ? ' zu ' : ' to ', $text );
		$text = (string) preg_replace( '#(?<=\d)\s?[–—-]\s?(?=\d)#u', $de ? ' bis ' : ' to ', $text );
		$text = (string) preg_replace( '#(?<![\p{L}\p{N}])[-−](?=\d)#u', 'minus ', $text );

		$text = (string) preg_replace_callback(
			'#\d{1,3}(?:' . $group . '\d{3})+(?!\d)(?:' . preg_quote( $decimal, '#' ) . '\d+)?|\d+(?:[.,]\d+)*#u',
			static function ( array $m ) use ( $de, $group, $decimal, $language ): string {
				$number  = $m[0];
				$grouped = (bool) preg_match( '#^\d{1,3}(?:' . $group . '\d{3})+(?!\d)#', $number );
				$parts   = explode( $decimal, $number );
				$whole   = (string) preg_replace( '#' . $group . '#', '', $parts[0] );
				if ( count( $parts ) > 2 || preg_match( '#\D#', $whole ) ) {
					// Version numbers and the like: every group on its own.
					return implode(
						$de ? ' Punkt ' : ' point ',
						array_map( static fn( string $p ): string => self::integer( $p, $language ), preg_split( '#[.,]#', $number ) )
					);
				}
				if ( isset( $parts[1] ) ) {
					$digits = array_map( static fn( string $d ): string => Numbers::words( (int) $d, $language ), str_split( $parts[1] ) );
					return self::integer( $whole, $language ) . ( $de ? ' Komma ' : ' point ' ) . implode( ' ', $digits );
				}
				if ( ! $grouped && 4 === strlen( $whole ) && $whole >= '1500' && $whole < '2100' ) {
					return Numbers::year( (int) $whole, $language );
				}
				return self::integer( $whole, $language );
			},
			// Letters and figures are said apart: "A380", "G7".
			(string) preg_replace( '#(?<=\p{L})(?=\d)|(?<=\d)(?=\p{L})#u', ' ', $text )
		);
		// "eins Millionen" is said "eine Million".
		if ( $de ) {
			$text = (string) preg_replace( '#\beins (Million|Milliarde)(?:en)?\b#u', 'eine $1', $text );
			$text = (string) preg_replace( '#\beins (Prozent|Euro|Dollar|Kilometer|Meter|Grad)\b#u', 'ein $1', $text );
		}
		return $text;
	}

	/**
	 * Whole number from its figures; very long or zero-led ones are read digit by digit.
	 *
	 * @param string $digits   Figures.
	 * @param string $language de or en.
	 */
	private static function integer( string $digits, string $language ): string {
		if ( strlen( $digits ) > 12 || ( strlen( $digits ) > 1 && '0' === $digits[0] ) ) {
			return implode( ' ', array_map( static fn( string $d ): string => Numbers::words( (int) $d, $language ), str_split( $digits ) ) );
		}
		return Numbers::words( (int) $digits, $language );
	}

	/**
	 * Spacing and punctuation.
	 *
	 * @param string $text Text.
	 */
	private static function tidy( string $text ): string {
		$text = (string) preg_replace( '#(?<=\p{L})/(?=\p{L})#u', ' ', $text );
		$text = str_replace( '/', ' ', $text );
		$text = (string) preg_replace( '#\s[–—-]\s#u', ', ', $text );
		$text = (string) preg_replace( '#\s+#u', ' ', $text );
		$text = (string) preg_replace( '# (?=[.,;:!?](?:\s|$|["“”»]))#u', '', $text );
		$text = (string) preg_replace( '#([,;:])(?:\s?[,;:])+#u', '$1', $text );
		$text = (string) preg_replace( '#[,;:](?=[.!?])#u', '', $text );
		$text = (string) preg_replace( '#(?<!\.)\.\.(?!\.)#', '.', $text );
		return trim( $text, " \t\n\r,;:" );
	}
}
