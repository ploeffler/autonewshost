<?php
/**
 * Whether a text was taken over word for word.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

defined( 'ABSPATH' ) || exit;

/**
 * Compares the wording of a clip with the text of the day article. A wording of its own shares single
 * words with the source, never a run of words: a run of {@see RUN} words that stands in both texts
 * means the text was copied. Pure logic without WordPress.
 */
final class Similarity {

        /**
         * How many words in a row count as taken over. Below that a phrase is common knowledge
         * ("wird zum König gekrönt"), above it a sentence was copied.
         */
        public const RUN = 7;

        /**
         * A text in the shape that is compared: lower case, no markup, single spaces.
         *
         * @param string $text Text.
         */
        public static function normal( string $text ): string {
                $text = wp_strip_all_tags( $text );
                $text = (string) preg_replace( '/[\[\]{}|*_#<>„“”"‚‘’\'’]/u', ' ', $text );
                $text = (string) preg_replace( '/\s+/u', ' ', $text );
                return trim( mb_strtolower( $text, 'UTF-8' ) );
        }

        /**
         * The words of a text, without punctuation.
         *
         * @param string $text Text.
         * @return string[]
         */
        public static function words( string $text ): array {
                $normal = (string) preg_replace( '/[^\p{L}\p{N}\s]/u', ' ', self::normal( $text ) );
                $words  = preg_split( '/\s+/u', trim( $normal ) );
                return array_values( array_filter( is_array( $words ) ? $words : array(), static fn( string $word ): bool => '' !== $word ) );
        }

        /**
         * The runs of {@see RUN} words of a text.
         *
         * @param string $text Text.
         * @return string[]
         */
        public static function runs( string $text ): array {
                $words = self::words( $text );
                $runs  = array();
                for ( $i = 0; $i + self::RUN <= count( $words ); $i++ ) {
                        $runs[] = implode( ' ', array_slice( $words, $i, self::RUN ) );
                }
                return $runs;
        }

        /**
         * The run of words that stands in both texts, empty if none does.
         *
         * @param string $text   The wording of the clip.
         * @param string $source The text of the source.
         */
        public static function copied( string $text, string $source ): string {
                $known = array_flip( self::runs( $source ) );
                foreach ( self::runs( $text ) as $run ) {
                        if ( isset( $known[ $run ] ) ) {
                                return $run;
                        }
                }
                return '';
        }

        /**
         * Whether a text was taken over word for word.
         *
         * @param string $text   The wording of the clip.
         * @param string $source The text of the source.
         */
        public static function too_close( string $text, string $source ): bool {
                return '' !== self::copied( $text, $source );
        }

        /**
         * How much of the headline a wording covers, from 0 to 1: the share of the content words of
         * the headline that the wording has as well. Used to tell whether a text is about the event
         * it names, and whether the article confirms it.
         *
         * @param string $text   Text.
         * @param string $source Other text.
         */
        public static function overlap( string $text, string $source ): float {
                $stop   = array_flip( self::STOP );
                $wanted = array_values( array_unique( array_filter( self::words( $source ), static fn( string $word ): bool => ! isset( $stop[ $word ] ) && mb_strlen( $word ) > 3 ) ) );
                if ( ! $wanted ) {
                        return 0.0;
                }
                $has   = array_flip( self::words( $text ) );
                $found = count( array_filter( $wanted, static fn( string $word ): bool => isset( $has[ $word ] ) ) );
                return $found / count( $wanted );
        }

        /**
         * Words that say nothing about what happened.
         */
        public const STOP = array(
                'aber', 'alle', 'allen', 'aller', 'alles', 'also', 'andere', 'auch', 'auf', 'aus', 'bei', 'beim',
                'bis', 'dann', 'das', 'dass', 'dem', 'den', 'der', 'des', 'die', 'dies', 'diese', 'diesem',
                'diesen', 'dieser', 'dieses', 'doch', 'dort', 'durch', 'ein', 'eine', 'einem', 'einen', 'einer',
                'eines', 'er', 'es', 'für', 'gegen', 'gibt', 'hat', 'hatte', 'hier', 'ich', 'ihm', 'ihn', 'ihr',
                'ihre', 'im', 'in', 'ist', 'ja', 'jede', 'jeden', 'jeder', 'kann', 'man', 'mehr', 'mit', 'nach',
                'nicht', 'noch', 'nun', 'nur', 'oder', 'ohne', 'schon', 'sehr', 'sein', 'seine', 'sich', 'sie',
                'sind', 'so', 'über', 'um', 'und', 'vom', 'von', 'vor', 'war', 'waren', 'was', 'wird', 'wie',
                'wieder', 'wir', 'wo', 'wurde', 'wurden', 'zu', 'zum', 'zur', 'zwischen',
        );
}
