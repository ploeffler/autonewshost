<?php
/**
 * Reading the events of a day out of the day article.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the section "Ereignisse" of a German day article ("1. Januar"). The section lists one event
 * per line, starting with the year and a colon; the sections "Geboren" and "Gestorben" behind it are
 * not read, so birthdays and deaths of persons stay out. A line without a year or without an article
 * is skipped instead of guessed. Pure logic without WordPress.
 */
final class Wikitext {

        /**
         * Sections that hold events, in the order they are read.
         */
        public const SECTION = 'Ereignisse';

        /**
         * Words that make an event tell of war, an attack or a disaster.
         */
        public const SENSITIVE = array(
                'krieg', 'kriege', 'kriegs', 'schlacht', 'attentat', 'anschlag', 'terror', 'terroranschlag',
                'katastrophe', 'erdbeben', 'überschwemmung', 'hungersnot', 'pest', 'epidemie', 'pandemie',
                'getötet', 'tötet', 'starben', 'ums leben', 'absturz', 'brandkatastrophe', 'massaker',
                'völkermord', 'bombardement', 'luftangriff', 'hinrichtung', 'vertreibung', 'deportation',
        );

        /**
         * The events of one day.
         *
         * @param string $wikitext Source of the day article.
         * @param string $day      Day as MM-DD.
         * @param string $language Language of the article.
         * @return Event[]
         */
        public static function events( string $wikitext, string $day, string $language = 'de' ): array {
                $events = array();
                foreach ( self::lines( self::section( $wikitext ) ) as $line ) {
                        $event = self::event( $line['text'], $day, $language, $line['section'] );
                        if ( $event ) {
                                $events[] = $event;
                        }
                }
                return $events;
        }

        /**
         * The part of the article that lists events: from its own heading to the next heading of the
         * same level.
         *
         * @param string $wikitext Source.
         */
        public static function section( string $wikitext ): string {
                $start = strpos( $wikitext, '== ' . self::SECTION . ' ==' );
                if ( false === $start ) {
                        return '';
                }
                $rest = substr( $wikitext, $start + strlen( '== ' . self::SECTION . ' ==' ) );
                $end  = preg_match( '/^== [^=]/m', $rest, $match, PREG_OFFSET_CAPTURE ) ? (int) $match[0][1] : strlen( $rest );
                return substr( $rest, 0, $end );
        }

        /**
         * The lines of a section that start an event, with the subheading they stand under.
         *
         * @param string $section Section of the article.
         * @return array<int,array{text:string,section:string}>
         */
        public static function lines( string $section ): array {
                $lines    = array();
                $heading  = '';
                $sections = explode( "\n", $section );
                foreach ( $sections as $raw ) {
                        $raw = trim( $raw );
                        if ( preg_match( '/^===\s*(.+?)\s*===$/u', $raw, $match ) ) {
                                $heading = self::plain( $match[1] );
                                continue;
                        }
                        if ( ! str_starts_with( $raw, '*' ) ) {
                                continue;
                        }
                        $lines[] = array(
                                'text'    => $raw,
                                'section' => $heading,
                        );
                }
                return $lines;
        }

        /**
         * One event out of a line of the list, null if the line is no event.
         *
         * @param string $line     Line, starting with "*".
         * @param string $day      Day as MM-DD.
         * @param string $language Language of the article.
         * @param string $section  Subheading it stands under.
         */
        public static function event( string $line, string $day, string $language, string $section = '' ): ?Event {
                // The year comes first, filled up with {{0}} blocks that only serve the sorting.
                $bare = (string) preg_replace( '/^\*\s*(?:\{\{0\}\}\s*)*/u', '', trim( $line ) );
                if ( ! preg_match( '/^(\d{1,4})\s*(v\.\s*Chr\.)?\s*:\s*(.+)$/u', $bare, $match ) ) {
                        return null;
                }
                $year    = (int) $match[1];
                $bc      = '' !== trim( (string) $match[2] );
                $body    = trim( $match[3] );
                $article = self::first_link( $body );
                $plain   = self::plain( $body );
                if ( '' === $plain || ( '' === $article && ! preg_match( '/\[\[/u', $body ) ) ) {
                        return null;
                }
                return new Event(
                        0,
                        $day,
                        $year,
                        $bc,
                        $plain,
                        '',
                        $article,
                        '' === $article ? '' : self::address( $article ),
                        $section,
                        self::sensitive( $plain ),
                        false,
                        false,
                        0,
                        $language,
                        sprintf(
                                /* translators: %s: title of the day article. */
                                __( 'Day article of Wikipedia: %s', 'autonewshost' ),
                                self::day_title( $day )
                        ),
                        self::RIGHTS
                );
        }

        /**
         * What the rights on the text are, as a note beside every event.
         */
        public const RIGHTS = 'Wikipedia, CC BY-SA 4.0: Namensnennung, Link zur Lizenz, Hinweis auf Änderungen; der Clip formuliert neu und übernimmt keinen Satz.';

        /**
         * Title of the day article of a day.
         *
         * @param string $day Day as MM-DD.
         */
        public static function day_title( string $day ): string {
                list( $month, $day_of_month ) = array_map( 'intval', explode( '-', $day ) );
                $names = array( 1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' );
                return $day_of_month . '. ' . ( $names[ $month ] ?? 'Januar' );
        }

        /**
         * Address of the day article.
         *
         * @param string $day Day as MM-DD.
         * @param string $language Language of the article.
         */
        public static function day_url( string $day, string $language = 'de' ): string {
                return 'https://' . $language . '.wikipedia.org/wiki/' . rawurlencode( str_replace( ' ', '_', self::day_title( $day ) ) );
        }

        /**
         * Address of an article.
         *
         * @param string $article Title.
         * @param string $language Language.
         */
        public static function address( string $article, string $language = 'de' ): string {
                return 'https://' . $language . '.wikipedia.org/wiki/' . rawurlencode( str_replace( ' ', '_', $article ) );
        }

        /**
         * The title of the first article a line links to: the event itself.
         *
         * @param string $text Line.
         */
        public static function first_link( string $text ): string {
                if ( ! preg_match( '/\[\[([^\]\|#]+)(?:#[^\]\|]*)?(?:\|[^\]]*)?\]\]/u', $text, $match ) ) {
                        return '';
                }
                return trim( str_replace( '_', ' ', $match[1] ) );
        }

        /**
         * A line as plain text: links become their name, markup and templates go.
         *
         * @param string $text Line.
         */
        public static function plain( string $text ): string {
                $text = (string) preg_replace( '/<ref[^>]*>.*?<\/ref>/su', ' ', $text );
                $text = (string) preg_replace( '/<ref[^>]*\/>/su', ' ', $text );
                $text = (string) preg_replace( '/\[\[([^\]\|]*)\|([^\]]*)\]\]/u', '$2', $text );
                $text = (string) preg_replace( '/\[\[([^\]]*)\]\]/u', '$1', $text );
                $text = (string) preg_replace( '/\{\{[^{}]*\}\}/u', ' ', $text );
                $text = (string) preg_replace( '/\{\{[^{}]*\}\}/u', ' ', $text );
                $text = (string) preg_replace( "/'{2,}/u", '', $text );
                $text = str_replace( array( '&nbsp;', '&amp;', '&quot;', '&#160;' ), array( ' ', '&', '"', ' ' ), $text );
                $text = wp_strip_all_tags( $text );
                $text = (string) preg_replace( '/\s+/u', ' ', $text );
                return trim( $text );
        }

        /**
         * Whether an event tells of war, an attack or a disaster.
         *
         * @param string $text Event in plain words.
         */
        public static function sensitive( string $text ): bool {
                $normal = Similarity::normal( $text );
                foreach ( self::SENSITIVE as $word ) {
                        if ( str_contains( $normal, $word ) ) {
                                return true;
                        }
                }
                return false;
        }
}
