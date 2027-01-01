<?php
/**
 * How many years ago an event happened.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

defined( 'ABSPATH' ) || exit;

/**
 * The number of years is arithmetic, never a wording of a model: it comes from the year of the event
 * and the day of the broadcast in the time zone of the website. An event whose anniversary is still
 * ahead this year counts one year less, and a 29 February counts as 28 February in a year without
 * one, as anniversaries are counted. Pure logic without WordPress.
 */
final class Years {

        /**
         * How many years lie between an event and the broadcast.
         *
         * @param Event              $event Event.
         * @param \DateTimeImmutable $now   Time of the broadcast in the time zone of the website.
         */
        public static function since( Event $event, \DateTimeImmutable $now ): int {
                $year = (int) $now->format( 'Y' );
                if ( $event->bc ) {
                        // There is no year zero: 1 BC is one year before 1 AD.
                        return max( 1, $year + $event->year - 1 );
                }
                $since = $year - $event->year;
                if ( $now->format( 'm-d' ) < self::anniversary( $event->day, $now ) ) {
                        --$since;
                }
                return max( 0, $since );
        }

        /**
         * The day on which the anniversary falls this year: 29 February in a year without one is
         * 28 February.
         *
         * @param string             $day Day of the event as MM-DD.
         * @param \DateTimeImmutable $now Time.
         */
        public static function anniversary( string $day, \DateTimeImmutable $now ): string {
                return '02-29' === $day && '1' !== $now->format( 'L' ) ? '02-28' : $day;
        }

        /**
         * Whether the number names a round anniversary: 25, 50, 75, 100 and every hundred after that.
         *
         * @param int $years Years.
         */
        public static function round( int $years ): bool {
                return $years > 0 && ( 0 === $years % 100 || 0 === $years % 25 );
        }
}
