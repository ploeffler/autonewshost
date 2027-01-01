<?php
/**
 * What one place is expected to get, hour by hour.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather;

defined( 'ABSPATH' ) || exit;

/**
 * The answer of one service for one place, already in the units of the report: degrees Celsius,
 * kilometres per hour, litres per square metre, a symbol of Symbols::ALL. The hours are cut into the
 * days of the site's time zone here, so a day with a change of the clocks has 23 or 25 hours and
 * still counts as complete.
 *
 * Every value a card shows is rounded here, once, so that the spoken text and the picture cannot
 * disagree.
 */
final class Forecast {

        /**
         * How many hours of today must be left for the report to speak about today.
         */
        public const MIN_HOURS_TODAY = 3;

        /**
         * Constructor.
         *
         * @param array{id:string,name:string,lat:float,lon:float} $place       Place.
         * @param string                                          $service     Name of the service that answered.
         * @param string                                          $attribution Licence line of the service.
         * @param int                                             $updated     When the service made the data, unix time.
         * @param array<int,array{time:int,temp:float,wind:float,rain:float,symbol:string}> $hours Hours in order.
         */
        public function __construct(
                public readonly array $place,
                public readonly string $service,
                public readonly string $attribution,
                public readonly int $updated,
                public readonly array $hours
        ) {}

        /**
         * The forecast as it is kept between two episodes.
         *
         * @return array<string,mixed>
         */
        public function to_array(): array {
                return array(
                        'place'       => $this->place,
                        'service'     => $this->service,
                        'attribution' => $this->attribution,
                        'updated'     => $this->updated,
                        'hours'       => $this->hours,
                );
        }

        /**
         * Reads a kept forecast, null if it is not one.
         *
         * @param mixed $data Kept data.
         */
        public static function from_array( $data ): ?self {
                if ( ! is_array( $data ) || ! is_array( $data['place'] ?? null ) || ! is_array( $data['hours'] ?? null ) ) {
                        return null;
                }
                $hours = array();
                foreach ( $data['hours'] as $hour ) {
                        if ( ! is_array( $hour ) || ! isset( $hour['time'], $hour['temp'], $hour['wind'], $hour['rain'], $hour['symbol'] ) ) {
                                return null;
                        }
                        $hours[] = array(
                                'time'   => (int) $hour['time'],
                                'temp'   => (float) $hour['temp'],
                                'wind'   => (float) $hour['wind'],
                                'rain'   => (float) $hour['rain'],
                                'symbol' => in_array( $hour['symbol'], Symbols::ALL, true ) ? (string) $hour['symbol'] : 'cloudy',
                        );
                }
                if ( ! $hours ) {
                        return null;
                }
                return new self(
                        array(
                                'id'   => (string) ( $data['place']['id'] ?? '' ),
                                'name' => (string) ( $data['place']['name'] ?? '' ),
                                'lat'  => (float) ( $data['place']['lat'] ?? 0 ),
                                'lon'  => (float) ( $data['place']['lon'] ?? 0 ),
                        ),
                        (string) ( $data['service'] ?? '' ),
                        (string) ( $data['attribution'] ?? '' ),
                        (int) ( $data['updated'] ?? 0 ),
                        $hours
                );
        }

        /**
         * The rest of today: the values from now to the end of the local day, null if too little of it
         * is left or if the service does not reach that far.
         *
         * @param \DateTimeImmutable $now Time of the broadcast.
         * @return array{date:string,label:string,tmin:int,tmax:int,rain:float,wind:int,symbol:string,hours:int}|null
         */
        public function today( \DateTimeImmutable $now ): ?array {
                $day = $this->by_day()[ $now->setTimezone( wp_timezone() )->format( 'Y-m-d' ) ] ?? array();
                $day = array_values( array_filter( $day, static fn( array $hour ): bool => $hour['time'] >= $now->getTimestamp() - HOUR_IN_SECONDS / 2 ) );
                if ( count( $day ) < self::MIN_HOURS_TODAY ) {
                        return null;
                }
                return $this->summarise( $day, $now->setTimezone( wp_timezone() )->format( 'Y-m-d' ) );
        }

        /**
         * The next days that are complete, tomorrow first.
         *
         * @param \DateTimeImmutable $now   Time of the broadcast.
         * @param int                $count How many days at most.
         * @return array<int,array{date:string,label:string,tmin:int,tmax:int,rain:float,wind:int,symbol:string,hours:int}>
         */
        public function days( \DateTimeImmutable $now, int $count ): array {
                $days   = array();
                $zone   = wp_timezone();
                $today  = $now->setTimezone( $zone )->format( 'Y-m-d' );
                foreach ( $this->by_day() as $date => $hours ) {
                        if ( $date <= $today || ! self::complete( $date, $hours ) ) {
                                continue;
                        }
                        $days[] = $this->summarise( $hours, $date );
                        if ( count( $days ) >= $count ) {
                                break;
                        }
                }
                return $days;
        }

        /**
         * The temperature now, or of the next hour if the service starts later.
         *
         * @param \DateTimeImmutable $now Time of the broadcast.
         */
        public function temp( \DateTimeImmutable $now ): int {
                $temp = null;
                foreach ( $this->hours as $hour ) {
                        if ( $hour['time'] >= $now->getTimestamp() - HOUR_IN_SECONDS / 2 ) {
                                $temp = $hour['temp'];
                                break;
                        }
                }
                return (int) round( $temp ?? ( $this->hours[0]['temp'] ?? 0 ) );
        }

        /**
         * Whether the hours of a day are all there, also on a day with 23 or 25 hours.
         *
         * @param string                                                $date  Local date, Y-m-d.
         * @param array<int,array{time:int,temp:float,wind:float,rain:float,symbol:string}> $hours Hours of that day.
         */
        private static function complete( string $date, array $hours ): bool {
                $zone  = wp_timezone();
                $start = new \DateTimeImmutable( $date . ' 00:00:00', $zone );
                $end   = $start->modify( '+1 day' );
                $want  = (int) round( ( $end->getTimestamp() - $start->getTimestamp() ) / HOUR_IN_SECONDS );
                return count( $hours ) >= $want;
        }

        /**
         * The hours of this forecast by local date.
         *
         * @return array<string,array<int,array{time:int,temp:float,wind:float,rain:float,symbol:string}>>
         */
        private function by_day(): array {
                $zone  = wp_timezone();
                $found = array();
                foreach ( $this->hours as $hour ) {
                        $local           = ( new \DateTimeImmutable( '@' . $hour['time'] ) )->setTimezone( $zone );
                        $found[ $local->format( 'Y-m-d' ) ][] = $hour;
                }
                return $found;
        }

        /**
         * The values of one day, rounded as they are spoken and drawn.
         *
         * @param array<int,array{time:int,temp:float,wind:float,rain:float,symbol:string}> $hours Hours of the day.
         * @param string                                                                    $date  Local date.
         * @return array{date:string,label:string,tmin:int,tmax:int,rain:float,wind:int,symbol:string,hours:int}
         */
        private function summarise( array $hours, string $date ): array {
                $temps   = array_column( $hours, 'temp' );
                $winds   = array_column( $hours, 'wind' );
                $midday  = new \DateTimeImmutable( $date . ' 12:00:00', wp_timezone() );
                return array(
                        'date'   => $date,
                        'label'  => wp_date( 'D', $midday->getTimestamp(), wp_timezone() ),
                        'tmin'   => (int) round( min( $temps ) ),
                        'tmax'   => (int) round( max( $temps ) ),
                        'rain'   => round( array_sum( array_column( $hours, 'rain' ) ), 1 ),
                        'wind'   => (int) round( max( $winds ) ),
                        'symbol' => Symbols::worst( array_column( $hours, 'symbol' ) ),
                        'hours'  => count( $hours ),
                );
        }
}
