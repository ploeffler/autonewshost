<?php
/**
 * Fact guard.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

use Autonewshost\I18n\Language;
use Autonewshost\I18n\Profile;

defined( 'ABSPATH' ) || exit;

/**
 * Finds numbers, names and places in a spoken text that the material does not contain.
 *
 * Works on single words: it cannot see that a sentence twists the facts. It errs on the
 * side of rejecting, because a rejected text is replaced by the wording of the material.
 */
final class Guard {

	private const SCALES = array(
		'de' => array(
			'million'    => 'million',
			'millionen'  => 'million',
			'milliarde'  => 'milliarde',
			'milliarden' => 'milliarde',
		),
		'en' => array(
			'million'  => 'million',
			'millions' => 'million',
			'billion'  => 'billion',
			'billions' => 'billion',
		),
	);

	// Capitalized words that are not names: function words and everyday news nouns.
	private const COMMON = array(
		'de' => 'aber alle allem allen aller alles als also am an andere anderen anderem anderer anderes auch auf aus außerdem bei beide beiden beim bereits besonders bis bisher da dabei dadurch dafür dagegen daher damit danach daneben dann daran darauf daraus darin darüber darum das dass davon davor dazu dem den denen denn der deren derzeit des deshalb dessen die dies diese diesem diesen dieser dieses doch dort durch ebenso ein eine einem einen einer eines einige einigen er erst es etwa etwas für gegen gemeinsam gestern heute hier hinzu ich ihm ihn ihnen ihr ihre ihrem ihren ihrer ihres im immer in inzwischen ist jede jedem jeden jeder jedes jedoch jetzt kein keine keinem keinen keiner künftig laut man mehr mehrere mehreren mit morgen nach nachdem neben neu neue neuen neuer nicht noch nun nur ob obwohl oder ohne rund schon sein seine seinem seinen seiner seit seitdem sich sie so sobald sogar solche sondern sowie später statt trotz trotzdem über um und uns unter viele vielen vom von vor während war waren was weil weiter weitere weiteren weiterhin welche welchem welchen welcher wenn wer werde werden wie wieder wir wird wo wurde wurden zu zudem zuerst zuletzt zum zunächst zur zusammen zuvor zwar zwischen
			abend angabe angaben anfang antwort arbeit behörde behörden beispiel bericht berichte bürger ende euro dollar prozent grad kilometer meter uhr frage gebiet gericht gesetz grund information informationen jahr jahre jahren kind kinder land länder leute mann frau frauen männer mensch menschen minute minuten mittag monat monate nacht ort orte person personen polizei problem quelle quellen regierung sprecher sprecherin stadt stelle stunde stunden tag tage tagen teil thema vergangenheit woche wochen zahl zeit zukunft einsatzkräfte feuerwehr rettung sprecherinnen betroffene betroffenen verletzte verletzten',
		'en' => 'a about according across after again against all also although among an and another any are around as at be because been before behind being between both but by can could did do does during each earlier either even every few for from further had has have he her here his how however i if in including into is it its just later like made many may meanwhile might more most much must near neither new next no nor not now of off officials on once one only or other our out over own people police said same says she should since so some still such than that the their them then there these they this those through to today tomorrow too under until up was we were what when where whether which while who why will with within without would yesterday yet you
			authorities court government report reports source sources spokesman spokeswoman statement day days week weeks month months year years night morning evening time city country area law information percent degrees euros dollars pounds',
	);

	/**
	 * What the text claims beyond the material.
	 *
	 * @param string $text     Spoken or written text to check.
	 * @param string $material Everything the text may draw on.
	 * @param string $language Language code.
	 * @return string[] Numbers and words without support, empty if none.
	 */
	public static function check( string $text, string $material, string $language ): array {
		$language = Language::of( $language );
		if ( ! Profile::spells_numbers( $language ) ) {
			return self::check_neutral( $text, $material );
		}
		$spoken = self::words( Normalizer::speakable( $text, $language ), $language );
		$basis  = self::words( Normalizer::speakable( $material, $language ), $language );

		$found = array_values( array_diff_key( self::numbers( $spoken, $language ), self::numbers( $basis, $language ) ) );

		$known = array();
		foreach ( array_merge( $basis, self::words( $material, $language ) ) as $word ) {
			$known[ mb_strtolower( $word ) ] = true;
		}
		static $common         = array();
		$common[ $language ] ??= array_flip( preg_split( '/\s+/', trim( self::COMMON[ $language ] ) ) );

		foreach ( self::words( $text, $language ) as $word ) {
			if ( ! preg_match( '/\p{Lu}/u', $word ) ) {
				continue;
			}
			$lower = mb_strtolower( $word );
			if ( isset( $common[ $language ][ $lower ] ) || null !== Numbers::value( $lower, $language )
				// German abstract nouns are never names.
				|| ( 'de' === $language && preg_match( '/.{4}(ung|heit|keit|schaft|tion)(en)?$/u', $lower ) )
				|| self::is_known( $lower, $known ) ) {
				continue;
			}
			// Abbreviations are spelled out in the spoken form, which has been compared too.
			if ( self::is_known( mb_strtolower( Normalizer::speakable( $word, $language ) ), $known ) ) {
				continue;
			}
			$found[] = $word;
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * The check for languages without word lists: figures and capitalized words that do not
	 * start a sentence must be in the material. Numbers written as words pass unseen.
	 *
	 * @param string $text     Text to check.
	 * @param string $material Everything the text may draw on.
	 * @return string[]
	 */
	private static function check_neutral( string $text, string $material ): array {
		$figures = static function ( string $s ): array {
			$s = (string) preg_replace( '/(?<=\d)[ \x{00A0}\x{202F}.,](?=\d{3}(?!\d))/u', '', $s );
			preg_match_all( '/\d+(?:[.,]\d+)*/', $s, $m );
			return str_replace( ',', '.', $m[0] );
		};
		$found   = array_values( array_diff( $figures( $text ), $figures( $material ) ) );

		$known = array();
		foreach ( self::words( $material, 'de' ) as $word ) {
			$known[ mb_strtolower( $word ) ] = true;
		}
		foreach ( (array) preg_split( '/(?<=[.!?…:])\s+|\n+/u', $text ) as $sentence ) {
			$rest = (string) preg_replace( '/^\P{L}*\p{L}+/u', '', (string) $sentence );
			foreach ( self::words( $rest, 'de' ) as $word ) {
				if ( preg_match( '/\p{Lu}/u', $word ) && ! self::is_known( mb_strtolower( $word ), $known ) ) {
					$found[] = $word;
				}
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * Words of a text; hyphenated words count part by part.
	 *
	 * @param string $text     Text.
	 * @param string $language de or en.
	 * @return string[]
	 */
	private static function words( string $text, string $language ): array {
		preg_match_all( '/\p{L}+(?:[-’\']\p{L}+)*/u', $text, $m );
		$words = array();
		foreach ( $m[0] as $word ) {
			// Hyphenated English numbers stay one word.
			if ( 'en' === $language && null !== Numbers::value( mb_strtolower( $word ), 'en' ) ) {
				$words[] = $word;
				continue;
			}
			foreach ( preg_split( '/[-’\']/u', $word ) as $part ) {
				if ( mb_strlen( $part ) > 1 ) {
					$words[] = $part;
				}
			}
		}
		return $words;
	}

	/**
	 * Numbers of a word list: each run of number words, e.g. "1 komma 5 million".
	 *
	 * @param string[] $words    Words of a spoken text.
	 * @param string   $language de or en.
	 * @return array<string,string> Value key => words as written.
	 */
	private static function numbers( array $words, string $language ): array {
		$numbers = array();
		$run     = array();
		$text    = array();
		$count   = count( $words );
		for ( $i = 0; $i <= $count; $i++ ) {
			$word  = $i < $count ? mb_strtolower( $words[ $i ] ) : '';
			$next  = $i + 1 < $count ? mb_strtolower( $words[ $i + 1 ] ) : '';
			$scale = self::SCALES[ $language ][ $word ] ?? null;
			$value = '' === $word ? null : Numbers::value( $word, $language );

			// "ein", "one", "erste" and "second" are mostly not counts.
			if ( preg_match( '/^(erst[enrsm]*|one|first|second)$/', $word ) ) {
				$value = null;
			}
			if ( isset( self::SCALES[ $language ][ $next ] ) && preg_match( '/^(ein|eine|einer|one|a)$/', $word ) ) {
				$value = 1;
			}

			if ( null !== $value || null !== $scale || ( $run && in_array( $word, array( 'komma', 'point' ), true ) ) ) {
				$run[]  = $value ?? $scale ?? 'komma';
				$text[] = $words[ $i ];
			} elseif ( $run ) {
				$numbers[ implode( ' ', $run ) ] = implode( ' ', $text );
				$run                             = array();
				$text                            = array();
			}
		}
		return $numbers;
	}

	/**
	 * Whether the material has the word, allowing for inflection and derived forms.
	 *
	 * @param string             $word  Lower-case word.
	 * @param array<string,bool> $known Lower-case words of the material.
	 */
	private static function is_known( string $word, array $known ): bool {
		if ( isset( $known[ $word ] ) ) {
			return true;
		}
		$endings = '(s|es|n|en|e|er|ern|in|innen|isch|ische|ischen|ischer)';
		$length  = mb_strlen( $word );
		foreach ( $known as $other => $unused ) {
			$other = (string) $other;
			$size  = mb_strlen( $other );
			// The word is the stem of a material word, as Salzburg is of Salzburger.
			if ( $length >= 3 && str_starts_with( $other, $word ) && preg_match( '/^' . $endings . '$/u', mb_substr( $other, $length ) ) ) {
				return true;
			}
			if ( $size >= 3 && str_starts_with( $word, $other ) && preg_match( '/^' . $endings . '$/u', mb_substr( $word, $size ) ) ) {
				return true;
			}
		}
		return false;
	}
}
