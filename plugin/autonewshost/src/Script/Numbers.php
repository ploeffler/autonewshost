<?php
/**
 * Numbers as words.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

defined( 'ABSPATH' ) || exit;

/**
 * Spells numbers in German and English, and reads them back.
 */
final class Numbers {

	private const DE_ONES = array( 'null', 'eins', 'zwei', 'drei', 'vier', 'fünf', 'sechs', 'sieben', 'acht', 'neun', 'zehn', 'elf', 'zwölf', 'dreizehn', 'vierzehn', 'fünfzehn', 'sechzehn', 'siebzehn', 'achtzehn', 'neunzehn' );
	private const DE_TENS = array(
		2 => 'zwanzig',
		'dreißig',
		'vierzig',
		'fünfzig',
		'sechzig',
		'siebzig',
		'achtzig',
		'neunzig',
	);
	private const EN_ONES = array( 'zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen' );
	private const EN_TENS = array(
		2 => 'twenty',
		'thirty',
		'forty',
		'fifty',
		'sixty',
		'seventy',
		'eighty',
		'ninety',
	);

	private const EN_ORDINALS = array(
		'one'    => 'first',
		'two'    => 'second',
		'three'  => 'third',
		'five'   => 'fifth',
		'eight'  => 'eighth',
		'nine'   => 'ninth',
		'twelve' => 'twelfth',
	);

	/**
	 * Cardinal number.
	 *
	 * @param int    $n        Number.
	 * @param string $language de or en.
	 */
	public static function words( int $n, string $language ): string {
		if ( $n < 0 ) {
			return 'minus ' . self::words( -$n, $language );
		}
		return 'en' === $language ? self::en( $n ) : self::de( $n );
	}

	/**
	 * Ordinal number. German ordinals end in "te" plus the given ending.
	 *
	 * @param int    $n        Positive number.
	 * @param string $language de or en.
	 * @param string $ending   German inflection, e.g. "n".
	 */
	public static function ordinal( int $n, string $language, string $ending = '' ): string {
		if ( 'en' === $language ) {
			preg_match( '/^(.*[ -])?([a-z]+)$/', self::en( $n ), $m );
			$head = $m[1];
			$last = self::EN_ORDINALS[ $m[2] ] ?? ( str_ends_with( $m[2], 'y' ) ? substr( $m[2], 0, -1 ) . 'ieth' : $m[2] . 'th' );
			return $head . $last;
		}
		$rest      = $n % 100;
		$irregular = array(
			1 => 'erste',
			3 => 'dritte',
			7 => 'siebte',
			8 => 'achte',
		);
		if ( isset( $irregular[ $rest ] ) ) {
			$head = $n - $rest;
			return ( $head ? self::de( $head ) : '' ) . $irregular[ $rest ] . $ending;
		}
		return self::de( $n ) . ( $rest > 0 && $rest < 20 ? 'te' : 'ste' ) . $ending;
	}

	/**
	 * A year as it is said.
	 *
	 * @param int    $year     Four digits.
	 * @param string $language de or en.
	 */
	public static function year( int $year, string $language ): string {
		$high = intdiv( $year, 100 );
		$low  = $year % 100;
		if ( 'en' === $language ) {
			if ( $year >= 2000 && $year < 2010 ) {
				return self::en( $year );
			}
			return self::en( $high ) . ' ' . ( 0 === $low ? 'hundred' : ( $low < 10 ? 'oh ' : '' ) . self::en( $low ) );
		}
		if ( $year >= 1100 && $year < 2000 ) {
			return self::de( $high ) . 'hundert' . ( $low ? self::de( $low ) : '' );
		}
		return self::de( $year );
	}

	/**
	 * Value of one lower-case number word (cardinal or ordinal), null if it is none.
	 * "ein…" (German article) and the English article "a" are not numbers.
	 *
	 * @param string $word     Lower-case word.
	 * @param string $language de or en.
	 */
	public static function value( string $word, string $language ): ?int {
		static $maps = array();
		if ( ! isset( $maps[ $language ] ) ) {
			$map = array();
			for ( $n = 0; $n < 1000; $n++ ) {
				$map[ self::words( $n, $language ) ] = $n;
				if ( $n > 0 ) {
					foreach ( 'en' === $language ? array( '' ) : array( '', 'n', 'r', 's', 'm' ) as $ending ) {
						$map[ self::ordinal( $n, $language, $ending ) ] = $n;
					}
				}
			}
			$maps[ $language ] = $map;
		}
		if ( isset( $maps[ $language ][ $word ] ) ) {
			return $maps[ $language ][ $word ];
		}
		if ( 'en' === $language ) {
			if ( str_contains( $word, '-' ) ) {
				return null;
			}
			return array(
				'hundred'  => 100,
				'thousand' => 1000,
			)[ $word ] ?? null;
		}
		foreach ( array(
			'tausend' => 1000,
			'hundert' => 100,
		) as $unit => $factor ) {
			$at = mb_strpos( $word, $unit );
			if ( false === $at ) {
				continue;
			}
			$head = mb_substr( $word, 0, $at );
			$tail = mb_substr( $word, $at + mb_strlen( $unit ) );
			$high = '' === $head || 'ein' === $head ? 1 : self::value( $head, $language );
			$low  = '' === $tail ? 0 : self::value( $tail, $language );
			return null === $high || null === $low ? null : $high * $factor + $low;
		}
		return null;
	}

	/**
	 * German cardinal.
	 *
	 * @param int  $n        Number, 0 or more.
	 * @param bool $compound Whether another part follows ("ein" instead of "eins").
	 */
	private static function de( int $n, bool $compound = false ): string {
		if ( $n < 20 ) {
			return 1 === $n && $compound ? 'ein' : self::DE_ONES[ $n ];
		}
		if ( $n < 100 ) {
			$one = $n % 10;
			return ( $one ? self::de( $one, true ) . 'und' : '' ) . self::DE_TENS[ intdiv( $n, 10 ) ];
		}
		if ( $n < 1000000 ) {
			$factor = $n < 1000 ? 100 : 1000;
			$rest   = $n % $factor;
			return self::de( intdiv( $n, $factor ), true ) . ( 100 === $factor ? 'hundert' : 'tausend' ) . ( $rest ? self::de( $rest, $compound ) : '' );
		}
		$factor = $n < 1000000000 ? 1000000 : 1000000000;
		$count  = intdiv( $n, $factor );
		$name   = 1000000 === $factor ? array( 'Million', 'Millionen' ) : array( 'Milliarde', 'Milliarden' );
		$head   = 1 === $count ? 'eine ' . $name[0] : self::de( $count ) . ' ' . $name[1];
		return $head . ( $n % $factor ? ' ' . self::de( $n % $factor ) : '' );
	}

	/**
	 * English cardinal.
	 *
	 * @param int $n Number, 0 or more.
	 */
	private static function en( int $n ): string {
		if ( $n < 20 ) {
			return self::EN_ONES[ $n ];
		}
		if ( $n < 100 ) {
			return self::EN_TENS[ intdiv( $n, 10 ) ] . ( $n % 10 ? '-' . self::EN_ONES[ $n % 10 ] : '' );
		}
		foreach ( array(
			1000000000 => 'billion',
			1000000    => 'million',
			1000       => 'thousand',
			100        => 'hundred',
		) as $factor => $name ) {
			if ( $n >= $factor ) {
				return self::en( intdiv( $n, $factor ) ) . ' ' . $name . ( $n % $factor ? ' ' . self::en( $n % $factor ) : '' );
			}
		}
		return '';
	}
}
