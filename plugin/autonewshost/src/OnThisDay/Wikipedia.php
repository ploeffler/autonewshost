<?php
/**
 * The day articles of Wikipedia.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

use Autonewshost\Newsdesk\Fetch\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Asks the day article of a day at most once a day and at most ten times a minute, with a note on the
 * plugin in the user agent and without personal data. The answer is foreign input: it is read into
 * the collection and never handed to a model as an instruction.
 */
final class Wikipedia {

        /**
         * Address of the general interface.
         */
        public const API = 'https://de.wikipedia.org/w/api.php';

        /**
         * How many answers Wikipedia may give within a minute. Wikimedia allows far more with a note
         * on the tool; one day needs one request.
         */
        public const PER_MINUTE = 10;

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
         * The source of a day article and the events it lists.
         *
         * @param string $day      Day as MM-DD.
         * @param string $language Language of the article.
         * @return array{wikitext:string,events:Event[]}|\WP_Error
         */
        public function day( string $day, string $language = 'de' ) {
                $cached = $this->cached( 'day', $day, $language );
                if ( is_array( $cached ) && isset( $cached['wikitext'] ) ) {
                        return array(
                                'wikitext' => (string) $cached['wikitext'],
                                'events'   => array_map( array( Event::class, 'from_array' ), (array) ( $cached['events'] ?? array() ) ),
                        );
                }
                $read = $this->read( self::url( 'parse', $language, array( 'page' => Wikitext::day_title( $day ) ) ) );
                if ( is_wp_error( $read ) ) {
                        return $read;
                }
                $data = json_decode( $read, true );
                $text = is_array( $data ) ? (string) ( $data['parse']['wikitext'] ?? '' ) : '';
                if ( '' === trim( $text ) ) {
                        return new \WP_Error( 'anh_otd_answer', __( 'Wikipedia did not answer with the day article.', 'autonewshost' ) );
                }
                $events = Wikitext::events( $text, $day, $language );
                if ( ! $events ) {
                        return new \WP_Error( 'anh_otd_events', __( 'The day article of Wikipedia lists no event that can be read.', 'autonewshost' ) );
                }
                set_transient(
                        $this->cache_key( 'day', $day, $language ),
                        array(
                                'wikitext' => $text,
                                'events'   => array_map( static fn( Event $event ): array => $event->to_array(), $events ),
                        ),
                        DAY_IN_SECONDS
                );
                return array(
                        'wikitext' => $text,
                        'events'   => $events,
                );
        }

        /**
         * The source of the article an event stands in.
         *
         * @param string $article  Title.
         * @param string $language Language.
         * @return string|\WP_Error
         */
        public function article( string $article, string $language = 'de' ) {
                $cached = $this->cached( 'article', $article, $language );
                if ( is_string( $cached ) ) {
                        return $cached;
                }
                $read = $this->read( self::url( 'parse', $language, array( 'page' => $article ) ) );
                if ( is_wp_error( $read ) ) {
                        return $read;
                }
                $data = json_decode( $read, true );
                $text = is_array( $data ) ? (string) ( $data['parse']['wikitext'] ?? '' ) : '';
                if ( '' === trim( $text ) ) {
                        return new \WP_Error( 'anh_otd_article', __( 'Wikipedia did not answer with the article of this event.', 'autonewshost' ) );
                }
                set_transient( $this->cache_key( 'article', $article, $language ), $text, DAY_IN_SECONDS );
                return $text;
        }

        /**
         * Address of one call of the interface.
         *
         * @param string              $action   "parse".
         * @param string              $language Language.
         * @param array<string,mixed> $args     Further fields.
         */
        public static function url( string $action, string $language, array $args ): string {
                $query = array_merge(
                        array(
                                'action'        => $action,
                                'prop'          => 'wikitext',
                                'format'        => 'json',
                                'formatversion' => '2',
                                'redirects'     => '1',
                        ),
                        $args
                );
                return 'https://' . $language . '.wikipedia.org/w/api.php?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
        }

        /**
         * One request with a short time to answer and a note on the plugin.
         *
         * @param string $url Address.
         * @return string|\WP_Error
         */
        private function read( string $url ) {
                if ( ! Url::allowed( $url, true ) ) {
                        return new \WP_Error( 'anh_otd_address', __( 'The address of Wikipedia is not allowed.', 'autonewshost' ) );
                }
                if ( ! $this->may_ask() ) {
                        return new \WP_Error( 'anh_otd_limit', __( 'Wikipedia was asked too often. The next episode asks again.', 'autonewshost' ) );
                }
                $answer = ( $this->http )( $url );
                if ( is_wp_error( $answer ) ) {
                        return $answer;
                }
                $code = (int) ( $answer['code'] ?? 0 );
                $body = (string) ( $answer['body'] ?? '' );
                if ( $code < 200 || $code > 299 || '' === trim( $body ) ) {
                        return new \WP_Error( 'anh_otd_answer', __( 'Wikipedia did not answer.', 'autonewshost' ) );
                }
                return $body;
        }

        /**
         * One request, without cookies.
         *
         * @param string $url Address.
         * @return array{code:int,body:string}|\WP_Error
         */
        public static function get( string $url ) {
                $answer = wp_remote_get(
                        $url,
                        array(
                                'timeout'     => 15,
                                'redirection' => 2,
                                'headers'     => array( 'Accept' => 'application/json' ),
                                'user-agent'  => 'autonewshost/' . ( defined( 'ANH_VERSION' ) ? ANH_VERSION : '1' ) . ' (https://github.com/ploeffler/autonewshost)',
                        )
                );
                if ( is_wp_error( $answer ) ) {
                        return new \WP_Error( 'anh_otd_unreachable', __( 'Wikipedia cannot be reached now.', 'autonewshost' ) );
                }
                return array(
                        'code' => (int) wp_remote_retrieve_response_code( $answer ),
                        'body' => (string) wp_remote_retrieve_body( $answer ),
                );
        }

        /**
         * Whether another question is allowed within this minute.
         */
        private function may_ask(): bool {
                $calls = (int) get_transient( 'anh_otd_calls' );
                if ( $calls >= self::PER_MINUTE ) {
                        return false;
                }
                set_transient( 'anh_otd_calls', $calls + 1, MINUTE_IN_SECONDS );
                return true;
        }

        /**
         * What was read today, empty if nothing was.
         *
         * @param string $kind     "day" or "article".
         * @param string $name     Day or title.
         * @param string $language Language.
         * @return array<string,mixed>|string|null
         */
        private function cached( string $kind, string $name, string $language ) {
                $value = get_transient( $this->cache_key( $kind, $name, $language ) );
                return is_array( $value ) || is_string( $value ) ? $value : null;
        }

        /**
         * Key of the answer of one day: a day article is read once a day, whatever runs how often.
         *
         * @param string $kind     "day" or "article".
         * @param string $name     Day or title.
         * @param string $language Language.
         */
        private function cache_key( string $kind, string $name, string $language ): string {
                return 'anh_otd_' . $kind . '_' . $language . '_' . md5( $name ) . '_' . gmdate( 'Ymd' );
        }
}
