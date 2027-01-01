<?php
/**
 * What the episode says about an event of the day.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

defined( 'ABSPATH' ) || exit;

/**
 * The block of an event: the announcement with the number of years, the wording of its own and the
 * note where it comes from. The words are spoken and stand in the subtitles, so they are German like
 * the wording of a saying, not part of the interface. The number of years is arithmetic.
 */
final class Speech {

        /**
         * The announcement of one year.
         */
        public const ONE_YEAR = 'Heute vor einem Jahr';

        /**
         * The announcement of more than one year, before Christ rounded down to a hundred.
         *
         * @param int  $years Years.
         * @param bool $bc    Whether the year counts before Christ.
         */
        public static function announcement( int $years, bool $bc = false ): string {
                if ( $bc ) {
                        return sprintf( 'Vor mehr als %d Jahren', max( 100, (int) ( floor( $years / 100 ) * 100 ) ) );
                }
                if ( 1 === $years ) {
                        return self::ONE_YEAR;
                }
                return sprintf( 'Heute vor %d Jahren', $years );
        }

        /**
         * The note on the source, as it is spoken and shown.
         *
         * @param Event $event Event.
         */
        public static function source( Event $event ): string {
                return sprintf( 'Quelle: Wikipedia, Artikel „%s“.', '' === $event->article ? Wikitext::day_title( $event->day ) : $event->article );
        }

        /**
         * The whole block of one event.
         *
         * @param Event $event Event with a wording of its own.
         * @param int   $years Years since it happened.
         */
        public static function block( Event $event, int $years ): string {
                $text = rtrim( trim( $event->text ), '.' );
                return self::announcement( $years, $event->bc ) . ': ' . $text . '. ' . self::source( $event );
        }

        /**
         * The number of years a block announces, 0 if it announces none.
         *
         * @param string $block Spoken block.
         */
        public static function years_of( string $block ): int {
                $block = trim( $block );
                if ( str_starts_with( $block, self::ONE_YEAR ) ) {
                        return 1;
                }
                if ( preg_match( '/^Heute vor (\d+) Jahren/u', $block, $match ) ) {
                        return (int) $match[1];
                }
                return 0;
        }
}
