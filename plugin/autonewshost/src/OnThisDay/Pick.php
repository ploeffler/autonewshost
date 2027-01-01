<?php
/**
 * Which event a show tells next.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

defined( 'ABSPATH' ) || exit;

/**
 * The choice among the events of a day. The order of the model comes first, the rest follows by round
 * anniversaries and then by the event that waited longest; the model never adds an event of its own,
 * because only events of the collection are chosen. Nothing comes twice within the years the show has
 * set. Pure logic without WordPress.
 */
final class Pick {

        /**
         * The events to try, in the order to try them.
         *
         * @param Event[] $events Events of the day, all from the day article.
         * @param int[]   $picked Ids the model suggested, in its order.
         * @param \DateTimeImmutable $now Time of the broadcast.
         * @return Event[]
         */
        public static function order( array $events, array $picked, \DateTimeImmutable $now ): array {
                $by_id = array();
                foreach ( $events as $event ) {
                        $by_id[ $event->id ] = $event;
                }
                $first = array();
                foreach ( $picked as $id ) {
                        $id = (int) $id;
                        if ( isset( $by_id[ $id ] ) && ! in_array( $by_id[ $id ], $first, true ) ) {
                                $first[] = $by_id[ $id ];
                        }
                }
                $rest = array_values( array_filter( $events, static fn( Event $event ): bool => ! in_array( $event, $first, true ) ) );
                usort(
                        $rest,
                        static function ( Event $a, Event $b ) use ( $now ): int {
                                $round = (int) Years::round( Years::since( $b, $now ) ) <=> (int) Years::round( Years::since( $a, $now ) );
                                if ( 0 !== $round ) {
                                        return $round;
                                }
                                if ( $a->used_at !== $b->used_at ) {
                                        return $a->used_at <=> $b->used_at;
                                }
                                return $b->year <=> $a->year;
                        }
                );
                return array_merge( $first, $rest );
        }

        /**
         * The event for now, null if none may go on air.
         *
         * @param Event[]            $events   Events of the day.
         * @param int[]              $picked   Ids the model suggested.
         * @param array<string,mixed> $settings Settings of the show.
         * @param \DateTimeImmutable $now      Time of the broadcast.
         * @param string             $language Language of the episode.
         * @param callable|null      $verify   Checks an event against its article, null for no check.
         */
        public static function choose( array $events, array $picked, array $settings, \DateTimeImmutable $now, string $language, ?callable $verify = null ): ?Event {
                $tone = (string) ( $settings['tone'] ?? Event::TONE_SOBER );
                foreach ( self::order( $events, $picked, $now ) as $event ) {
                        if ( ! $event->usable( $language, $tone ) || ! self::free( $event, (int) ( $settings['repeat_years'] ?? 10 ), $now ) ) {
                                continue;
                        }
                        if ( null !== $verify && true !== $verify( $event ) ) {
                                continue;
                        }
                        return $event;
                }
                return null;
        }

        /**
         * Whether the repeat rule allows the event now: never used, or long enough ago.
         *
         * @param Event              $event        Event.
         * @param int                $repeat_years Years it stays out of use.
         * @param \DateTimeImmutable $now          Time.
         */
        public static function free( Event $event, int $repeat_years, \DateTimeImmutable $now ): bool {
                if ( $event->used_at <= 0 ) {
                        return true;
                }
                $used = ( new \DateTimeImmutable( '@' . $event->used_at ) )->setTimezone( $now->getTimezone() );
                // Not twice on one day, whatever the repeat rule says.
                if ( $used->format( 'Y-m-d' ) === $now->format( 'Y-m-d' ) ) {
                        return false;
                }
                return (int) $used->format( 'Y' ) + max( 1, $repeat_years ) <= (int) $now->format( 'Y' );
        }
}
