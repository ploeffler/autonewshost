<?php
/**
 * The blocks of the weather report.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather;

use Autonewshost\Script\Segment;

defined( 'ABSPATH' ) || exit;

/**
 * The source of a show type without news: it asks the service for every place the show has chosen,
 * builds the map of today and the board of the next days, and hands both blocks to the script. The
 * values of the blocks travel to the renderer in `data`, so the picture shows exactly what the words
 * say.
 *
 * Nothing here is worded by a model: a forecast is a measurement, and its sentences are fixed.
 */
final class Material {

        /**
         * Where the values come from (tests replace it).
         *
         * @var Fetcher
         */
        private Fetcher $fetcher;

        /**
         * The time of the broadcast (tests).
         *
         * @var callable
         */
        private $now;

        /**
         * Constructor.
         *
         * @param Fetcher|null   $fetcher Replaces the service (tests).
         * @param callable|null  $now     Replaces the current time (tests).
         */
        public function __construct( ?Fetcher $fetcher = null, ?callable $now = null ) {
                $this->fetcher = $fetcher ?? new Fetcher();
                $this->now     = $now ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable( 'now', wp_timezone() );
        }

        /**
         * The blocks of this episode.
         *
         * @param array<string,mixed> $show   Show.
         * @param array<string,mixed> $format Format.
         * @return Segment[]|\WP_Error
         */
        public function __invoke( array $show, array $format ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- signature of the material callable.
                $show_id  = (int) ( $show['id'] ?? 0 );
                $settings = Settings::get( $show_id );
                $language = (string) ( $show['language'] ?? '' ) ?: 'de';
                if ( ! in_array( $language, Speech::LANGUAGES, true ) ) {
                        return new \WP_Error( 'anh_weather_language', __( 'The weather report is offered in German and English; this show speaks another language.', 'autonewshost' ) );
                }
                $places = Places::many( $settings['places'] );
                if ( ! $places ) {
                        return new \WP_Error( 'anh_weather_places', __( 'This show has chosen no place for its weather report.', 'autonewshost' ) );
                }
                $now   = ( $this->now )();
                $found = $this->fetcher->many( $places, $now );
                if ( ! $found['forecasts'] ) {
                        return new \WP_Error(
                                'anh_weather_none',
                                sprintf(
                                        /* translators: %s: what the service said for each place. */
                                        __( 'No weather for this episode: %s', 'autonewshost' ),
                                        implode( '; ', $found['errors'] )
                                )
                        );
                }
                $rows  = self::rows( $found['forecasts'], $now );
                $board = self::board( $found['forecasts'], $now, (int) $settings['days'] );
                $blocks = array();
                if ( $rows ) {
                        $blocks[] = new Segment( 'weather', Speech::map( $rows, $language ), 0, Segment::ORIGIN_SOURCE, 0, '', array(), array(), false, self::map_data( $rows, $found['forecasts'][0], $language ) );
                }
                if ( $board ) {
                        $blocks[] = new Segment( 'weather', Speech::days( $board['place'], $board['days'], $language ), 0, Segment::ORIGIN_SOURCE, 0, '', array(), array(), false, self::days_data( $board, $found['forecasts'][0], $language ) );
                }
                if ( ! $blocks ) {
                        return new \WP_Error( 'anh_weather_none', __( 'No weather for this episode: the service has no complete data for today and none for the next days.', 'autonewshost' ) );
                }
                // The service is named in the last block, and a check makes sure it stays there.
                $first   = $found['forecasts'][0];
                $last    = $blocks[ count( $blocks ) - 1 ];
                $source  = Speech::source( $first->service, ( new \DateTimeImmutable( '@' . $first->updated ) )->setTimezone( wp_timezone() ), $language );
                $blocks[ count( $blocks ) - 1 ] = $last->reworded( trim( $last->text . ' ' . $source ), Segment::ORIGIN_SOURCE );
                Used::remember( $show_id, array_values( array_map( static fn( Segment $block ): array => $block->data, $blocks ) ), $first->updated, $first->service, $now->getTimestamp() );
                return $blocks;
        }

        /**
         * The places of today, in the order the show wants them.
         *
         * @param Forecast[]         $forecasts Forecasts.
         * @param \DateTimeImmutable $now       Time of the broadcast.
         * @return array<int,array{name:string,temp:int,tmin:int,tmax:int,rain:float,wind:int,symbol:string,x:float,y:float}>
         */
        private static function rows( array $forecasts, \DateTimeImmutable $now ): array {
                $rows = array();
                foreach ( $forecasts as $forecast ) {
                        $today = $forecast->today( $now );
                        if ( ! $today ) {
                                continue;
                        }
                        $rows[] = array(
                                'name'   => (string) $forecast->place['name'],
                                'temp'   => $forecast->temp( $now ),
                                'tmin'   => $today['tmin'],
                                'tmax'   => $today['tmax'],
                                'rain'   => $today['rain'],
                                'wind'   => $today['wind'],
                                'symbol' => $today['symbol'],
                        );
                }
                $spots = Places::spots( array_map( static fn( Forecast $forecast ): array => $forecast->place, $forecasts ) );
                foreach ( $rows as $number => $row ) {
                        $rows[ $number ]['x'] = $spots[ $number ]['x'] ?? 0.5;
                        $rows[ $number ]['y'] = $spots[ $number ]['y'] ?? 0.5;
                }
                return $rows;
        }

        /**
         * The days of the board: those of the first place that has complete ones.
         *
         * @param Forecast[]         $forecasts Forecasts.
         * @param \DateTimeImmutable $now       Time of the broadcast.
         * @param int                $count     How many days at most.
         * @return array{place:string,days:array<int,array{date:string,label:string,tmin:int,tmax:int,rain:float,wind:int,symbol:string}>}|null
         */
        private static function board( array $forecasts, \DateTimeImmutable $now, int $count ): ?array {
                foreach ( $forecasts as $forecast ) {
                        $days = $forecast->days( $now, $count );
                        if ( $days ) {
                                return array(
                                        'place' => (string) $forecast->place['name'],
                                        'days'  => $days,
                                );
                        }
                }
                return null;
        }

        /**
         * The values of the map block, as the renderer draws them.
         *
         * @param array<int,array<string,mixed>> $rows     Places of today.
         * @param Forecast                       $leading  Forecast that names the service.
         * @param string                         $language Language of the episode.
         * @return array<string,mixed>
         */
        private static function map_data( array $rows, Forecast $leading, string $language ): array {
                return array(
                        'kind'        => 'map',
                        'service'     => $leading->service,
                        'attribution' => $leading->attribution,
                        'updated'     => Speech::stamp( $leading->updated, $language ),
                        'places'      => array_map(
                                static fn( array $row ): array => array(
                                        'name'   => $row['name'],
                                        'x'      => $row['x'],
                                        'y'      => $row['y'],
                                        'temp'   => $row['temp'],
                                        'tmin'   => $row['tmin'],
                                        'tmax'   => $row['tmax'],
                                        'wind'   => $row['wind'],
                                        'gust'   => null,
                                        'rain'   => $row['rain'],
                                        'symbol' => $row['symbol'],
                                ),
                                $rows
                        ),
                        'days'        => array(),
                );
        }

        /**
         * The values of the board block, as the renderer draws them.
         *
         * @param array{place:string,days:array<int,array<string,mixed>>} $board    Board.
         * @param Forecast                                                $leading  Forecast that names the service.
         * @param string                                                  $language Language of the episode.
         * @return array<string,mixed>
         */
        private static function days_data( array $board, Forecast $leading, string $language ): array {
                return array(
                        'kind'        => 'days',
                        'service'     => $leading->service,
                        'attribution' => $leading->attribution,
                        'updated'     => Speech::stamp( $leading->updated, $language ),
                        'place'       => $board['place'],
                        'places'      => array(),
                        'days'        => array_map(
                                static fn( array $day ): array => array(
                                        'label'  => $day['label'],
                                        'date'   => $day['date'],
                                        'symbol' => $day['symbol'],
                                        'tmax'   => $day['tmax'],
                                        'tmin'   => $day['tmin'],
                                        'rain'   => $day['rain'],
                                        'wind'   => $day['wind'],
                                        'gust'   => null,
                                ),
                                $board['days']
                        ),
                );
        }
}
