<?php
/**
 * The places a weather report can speak about.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather;

defined( 'ABSPATH' ) || exit;

/**
 * A fixed list of larger cities with their coordinates. A show picks from it; a place that is not on
 * the list cannot be asked for, so no coordinate of a person ever leaves the site. The altitude is
 * carried for services that need one, the country for the choice of the service.
 */
final class Places {

        /**
         * The places, by id: name, latitude, longitude, altitude in metres, country.
         *
         * @var array<string,array{name:string,lat:float,lon:float,altitude:int,country:string}>
         */
        public const CITIES = array(
                'wien'          => array(
                        'name'     => 'Wien',
                        'lat'      => 48.2082,
                        'lon'      => 16.3738,
                        'altitude' => 171,
                        'country'  => 'AT',
                ),
                'st-poelten'    => array(
                        'name'     => 'St. Pölten',
                        'lat'      => 48.2047,
                        'lon'      => 15.6256,
                        'altitude' => 267,
                        'country'  => 'AT',
                ),
                'linz'          => array(
                        'name'     => 'Linz',
                        'lat'      => 48.3064,
                        'lon'      => 14.2858,
                        'altitude' => 266,
                        'country'  => 'AT',
                ),
                'salzburg'      => array(
                        'name'     => 'Salzburg',
                        'lat'      => 47.8095,
                        'lon'      => 13.0550,
                        'altitude' => 424,
                        'country'  => 'AT',
                ),
                'innsbruck'     => array(
                        'name'     => 'Innsbruck',
                        'lat'      => 47.2692,
                        'lon'      => 11.4041,
                        'altitude' => 574,
                        'country'  => 'AT',
                ),
                'klagenfurt'    => array(
                        'name'     => 'Klagenfurt',
                        'lat'      => 46.6247,
                        'lon'      => 14.3050,
                        'altitude' => 446,
                        'country'  => 'AT',
                ),
                'graz'          => array(
                        'name'     => 'Graz',
                        'lat'      => 47.0707,
                        'lon'      => 15.4395,
                        'altitude' => 353,
                        'country'  => 'AT',
                ),
                'eisenstadt'    => array(
                        'name'     => 'Eisenstadt',
                        'lat'      => 47.8456,
                        'lon'      => 16.5233,
                        'altitude' => 182,
                        'country'  => 'AT',
                ),
                'bregenz'       => array(
                        'name'     => 'Bregenz',
                        'lat'      => 47.5031,
                        'lon'      => 9.7471,
                        'altitude' => 398,
                        'country'  => 'AT',
                ),
                'wels'          => array(
                        'name'     => 'Wels',
                        'lat'      => 48.1575,
                        'lon'      => 14.0367,
                        'altitude' => 317,
                        'country'  => 'AT',
                ),
                'villach'       => array(
                        'name'     => 'Villach',
                        'lat'      => 46.6103,
                        'lon'      => 13.8558,
                        'altitude' => 501,
                        'country'  => 'AT',
                ),
                'wiener-neustadt' => array(
                        'name'     => 'Wiener Neustadt',
                        'lat'      => 47.8136,
                        'lon'      => 16.2436,
                        'altitude' => 265,
                        'country'  => 'AT',
                ),
        );

        /**
         * The places of the list, the capital first.
         *
         * @param string[] $ids Ids in the wanted order.
         * @return array<int,array{id:string,name:string,lat:float,lon:float,altitude:int,country:string}>
         */
        public static function many( array $ids ): array {
                $places = array();
                foreach ( $ids as $id ) {
                        $place = self::get( $id );
                        if ( null !== $place ) {
                                $places[] = $place;
                        }
                }
                return $places;
        }

        /**
         * One place of the list, null if it is not on it.
         *
         * @param string $id Id.
         * @return array{id:string,name:string,lat:float,lon:float,altitude:int,country:string}|null
         */
        public static function get( string $id ): ?array {
                $id = sanitize_key( $id );
                if ( ! isset( self::CITIES[ $id ] ) ) {
                        return null;
                }
                return array( 'id' => $id ) + self::CITIES[ $id ];
        }

        /**
         * All places for the choice in the workspace.
         *
         * @return array<int,array{id:string,name:string}>
         */
        public static function offer(): array {
                $offer = array();
                foreach ( self::CITIES as $id => $place ) {
                        $offer[] = array(
                                'id'   => $id,
                                'name' => $place['name'],
                        );
                }
                return $offer;
        }

        /**
         * Where a place lies on the map of the chosen ones, 0 to 1 of its width and height, north on
         * top. A single place stands in the middle; a minimum spread keeps neighbouring places apart.
         *
         * @param array<int,array{lat:float,lon:float}> $places Places of the report, in their order.
         * @return array<int,array{x:float,y:float}>
         */
        public static function spots( array $places ): array {
                $lats = array_column( $places, 'lat' );
                $lons = array_column( $places, 'lon' );
                if ( count( $places ) < 2 ) {
                        return array_fill( 0, max( 1, count( $places ) ), array( 'x' => 0.5, 'y' => 0.5 ) );
                }
                $min_lat = min( $lats );
                $max_lat = max( $lats );
                $min_lon = min( $lons );
                $max_lon = max( $lons );
                // At least a tenth of a degree, so that two places of one town do not sit on one dot.
                $span_lat = max( 0.1, $max_lat - $min_lat );
                $span_lon = max( 0.1, $max_lon - $min_lon );
                $spots    = array();
                foreach ( $places as $place ) {
                        $x       = 0.08 + 0.84 * ( $place['lon'] - $min_lon ) / $span_lon;
                        $y       = 0.08 + 0.84 * ( $max_lat - $place['lat'] ) / $span_lat;
                        $spots[] = array(
                                'x' => round( $x, 3 ),
                                'y' => round( $y, 3 ),
                        );
                }
                return $spots;
        }
}
