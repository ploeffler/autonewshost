<?php
/**
 * Rules of the show type "weather".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather;

use Autonewshost\Approval\Check;
use Autonewshost\Approval\Episode;

defined( 'ABSPATH' ) || exit;

/**
 * The rules of a show type without news, which OM-A leaves to the show type. Every rule here is
 * `hard`: an episode never passes them without a person, and no person can overrule them.
 *
 * The words of a weather report are fixed sentences around measured values. So the review does not
 * ask whether the words sound right, but whether every number in them is one the service gave: a
 * changed number, an added block or a missing service line stops the episode.
 */
final class Checks {

        /**
         * How old the data of a report may be. The service renews them hourly.
         */
        public const MAX_AGE = 12 * HOUR_IN_SECONDS;

        /**
         * The rules of one episode of this type.
         *
         * @param Episode             $episode Episode with script.
         * @param array<string,mixed> $show    Show.
         * @param string              $source  Id of the source.
         * @return Check[]
         */
        public static function of( Episode $episode, array $show, string $source ): array {
                if ( 'weather' !== $source ) {
                        return array();
                }
                $blocks = array_values( array_filter( (array) ( $episode->script?->segments ?? array() ), static fn( $segment ): bool => 'weather' === $segment->type ) );
                $checks = array( new Check( 'wea_blocks', array() !== $blocks, true, array() === $blocks ? __( 'no weather block in the script', 'autonewshost' ) : '' ) );
                if ( ! $blocks ) {
                        return array_merge( $checks, self::unchecked( __( 'no weather block to check', 'autonewshost' ) ) );
                }
                $used  = Used::last( (int) ( $show['id'] ?? 0 ) );
                $fresh = $used['time'] > 0
                        && time() - $used['time'] <= self::MAX_AGE
                        && $used['updated'] > 0
                        && time() - $used['updated'] <= self::MAX_AGE;
                $checks[] = new Check(
                        'wea_fresh',
                        $fresh,
                        true,
                        $fresh ? '' : __( 'the weather data are missing or older than half a day', 'autonewshost' )
                );
                if ( ! $fresh ) {
                        return array_merge( $checks, self::unchecked( __( 'the weather data cannot be compared', 'autonewshost' ) ) );
                }
                $text    = implode( ' ', array_map( static fn( $block ): string => (string) $block->text, $blocks ) );
                $allowed = self::numbers( (array) $used['blocks'], $used['updated'] );
                $strange = self::strangers( $text, $allowed );
                $checks[] = new Check(
                        'wea_numbers',
                        array() === $strange,
                        true,
                        array() === $strange ? '' : sprintf(
                                /* translators: %s: the numbers that no measurement backs. */
                                __( 'these numbers were not in the data of the service: %s', 'autonewshost' ),
                                implode( ', ', $strange )
                        )
                );
                $last  = $blocks[ count( $blocks ) - 1 ];
                $named = '' !== $used['service'] && str_contains( (string) $last->text, $used['service'] );
                $checks[] = new Check(
                        'wea_source',
                        $named,
                        true,
                        $named ? '' : __( 'the last block does not name the service the data come from', 'autonewshost' )
                );
                $whole    = count( $blocks ) === count( $used['blocks'] );
                $checks[] = new Check(
                        'wea_whole',
                        $whole,
                        true,
                        $whole ? '' : __( 'a weather block was added or taken out by hand', 'autonewshost' )
                );
                return $checks;
        }

        /**
         * The rules that could not be checked, all failed.
         *
         * @param string $detail Reason.
         * @return Check[]
         */
        private static function unchecked( string $detail ): array {
                return array(
                        new Check( 'wea_numbers', false, true, $detail ),
                        new Check( 'wea_source', false, true, $detail ),
                        new Check( 'wea_whole', false, true, $detail ),
                );
        }

        /**
         * Every number the report may speak: the values of its blocks and the time of the data.
         *
         * @param array<int,array<string,mixed>> $blocks  The values of each weather block.
         * @param int                            $updated When the service made the data.
         * @return float[]
         */
        public static function numbers( array $blocks, int $updated ): array {
                $numbers = array();
                foreach ( $blocks as $block ) {
                        foreach ( (array) ( $block['places'] ?? array() ) as $place ) {
                                foreach ( array( 'temp', 'tmin', 'tmax', 'wind', 'rain' ) as $key ) {
                                        if ( isset( $place[ $key ] ) && is_numeric( $place[ $key ] ) ) {
                                                $numbers[] = (float) $place[ $key ];
                                        }
                                }
                        }
                        foreach ( (array) ( $block['days'] ?? array() ) as $day ) {
                                foreach ( array( 'tmax', 'tmin', 'wind', 'rain' ) as $key ) {
                                        if ( isset( $day[ $key ] ) && is_numeric( $day[ $key ] ) ) {
                                                $numbers[] = (float) $day[ $key ];
                                        }
                                }
                        }
                }
                if ( $updated > 0 ) {
                        $zone = wp_timezone();
                        foreach ( array( 'j', 'Y', 'G', 'i' ) as $format ) {
                                $numbers[] = (float) wp_date( $format, $updated, $zone );
                        }
                }
                return array_values( array_unique( $numbers ) );
        }

        /**
         * The numbers of a text that no measurement backs.
         *
         * @param string  $text    Spoken text.
         * @param float[] $allowed Numbers the report may speak.
         * @return string[] The numbers as they stand in the text.
         */
        public static function strangers( string $text, array $allowed ): array {
                $found = array();
                if ( ! preg_match_all( '/\d+(?:[.,]\d+)?/u', $text, $matches ) ) {
                        return array();
                }
                foreach ( $matches[0] as $number ) {
                        $value = (float) str_replace( ',', '.', $number );
                        $known = false;
                        foreach ( $allowed as $one ) {
                                if ( abs( $one - $value ) < 0.05 ) {
                                        $known = true;
                                        break;
                                }
                        }
                        if ( ! $known ) {
                                $found[] = $number;
                        }
                }
                return array_values( array_unique( $found ) );
        }
}
