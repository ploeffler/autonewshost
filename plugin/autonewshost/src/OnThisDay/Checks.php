<?php
/**
 * Rules of the show type "on this day".
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

use Autonewshost\Approval\Check;
use Autonewshost\Approval\Episode;

defined( 'ABSPATH' ) || exit;

/**
 * The rules of a show without news, which the show type brings itself: the event has to stand in the
 * collection of its day with a link to its article, a person has to release it, the number of years is
 * the calculated one, and no sentence may be copied from Wikipedia. Every rule is `hard`: no episode
 * passes them without a person, and no person can overrule them.
 */
final class Checks {

        /**
         * The rules of one episode of this type.
         *
         * @param Episode             $episode Episode with script.
         * @param array<string,mixed> $show    Show.
         * @param string              $source  Id of the source of the material.
         * @return Check[]
         */
        public static function of( Episode $episode, array $show, string $source ): array {
                if ( 'on_this_day' !== $source ) {
                        return array();
                }
                $blocks = array_values( array_filter( (array) ( $episode->script?->segments ?? array() ), static fn( $segment ): bool => 'on_this_day' === $segment->type ) );
                if ( 1 !== count( $blocks ) ) {
                        return self::all_false( __( 'the script tells no event or more than one', 'autonewshost' ) );
                }
                $block  = trim( (string) $blocks[0]->text );
                $used   = Used::last( (int) ( $show['id'] ?? 0 ) );
                $event  = $used['id'] > 0 ? Store::find( $used['id'] ) : null;
                $checks = array();
                if ( ! $event || $used['text'] !== $block ) {
                        return self::all_false( __( 'this event is not one of the collection, or its words were changed by hand', 'autonewshost' ) );
                }
                $checks[] = new Check( 'otd_event', true, true, '' );
                $linked   = '' !== trim( $event->url ) && str_starts_with( $event->url, 'https://de.wikipedia.org/wiki/' );
                $checks[] = new Check( 'otd_source', $linked, true, $linked ? '' : __( 'the event names no article of Wikipedia', 'autonewshost' ) );
                $rights   = '' !== trim( $event->rights );
                $checks[] = new Check( 'otd_rights', $rights, true, $rights ? '' : __( 'the rights of use are not noted', 'autonewshost' ) );
                $checks[] = new Check( 'otd_release', $event->approved && ! $event->blocked, true, $event->approved ? '' : __( 'a person has not released it', 'autonewshost' ) );
                $copied   = Similarity::copied( $block, $event->headline );
                $checks[] = new Check(
                        'otd_copy',
                        '' === $copied,
                        true,
                        '' === $copied ? '' : sprintf(
                                /* translators: %s: the words that stand in both texts. */
                                __( 'these words are copied from Wikipedia: "%s"', 'autonewshost' ),
                                $copied
                        )
                );
                $years    = Years::since( $event, new \DateTimeImmutable( 'now', wp_timezone() ) );
                $spoken   = Speech::years_of( $block );
                $checks[] = new Check(
                        'otd_years',
                        $event->bc ? $spoken > 0 : $spoken === $years,
                        true,
                        $spoken === $years || $event->bc ? '' : sprintf(
                                /* translators: 1: number in the script, 2: calculated number. */
                                __( 'the script says %1$d years, the calculation gives %2$d', 'autonewshost' ),
                                $spoken,
                                $years
                        )
                );
                $named    = str_contains( $block, 'Quelle: Wikipedia' );
                $checks[] = new Check(
                        'otd_ai',
                        $named && ( ! $used['ai'] || $event->approved ),
                        true,
                        $named ? '' : __( 'the block does not name its source', 'autonewshost' )
                );
                return $checks;
        }

        /**
         * All rules of this type, failed: what an episode without an event of the collection never
         * passes.
         *
         * @param string $detail Reason.
         * @return Check[]
         */
        private static function all_false( string $detail ): array {
                return array(
                        new Check( 'otd_event', false, true, $detail ),
                        new Check( 'otd_source', false, true, $detail ),
                        new Check( 'otd_rights', false, true, $detail ),
                        new Check( 'otd_release', false, true, $detail ),
                        new Check( 'otd_copy', false, true, $detail ),
                        new Check( 'otd_years', false, true, $detail ),
                        new Check( 'otd_ai', false, true, $detail ),
                );
        }
}
