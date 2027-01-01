<?php
/**
 * The forecast of the Norwegian Meteorological Institute.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather;

use Autonewshost\Newsdesk\Fetch\Url;

defined( 'ABSPATH' ) || exit;

/**
 * The service the weather report starts with. It is free, needs no key and covers the whole world,
 * which is why it carries no gusts: its answer of today has none (see issue #594, Stufe 1). Its
 * answer is foreign input, read strictly and never taken as an instruction.
 *
 * The terms ask for an identifying user agent and for the licence line to be shown.
 */
final class MetNorway {

        public const NAME = 'MET Norway';

        /**
         * The licence line of the service, as its terms of use ask for it.
         */
        public const ATTRIBUTION = 'Data: MET Norway, CC BY 4.0 and NLOD - https://www.met.no';

        public const ENDPOINT = 'https://api.met.no/weatherapi/locationforecast/2.0/compact';

        /**
         * How many hours of the answer are kept: three days are enough for the board.
         */
        public const MAX_HOURS = 72;

        /**
         * How many hours an answer must hold to be of use.
         */
        public const MIN_HOURS = 6;

        /**
         * Reads an address, for tests replaced by a callable( string $url ): array{code:int,body:string}|\WP_Error.
         *
         * @var callable
         */
        private $http;

        /**
         * Constructor.
         *
         * @param callable|null $http Replaces the request (tests).
         */
        public function __construct( ?callable $http = null ) {
                $this->http = $http ?? array( self::class, 'get' );
        }

        /**
         * The forecast of one place.
         *
         * @param array{id:string,name:string,lat:float,lon:float} $place Place.
         * @param \DateTimeImmutable                               $now   Time of the broadcast.
         * @return Forecast|\WP_Error
         */
        public function forecast( array $place, \DateTimeImmutable $now ) {
                $url = self::url( $place );
                if ( ! Url::allowed( $url, true ) ) {
                        return new \WP_Error( 'anh_weather_address', __( 'The address of this service is not allowed.', 'autonewshost' ) );
                }
                $answer = ( $this->http )( $url );
                if ( is_wp_error( $answer ) ) {
                        return $answer;
                }
                $code = (int) ( $answer['code'] ?? 0 );
                $body = (string) ( $answer['body'] ?? '' );
                if ( $code < 200 || $code > 299 || '' === trim( $body ) ) {
                        return new \WP_Error( 'anh_weather_answer', __( 'The weather service did not answer.', 'autonewshost' ) );
                }
                return self::read( $place, $body, $now->getTimestamp() );
        }

        /**
         * The address of one place, rounded to four decimals as the terms ask for.
         *
         * @param array{lat:float,lon:float} $place Place.
         */
        public static function url( array $place ): string {
                return self::ENDPOINT . '?lat=' . rawurlencode( number_format( (float) $place['lat'], 4, '.', '' ) )
                        . '&lon=' . rawurlencode( number_format( (float) $place['lon'], 4, '.', '' ) );
        }

        /**
         * Reads the answer of the service: hours with temperature, wind, rain and a symbol.
         *
         * @param array{id:string,name:string,lat:float,lon:float} $place Place.
         * @param string                                           $body  Answer.
         * @param int                                              $now   Time of the broadcast.
         * @return Forecast|\WP_Error
         */
        public static function read( array $place, string $body, int $now ) {
                $data   = json_decode( $body, true );
                $series = is_array( $data ) ? ( $data['properties']['timeseries'] ?? null ) : null;
                if ( ! is_array( $series ) ) {
                        return new \WP_Error( 'anh_weather_answer', __( 'The weather service did not answer with hours.', 'autonewshost' ) );
                }
                $hours = array();
                foreach ( $series as $entry ) {
                        if ( ! is_array( $entry ) ) {
                                continue;
                        }
                        $time    = strtotime( (string) ( $entry['time'] ?? '' ) );
                        $details = $entry['data']['instant']['details'] ?? null;
                        if ( false === $time || ! is_array( $details ) || ! isset( $details['air_temperature'] ) || ! is_numeric( $details['air_temperature'] ) ) {
                                continue;
                        }
                        if ( $time < $now - DAY_IN_SECONDS ) {
                                continue;
                        }
                        $next = $entry['data']['next_1_hours'] ?? $entry['data']['next_6_hours'] ?? array();
                        $rain = is_array( $next ) && isset( $next['details']['precipitation_amount'] ) && is_numeric( $next['details']['precipitation_amount'] )
                                ? (float) $next['details']['precipitation_amount']
                                : 0.0;
                        $hours[] = array(
                                'time'   => $time,
                                'temp'   => (float) $details['air_temperature'],
                                // The service gives metres per second, the report speaks kilometres per hour.
                                'wind'   => isset( $details['wind_speed'] ) && is_numeric( $details['wind_speed'] ) ? (float) $details['wind_speed'] * 3.6 : 0.0,
                                'rain'   => $rain,
                                'symbol' => Symbols::from_code( (string) ( is_array( $next ) ? ( $next['summary']['symbol_code'] ?? '' ) : '' ) ),
                        );
                        if ( count( $hours ) >= self::MAX_HOURS ) {
                                break;
                        }
                }
                if ( count( $hours ) < self::MIN_HOURS ) {
                        return new \WP_Error( 'anh_weather_answer', __( 'The weather service did not answer with enough hours.', 'autonewshost' ) );
                }
                $updated = strtotime( (string) ( $data['properties']['meta']['updated_at'] ?? '' ) );
                return new Forecast(
                        array(
                                'id'   => (string) ( $place['id'] ?? '' ),
                                'name' => (string) ( $place['name'] ?? '' ),
                                'lat'  => (float) ( $place['lat'] ?? 0 ),
                                'lon'  => (float) ( $place['lon'] ?? 0 ),
                        ),
                        self::NAME,
                        self::ATTRIBUTION,
                        false === $updated ? $now : $updated,
                        $hours
                );
        }

        /**
         * One request, with a short time to answer, without cookies and with a name for the service.
         *
         * @param string $url Address.
         * @return array{code:int,body:string}|\WP_Error
         */
        public static function get( string $url ) {
                $answer = wp_remote_get(
                        $url,
                        array(
                                'timeout'     => 10,
                                'redirection' => 2,
                                'headers'     => array( 'Accept' => 'application/json' ),
                                'user-agent'  => 'autonewshost/' . ( defined( 'ANH_VERSION' ) ? ANH_VERSION : '1' ) . ' ' . home_url( '/' ),
                        )
                );
                if ( is_wp_error( $answer ) ) {
                        return new \WP_Error( 'anh_weather_unreachable', __( 'The weather service cannot be reached now.', 'autonewshost' ) );
                }
                return array(
                        'code' => (int) wp_remote_retrieve_response_code( $answer ),
                        'body' => (string) wp_remote_retrieve_body( $answer ),
                );
        }
}
