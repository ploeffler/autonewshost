<?php
/**
 * The suggestions and the wording of a model.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

use Autonewshost\Ai\Gateway;
use Autonewshost\Ai\GatewayException;
use Autonewshost\Ai\LimitReached;
use Autonewshost\Ai\Request;
use Autonewshost\Ai\Unavailable;
use Autonewshost\Saying\Names;

defined( 'ABSPATH' ) || exit;

/**
 * Models invent events and years, so a model here only ever chooses from the events of the day article
 * and words one of them anew: it may not add an event, may not name a year (the number of years is
 * arithmetic) and may not copy a sentence. Its wording waits for a person before it goes on air.
 */
final class Model {

        public const PURPOSE = 'on_this_day_writing';

        /**
         * How many events a model suggests.
         */
        public const PICKS = 3;

        /**
         * What the model is told.
         */
        public const SYSTEM = 'You word one short item for a daily clip about an event that happened on this day in an earlier year. You get a numbered list of events that stand in the day article of Wikipedia. Choose three of them, best a round anniversary or one with a link to current affairs, and word the first one in your own words, 25 to 60 words, in German. Never add an event that is not in the list, never name a year or a number of years, never quote a sentence of the list, never name a living person and never joke about victims. Answer with JSON: {"picks": [id, id, id], "event": id, "text": "..."}';

        /**
         * Constructor.
         *
         * @param Gateway $gateway AI access.
         */
        public function __construct( private readonly Gateway $gateway ) {}

        /**
         * The order of the model and its wording of one event.
         *
         * @param int                 $newsroom_id Newsroom.
         * @param Event[]             $events      Events of the day, all from the day article.
         * @param \DateTimeImmutable  $now         Time of the broadcast.
         * @return array{picks:int[],event:int,text:string}|\WP_Error
         */
        public function suggest( int $newsroom_id, array $events, \DateTimeImmutable $now ) {
                if ( ! $events ) {
                        return new \WP_Error( 'anh_otd_ai_events', __( 'The day article lists no event to suggest.', 'autonewshost' ) );
                }
                $list = array();
                foreach ( $events as $event ) {
                        $list[] = sprintf(
                                '%d | %d | %s | %s',
                                $event->id,
                                $event->year,
                                $event->section,
                                $event->headline
                        );
                }
                try {
                        $answer = $this->gateway->complete(
                                new Request(
                                        self::PURPOSE,
                                        "Ereignisse:\n" . implode( "\n", $list ),
                                        self::SYSTEM,
                                        array(
                                                'type'       => 'object',
                                                'properties' => array(
                                                        'picks' => array(
                                                                'type'  => 'array',
                                                                'items' => array( 'type' => 'integer' ),
                                                        ),
                                                        'event' => array( 'type' => 'integer' ),
                                                        'text'  => array( 'type' => 'string' ),
                                                ),
                                                'required'   => array( 'picks', 'event', 'text' ),
                                        ),
                                        'write',
                                        0,
                                        0,
                                        $newsroom_id
                                )
                        );
                } catch ( LimitReached | Unavailable $error ) {
                        throw $error;
                } catch ( GatewayException $error ) {
                        return new \WP_Error( 'anh_otd_ai', __( 'The model did not answer.', 'autonewshost' ) );
                }
                $known = array();
                foreach ( $events as $event ) {
                        $known[ $event->id ] = $event;
                }
                $picks = array();
                foreach ( (array) ( $answer->data['picks'] ?? array() ) as $id ) {
                        $id = (int) $id;
                        // Only events of the day article are chosen; the model adds none.
                        if ( isset( $known[ $id ] ) && ! in_array( $id, $picks, true ) ) {
                                $picks[] = $id;
                        }
                }
                $event = (int) ( $answer->data['event'] ?? 0 );
                if ( ! isset( $known[ $event ] ) ) {
                        return new \WP_Error( 'anh_otd_ai_pick', __( 'The model chose an event that the day article does not list.', 'autonewshost' ) );
                }
                if ( ! in_array( $event, $picks, true ) ) {
                        array_unshift( $picks, $event );
                }
                $text = self::clean( (string) ( $answer->data['text'] ?? $answer->text ?? '' ) );
                $wrong = self::fault( $text, $known[ $event ] );
                if ( '' !== $wrong ) {
                        return new \WP_Error( 'anh_otd_ai_text', $wrong );
                }
                return array(
                        'picks' => array_slice( $picks, 0, self::PICKS ),
                        'event' => $event,
                        'text'  => $text,
                );
        }

        /**
         * What is wrong with a wording, empty if nothing is.
         *
         * @param string $text  Wording of the model.
         * @param Event  $event Event it words.
         */
        public static function fault( string $text, Event $event ): string {
                $words = count( Similarity::words( $text ) );
                if ( $words < 15 || $words > 90 ) {
                        return __( 'The model did not word the event in the right length.', 'autonewshost' );
                }
                if ( Similarity::too_close( $text, $event->headline ) ) {
                        return __( 'The model copied the wording of Wikipedia.', 'autonewshost' );
                }
                if ( preg_match( '/\b(?:1[0-9]{3}|20[0-9]{2})\b/u', $text ) ) {
                        return __( 'The model named a year. The number of years is calculated, not worded.', 'autonewshost' );
                }
                $names = Names::found( $text );
                if ( $names ) {
                        return sprintf(
                                /* translators: %s: names found in the text. */
                                __( 'The model named a person (%s).', 'autonewshost' ),
                                implode( ', ', $names )
                        );
                }
                return '';
        }

        /**
         * A wording in the shape that is stored.
         *
         * @param string $text Wording.
         */
        private static function clean( string $text ): string {
                $text = (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) );
                return trim( $text, " \t\n\r\0\x0B\"„“”'»«" );
        }
}
