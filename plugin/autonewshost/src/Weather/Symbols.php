<?php
/**
 * The symbols a weather card can draw.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather;

defined( 'ABSPATH' ) || exit;

/**
 * The pictures of a weather card are drawn by the renderer from shapes, so a service only has to say
 * which of these few symbols it means. The names are the same in worker/anh_render/job.py.
 */
final class Symbols {

        /**
         * All symbols, the plainest first.
         */
        public const ALL = array( 'clear', 'partly', 'cloudy', 'overcast', 'rain', 'showers', 'snow', 'thunder' );

        /**
         * How bad a symbol is, so that a day with rain does not look clear.
         */
        private const RANK = array(
                'clear'    => 0,
                'partly'   => 1,
                'cloudy'   => 2,
                'overcast' => 3,
                'showers'  => 4,
                'rain'     => 5,
                'snow'     => 6,
                'thunder'  => 7,
        );

        /**
         * The symbol of a code of a service, "cloudy" if it is not known.
         *
         * @param string $code Symbol code, e.g. "lightrainshowers_day".
         */
        public static function from_code( string $code ): string {
                $code = strtolower( $code );
                if ( str_contains( $code, 'thunder' ) ) {
                        return 'thunder';
                }
                if ( str_contains( $code, 'snow' ) || str_contains( $code, 'sleet' ) ) {
                        return 'snow';
                }
                if ( str_contains( $code, 'showers' ) ) {
                        return 'showers';
                }
                if ( str_contains( $code, 'rain' ) ) {
                        return 'rain';
                }
                if ( str_contains( $code, 'fog' ) || str_contains( $code, 'cloudy' ) ) {
                        return 'cloudy';
                }
                if ( str_contains( $code, 'partly' ) || str_contains( $code, 'fair' ) ) {
                        return 'partly';
                }
                if ( str_contains( $code, 'clear' ) ) {
                        return 'clear';
                }
                return 'cloudy';
        }

        /**
         * The symbol that rules a day: the worst of it, so that a day with one hour of rain is no
         * clear day.
         *
         * @param string[] $symbols Symbols of the hours of one day.
         */
        public static function worst( array $symbols ): string {
                $worst = 'clear';
                foreach ( $symbols as $symbol ) {
                        if ( ( self::RANK[ $symbol ] ?? 0 ) > ( self::RANK[ $worst ] ?? 0 ) ) {
                                $worst = $symbol;
                        }
                }
                return $worst;
        }
}
