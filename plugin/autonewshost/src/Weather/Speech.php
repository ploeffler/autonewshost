<?php
/**
 * What the weather report says.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather;

defined( 'ABSPATH' ) || exit;

/**
 * The sentences of the two blocks, built from the values the picture shows, so that no model has to
 * write a number: a forecast is a measurement, not a text. Only German and English are offered,
 * because the sentences are fixed.
 */
final class Speech {

        /**
         * The languages of the report.
         */
        public const LANGUAGES = array( 'de', 'en' );

        /**
         * The words of one language.
         *
         * @param string $language Language of the episode.
         * @return array<string,string>
         */
        private static function words( string $language ): array {
                if ( 'en' === $language ) {
                        return array(
                                'today'   => 'The weather for today.',
                                'place'   => 'In %1$s %2$s degrees, down to %3$s in the night.',
                                'rain'    => 'Rain %1$s litres per square metre.',
                                'dry'     => 'No rain.',
                                'wind'    => 'Wind %s kilometres per hour.',
                                'nothing' => 'There are no complete data for today.',
                                'days'    => 'The outlook.',
                                'outlook' => 'The outlook for %s:',
                                'day'     => '%1$s up to %2$s degrees, down to %3$s in the night.',
                                'source'  => 'The data come from %1$s, as of %2$s. All values are forecasts.',
                                'when'    => 'j F Y, G:00',
                        );
                }
                return array(
                        'today'   => 'Das Wetter für heute.',
                        'place'   => 'In %1$s %2$s Grad, in der Nacht bis %3$s Grad.',
                        'rain'    => 'Regen %1$s Liter je Quadratmeter.',
                        'dry'     => 'Kein Regen.',
                        'wind'    => 'Wind %s Kilometer je Stunde.',
                        'nothing' => 'Für heute liegen keine vollständigen Daten vor.',
                        'days'    => 'Die Aussichten.',
                        'outlook' => 'Die Aussichten für %s:',
                        'day'     => 'Am %1$s bis %2$s Grad, in der Nacht %3$s Grad.',
                        'source'  => 'Die Daten stammen von %1$s, Stand %2$s. Alle Werte sind Vorhersagen.',
                        'when'    => 'j. F Y, G \\U\\h\\r',
                );
        }

        /**
         * The block of the map: what every place gets today.
         *
         * @param array<int,array{name:string,temp:int,tmin:int,tmax:int,rain:float,wind:int}> $places Places with their values.
         * @param string                                                                       $language Language of the episode.
         */
        public static function map( array $places, string $language ): string {
                $words = self::words( $language );
                $lines = array( $words['today'] );
                foreach ( $places as $place ) {
                        $lines[] = sprintf( $words['place'], $place['name'], self::number( $place['temp'] ), self::number( $place['tmin'] ) );
                        $lines[] = $place['rain'] > 0
                                ? sprintf( $words['rain'], self::number( $place['rain'] ) )
                                : $words['dry'];
                        $lines[] = sprintf( $words['wind'], self::number( $place['wind'] ) );
                }
                return implode( ' ', $lines );
        }

        /**
         * The block of the board: the next days of the first place.
         *
         * @param string                                                                       $place    Name of the place.
         * @param array<int,array{label:string,tmin:int,tmax:int,rain:float,wind:int}>          $days     Days in order.
         * @param string                                                                       $language Language of the episode.
         */
        public static function days( string $place, array $days, string $language ): string {
                $words = self::words( $language );
                $lines = array( sprintf( $words['outlook'], $place ) );
                foreach ( $days as $day ) {
                        $lines[] = sprintf( $words['day'], $day['label'], self::number( $day['tmax'] ), self::number( $day['tmin'] ) );
                        if ( $day['rain'] > 0 ) {
                                $lines[] = sprintf( $words['rain'], self::number( $day['rain'] ) );
                        }
                }
                return implode( ' ', $lines );
        }

        /**
         * The sentence that names the service and when it made the data. It cannot be left out.
         *
         * @param string             $service  Name of the service.
         * @param \DateTimeImmutable $updated  When the service made the data.
         * @param string             $language Language of the episode.
         */
        public static function source( string $service, \DateTimeImmutable $updated, string $language ): string {
                $words = self::words( $language );
                return sprintf( $words['source'], $service, wp_date( $words['when'], $updated->getTimestamp(), wp_timezone() ) );
        }

        /**
         * When the service made the data, as the card and the words show it.
         *
         * @param int    $updated  Unix time of the data.
         * @param string $language Language of the episode.
         */
        public static function stamp( int $updated, string $language ): string {
                $words = self::words( $language );
                $stamp = wp_date( 'j. F Y, G:i', $updated, wp_timezone() );
                return 'en' === $language ? 'as of ' . $stamp : 'Stand ' . $stamp;
        }

        /**
         * A number as the report says it: whole numbers plain, one decimal with a comma.
         *
         * @param float|int $value Value.
         */
        public static function number( $value ): string {
                $value   = (float) $value;
                $rounded = round( $value, 1 );
                return abs( $rounded - round( $rounded ) ) < 0.05 ? (string) (int) round( $rounded ) : number_format( $rounded, 1, ',', '' );
        }
}
