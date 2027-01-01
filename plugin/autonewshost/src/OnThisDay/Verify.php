<?php
/**
 * The second look at an event: the article behind it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

defined( 'ABSPATH' ) || exit;

/**
 * Compares an event of the day article with the article it links to: the day has to be named there
 * and the event has to be recognisable in its words. Both are Wikipedia, so this is a cross-check and
 * no independent confirmation, as the issue says.
 */
final class Verify {

        /**
         * How much of the event the article has to carry, from 0 to 1.
         */
        public const OVERLAP = 0.5;

        /**
         * Reads an article, for tests replaced by a callable( string $article, string $language ): string|\WP_Error.
         *
         * @var callable
         */
        private $read;

        /**
         * Constructor.
         *
         * @param callable|null $read Replaces Wikipedia::article() (tests).
         */
        public function __construct( ?callable $read = null ) {
                $reader     = new Wikipedia();
                $this->read = $read ?? static fn( string $article, string $language ): string|\WP_Error => $reader->article( $article, $language );
        }

        /**
         * Whether the article behind an event names the day and tells of the event.
         *
         * @param Event $event Event.
         * @return array{ok:bool,reason:string}
         */
        public function check( Event $event ): array {
                if ( '' === trim( $event->article ) ) {
                        return array(
                                'ok'     => false,
                                'reason' => __( 'The event links to no article.', 'autonewshost' ),
                        );
                }
                $text = ( $this->read )( $event->article, $event->language );
                if ( is_wp_error( $text ) ) {
                        return array(
                                'ok'     => false,
                                'reason' => $text->get_error_message(),
                        );
                }
                if ( ! self::names_day( (string) $text, $event->day ) ) {
                        return array(
                                'ok'     => false,
                                'reason' => __( 'The article does not name the day of the event.', 'autonewshost' ),
                        );
                }
                if ( Similarity::overlap( (string) $text, $event->headline ) < self::OVERLAP ) {
                        return array(
                                'ok'     => false,
                                'reason' => __( 'The article does not tell of this event.', 'autonewshost' ),
                        );
                }
                return array(
                        'ok'     => true,
                        'reason' => '',
                );
        }

        /**
         * Whether an article names a day of the year, such as "1. Januar".
         *
         * @param string $text Article.
         * @param string $day  Day as MM-DD.
         */
        public static function names_day( string $text, string $day ): bool {
                return str_contains( Similarity::normal( $text ), Similarity::normal( Wikitext::day_title( $day ) ) );
        }
}
