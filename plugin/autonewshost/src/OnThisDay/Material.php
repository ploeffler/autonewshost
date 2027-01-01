<?php
/**
 * The event of the day a show tells.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

use Autonewshost\Ai\GatewayException;
use Autonewshost\Ai\LimitReached;
use Autonewshost\Ai\Unavailable;
use Autonewshost\Script\Segment;
use Autonewshost\Writing\Service;

defined( 'ABSPATH' ) || exit;

/**
 * The source of a show type without news: it reads the day article of Wikipedia, keeps its events in
 * the collection, has a model choose and word one of them, and hands the first event that a person
 * released and that its article confirms to the script. If nothing passes, the episode says why it is
 * left out instead of telling an event nobody checked. Only German is offered, because the day
 * articles are German.
 */
final class Material {

        /**
         * Reads the day article (tests replace it).
         *
         * @var callable
         */
        private $source;

        /**
         * Chooses and words with the model (tests replace it).
         *
         * @var callable
         */
        private $ai;

        /**
         * Checks an event against its article (tests replace it).
         *
         * @var callable
         */
        private $verify;

        /**
         * The time of the broadcast (tests).
         *
         * @var callable
         */
        private $now;

        /**
         * Constructor.
         *
         * @param callable|null $source Replaces Wikipedia::day() (tests).
         * @param callable|null $ai     Replaces Model::suggest() (tests).
         * @param callable|null $verify Replaces Verify::check() (tests).
         * @param callable|null $now    Replaces the current time (tests).
         */
        public function __construct( ?callable $source = null, ?callable $ai = null, ?callable $verify = null, ?callable $now = null ) {
                $reader         = new Wikipedia();
                $checker        = new Verify();
                $this->source   = $source ?? static fn( string $day, string $language ): array|\WP_Error => $reader->day( $day, $language );
                $this->ai       = $ai ?? array( self::class, 'suggest' );
                $this->verify   = $verify ?? static fn( Event $event ): array => $checker->check( $event );
                $this->now      = $now ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable( 'now', wp_timezone() );
        }

        /**
         * The block of this episode.
         *
         * @param array<string,mixed> $show   Show.
         * @param array<string,mixed> $format Format.
         * @return Segment[]|\WP_Error
         */
        public function __invoke( array $show, array $format ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- signature of the material callable.
                $show_id  = (int) ( $show['id'] ?? 0 );
                $settings = Settings::get( $show_id );
                $language = (string) ( $show['language'] ?? '' ) ?: 'de';
                $now      = ( $this->now )();
                if ( 'de' !== $language ) {
                        return new \WP_Error( 'anh_otd_language', __( 'The day articles are German; this show speaks another language.', 'autonewshost' ) );
                }
                $day  = $now->format( 'm-d' );
                $read = ( $this->source )( $day, $language );
                if ( is_wp_error( $read ) ) {
                        return $read;
                }
                foreach ( (array) ( $read['events'] ?? array() ) as $event ) {
                        if ( $event instanceof Event ) {
                                Store::add( $event );
                        }
                }
                $events = Store::of_day( $day, $language );
                if ( ! $events ) {
                        return new \WP_Error( 'anh_otd_empty', __( 'The day article of Wikipedia lists no event that can be read.', 'autonewshost' ) );
                }
                $tried = array();
                $picks = array();
                $ai    = false;
                if ( ! empty( $settings['ai'] ) ) {
                        $suggest = ( $this->ai )( $show_id, $events, $now );
                        if ( is_wp_error( $suggest ) ) {
                                $tried[] = __( 'the model', 'autonewshost' ) . ': ' . $suggest->get_error_message();
                        } else {
                                $picks = (array) ( $suggest['picks'] ?? array() );
                                $ai    = true;
                                if ( (int) ( $suggest['event'] ?? 0 ) > 0 && '' !== (string) ( $suggest['text'] ?? '' ) ) {
                                        // A wording of a model waits for a person, so it is kept before the episode says so.
                                        Store::set_text( (int) $suggest['event'], (string) $suggest['text'] );
                                }
                        }
                }
                $events = Store::of_day( $day, $language );
                $verify = function ( Event $event ): bool {
                        $checked = ( $this->verify )( $event );
                        return is_array( $checked ) && ! empty( $checked['ok'] );
                };
                $event  = Pick::choose( $events, $picks, $settings, $now, $language, $verify );
                if ( ! $event ) {
                        $tried[] = sprintf(
                                /* translators: %d: number of events of the day in the collection. */
                                _n( '%d event of the day is in the collection, none of them released and confirmed', '%d events of the day are in the collection, none of them released and confirmed', count( $events ), 'autonewshost' ),
                                count( $events )
                        );
                        return new \WP_Error(
                                'anh_otd_none',
                                sprintf(
                                        /* translators: %s: what stood in the way. */
                                        __( 'No event for this episode: %s', 'autonewshost' ),
                                        implode( '; ', $tried )
                                )
                        );
                }
                $years = Years::since( $event, $now );
                $block = Speech::block( $event, $years );
                Store::mark_used( (int) $event->id, $now->getTimestamp() );
                Used::remember( $show_id, $event, $block, $years, $ai );
                return array( new Segment( 'on_this_day', $block, 0, $ai ? Segment::ORIGIN_AI : Segment::ORIGIN_SOURCE ) );
        }

        /**
         * Has the model choose and word, with the model of the newsroom.
         *
         * @param int                $newsroom_id Newsroom.
         * @param Event[]            $events      Events of the day.
         * @param \DateTimeImmutable $now         Time of the broadcast.
         * @return array{picks:int[],event:int,text:string}|\WP_Error
         */
        public static function suggest( int $newsroom_id, array $events, \DateTimeImmutable $now ) {
                $gateway = Service::gateway( $newsroom_id );
                if ( is_wp_error( $gateway ) ) {
                        return $gateway;
                }
                try {
                        return ( new Model( $gateway ) )->suggest( $newsroom_id, $events, $now );
                } catch ( LimitReached | Unavailable $error ) {
                        throw $error;
                } catch ( GatewayException $error ) {
                        return new \WP_Error( 'anh_otd_ai', __( 'The model did not answer.', 'autonewshost' ) );
                }
        }
}
