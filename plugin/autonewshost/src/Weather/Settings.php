<?php
/**
 * What a show says about its weather report.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather;

defined( 'ABSPATH' ) || exit;

/**
 * The settings of one show of the type "weather": the places it speaks about and how many days the
 * board shows. They belong to the show, so two weather reports may cover different parts of the
 * country.
 */
final class Settings {

        public const META = '_anh_weather';

        /**
         * How many places one report may cover. Each place costs one request, so a report stays small.
         */
        public const MAX_PLACES = 12;

        /**
         * The days the board shows, the day after tomorrow last.
         */
        public const DAYS = array( 1, 2, 3 );

        /**
         * What a show of this type starts with: the three largest cities of the list.
         *
         * @return array<string,mixed>
         */
        public static function defaults(): array {
                return array(
                        'places' => array( 'wien', 'graz', 'innsbruck' ),
                        'days'   => 2,
                );
        }

        /**
         * Settings of one show, with the defaults for what is not set.
         *
         * @param int $show_id Show.
         * @return array<string,mixed>
         */
        public static function get( int $show_id ): array {
                $stored = $show_id > 0 ? get_post_meta( $show_id, self::META, true ) : array();
                return self::clean( is_array( $stored ) ? $stored : array() );
        }

        /**
         * Stores what was sent. A place that is not on the list and a number of days that is not
         * offered are left out instead of refused: the offer of the page is the truth.
         *
         * @param int                 $show_id Show.
         * @param array<string,mixed> $input   Sent fields.
         * @return array<string,mixed>|\WP_Error
         */
        public static function save( int $show_id, array $input ) {
                if ( $show_id <= 0 || ! get_post( $show_id ) ) {
                        return new \WP_Error( 'anh_weather_show', __( 'This show does not exist.', 'autonewshost' ) );
                }
                $settings = self::clean( array_merge( self::get( $show_id ), $input ) );
                if ( ! $settings['places'] ) {
                        return new \WP_Error( 'anh_weather_places', __( 'Choose at least one place.', 'autonewshost' ) );
                }
                update_post_meta( $show_id, self::META, $settings );
                return $settings;
        }

        /**
         * Brings fields into the shape of the defaults.
         *
         * @param array<string,mixed> $input Fields, raw.
         * @return array<string,mixed>
         */
        public static function clean( array $input ): array {
                $data   = self::defaults();
                $places = array();
                foreach ( (array) ( $input['places'] ?? $data['places'] ) as $id ) {
                        $id = is_string( $id ) ? sanitize_key( $id ) : '';
                        if ( null !== Places::get( $id ) && ! in_array( $id, $places, true ) && count( $places ) < self::MAX_PLACES ) {
                                $places[] = $id;
                        }
                }
                $data['places'] = $places;
                $days           = (int) ( $input['days'] ?? $data['days'] );
                $data['days']   = in_array( $days, self::DAYS, true ) ? $days : $data['days'];
                return $data;
        }
}
