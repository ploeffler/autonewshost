<?php
/**
 * Where the values of a weather report come from.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather;

defined( 'ABSPATH' ) || exit;

/**
 * Asks the service of a place, keeps its answer for a while and never asks twice within that time.
 * The services stand behind one interface, so Stufe 2 adds one here (GeoSphere Austria for places in
 * Austria) without touching the report.
 */
final class Fetcher {

        /**
         * Minutes an answer is kept. The service renews its data hourly; fifteen minutes stay well
         * inside that, and a show that runs again does not ask again.
         */
        public const CACHE_MINUTES = 15;

        /**
         * How many requests the whole site may make within an hour.
         */
        public const PER_HOUR = 120;

        /**
         * The services, by country; the first one is the default.
         *
         * @var array<string,object>
         */
        private array $services;

        /**
         * Constructor.
         *
         * @param object|null $service Replaces the service (tests).
         */
        public function __construct( ?object $service = null ) {
                $this->services = array( 'default' => $service ?? new MetNorway() );
        }

        /**
         * The forecast of one place, from the cache if it was asked within its validity.
         *
         * @param array{id:string,name:string,lat:float,lon:float,country?:string} $place Place.
         * @param \DateTimeImmutable                                               $now   Time of the broadcast.
         * @return Forecast|\WP_Error
         */
        public function forecast( array $place, \DateTimeImmutable $now ) {
                $key    = self::key( $place );
                $kept   = get_transient( $key );
                $cached = Forecast::from_array( $kept );
                if ( $cached ) {
                        return $cached;
                }
                if ( ! $this->may_ask() ) {
                        return new \WP_Error( 'anh_weather_limit', __( 'The weather service was asked too often. The next episode asks again.', 'autonewshost' ) );
                }
                $forecast = $this->services['default']->forecast( $place, $now );
                if ( is_wp_error( $forecast ) ) {
                        return $forecast;
                }
                set_transient( $key, $forecast->to_array(), self::CACHE_MINUTES * MINUTE_IN_SECONDS );
                return $forecast;
        }

        /**
         * The forecasts of several places, in their order. A place whose service does not answer is
         * left out; the reason of the first one is kept.
         *
         * @param array<int,array{id:string,name:string,lat:float,lon:float,country?:string}> $places Places.
         * @param \DateTimeImmutable                                                         $now    Time of the broadcast.
         * @return array{forecasts:Forecast[],errors:string[]}
         */
        public function many( array $places, \DateTimeImmutable $now ): array {
                $forecasts = array();
                $errors    = array();
                foreach ( $places as $place ) {
                        $forecast = $this->forecast( $place, $now );
                        if ( is_wp_error( $forecast ) ) {
                                $errors[] = (string) ( $place['name'] ?? '' ) . ': ' . $forecast->get_error_message();
                                continue;
                        }
                        $forecasts[] = $forecast;
                }
                return array(
                        'forecasts' => $forecasts,
                        'errors'    => $errors,
                );
        }

        /**
         * Key of the answer of one place. Two shows that speak about the same place share it.
         *
         * @param array{id:string,lat:float,lon:float} $place Place.
         */
        public static function key( array $place ): string {
                return 'anh_weather_' . md5( (string) ( $place['id'] ?? '' ) . '|' . round( (float) $place['lat'], 3 ) . '|' . round( (float) $place['lon'], 3 ) );
        }

        /**
         * Whether another request is allowed within this hour.
         */
        private function may_ask(): bool {
                $calls = (int) get_transient( 'anh_weather_calls' );
                if ( $calls >= self::PER_HOUR ) {
                        return false;
                }
                set_transient( 'anh_weather_calls', $calls + 1, HOUR_IN_SECONDS );
                return true;
        }
}
