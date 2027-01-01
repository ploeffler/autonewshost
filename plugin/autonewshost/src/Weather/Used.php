<?php
/**
 * What the last weather report of a show said.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather;

defined( 'ABSPATH' ) || exit;

/**
 * The values behind the blocks of the last episode of one show, so that the review can compare the
 * spoken words with them later: a number that nobody measured cannot pass.
 */
final class Used {

        public const META = '_anh_weather_used';

        /**
         * Remembers the report of this episode.
         *
         * @param int                              $show_id Show.
         * @param array<int,array<string,mixed>>   $blocks  The values of each weather block, in order.
         * @param int                              $updated When the service made the data.
         * @param string                           $service Name of the service.
         * @param int                              $time    When the report was written.
         */
        public static function remember( int $show_id, array $blocks, int $updated, string $service, int $time ): void {
                if ( $show_id <= 0 ) {
                        return;
                }
                update_post_meta(
                        $show_id,
                        self::META,
                        array(
                                'blocks'  => array_values( $blocks ),
                                'updated' => $updated,
                                'service' => $service,
                                'time'    => $time,
                        )
                );
        }

        /**
         * The report of the last episode of this show; empty if there was none.
         *
         * @param int $show_id Show.
         * @return array{blocks:array<int,array<string,mixed>>,updated:int,service:string,time:int}
         */
        public static function last( int $show_id ): array {
                $stored = $show_id > 0 ? get_post_meta( $show_id, self::META, true ) : array();
                $empty  = array(
                        'blocks'  => array(),
                        'updated' => 0,
                        'service' => '',
                        'time'    => 0,
                );
                if ( ! is_array( $stored ) ) {
                        return $empty;
                }
                return array(
                        'blocks'  => is_array( $stored['blocks'] ?? null ) ? array_values( $stored['blocks'] ) : array(),
                        'updated' => (int) ( $stored['updated'] ?? 0 ),
                        'service' => (string) ( $stored['service'] ?? '' ),
                        'time'    => (int) ( $stored['time'] ?? 0 ),
                );
        }
}
