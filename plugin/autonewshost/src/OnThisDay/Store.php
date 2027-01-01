<?php
/**
 * The collection of events of the day.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes events in `anh_on_this_day`. The same entry of a day stays one entry, the hash of
 * day, year and headline is its key. A fetched event waits for a person; only a person releases it.
 */
final class Store {

        public const META = '_anh_on_this_day';

        /**
         * The hash in a meta key of its own, so that a fetch can tell a known event.
         */
        public const HASH = '_anh_on_this_day_hash';

        /**
         * All fields of the meta of one event.
         */
        private const FIELDS = array( 'day', 'year', 'bc', 'headline', 'text', 'article', 'url', 'section', 'sensitive', 'approved', 'blocked', 'used_at', 'language', 'origin', 'rights', 'hash' );

        /**
         * Adds an event, or hands back the one that already carries the same entry.
         *
         * @param Event $event Event.
         * @return int Post id, 0 on failure.
         */
        public static function add( Event $event ): int {
                if ( '' === trim( $event->headline ) ) {
                        return 0;
                }
                $known = self::by_hash( $event->hash() );
                if ( $known ) {
                        return $known->id;
                }
                $id = wp_insert_post(
                        array(
                                'post_type'    => PostType::NAME,
                                'post_status'  => 'publish',
                                'post_title'   => mb_substr( $event->headline, 0, 200 ),
                                'post_content' => $event->text,
                                'meta_input'   => array(
                                        self::HASH => $event->hash(),
                                        self::META => array(
                                                'day'       => $event->day,
                                                'year'      => $event->year,
                                                'bc'        => $event->bc,
                                                'headline'  => $event->headline,
                                                'text'      => $event->text,
                                                'article'   => $event->article,
                                                'url'       => $event->url,
                                                'section'   => $event->section,
                                                'sensitive' => $event->sensitive,
                                                'approved'  => false,
                                                'blocked'   => false,
                                                'used_at'   => 0,
                                                'language'  => $event->language,
                                                'origin'    => $event->origin,
                                                'rights'    => $event->rights,
                                                'hash'      => $event->hash(),
                                        ),
                                ),
                        ),
                        true
                );
                return is_wp_error( $id ) ? 0 : (int) $id;
        }

        /**
         * One event.
         *
         * @param int $id Post id.
         */
        public static function find( int $id ): ?Event {
                $post = $id > 0 ? get_post( $id ) : null;
                return $post && PostType::NAME === $post->post_type ? self::of( $post ) : null;
        }

        /**
         * Events of the collection.
         *
         * @param array<string,mixed> $args Optional "day", "language", "approved", "limit".
         * @return Event[]
         */
        public static function events( array $args = array() ): array {
                $posts  = get_posts(
                        array(
                                'post_type'        => PostType::NAME,
                                'post_status'      => 'publish',
                                'numberposts'      => (int) ( $args['limit'] ?? -1 ),
                                'orderby'          => 'ID',
                                'order'            => 'ASC',
                                'suppress_filters' => false,
                        )
                );
                $events = array();
                foreach ( $posts ? $posts : array() as $post ) {
                        $event = self::of( $post );
                        if ( ! $event ) {
                                continue;
                        }
                        if ( isset( $args['day'] ) && $event->day !== $args['day'] ) {
                                continue;
                        }
                        if ( isset( $args['language'] ) && $event->language !== $args['language'] ) {
                                continue;
                        }
                        if ( isset( $args['approved'] ) && $event->approved !== (bool) $args['approved'] ) {
                                continue;
                        }
                        $events[] = $event;
                }
                return $events;
        }

        /**
         * The events of one day.
         *
         * @param string $day      Day as MM-DD.
         * @param string $language Language.
         * @return Event[]
         */
        public static function of_day( string $day, string $language = 'de' ): array {
                return self::events(
                        array(
                                'day'      => $day,
                                'language' => $language,
                        )
                );
        }

        /**
         * How many events the collection holds.
         */
        public static function count(): int {
                return count( self::events() );
        }

        /**
         * How many events wait for a person.
         */
        public static function waiting(): int {
                return count( self::events( array( 'approved' => false ) ) );
        }

        /**
         * Notes when an event went on air.
         *
         * @param int $id   Post id.
         * @param int $when Timestamp.
         */
        public static function mark_used( int $id, int $when ): void {
                self::put( $id, array( 'used_at' => $when ) );
        }

        /**
         * Releases an event, or takes the release back. Only a person does this.
         *
         * @param int  $id       Post id.
         * @param bool $approved Whether it may go on air.
         */
        public static function approve( int $id, bool $approved = true ): void {
                self::put( $id, array( 'approved' => $approved ) );
        }

        /**
         * Takes an event out of use, or back into use.
         *
         * @param int  $id      Post id.
         * @param bool $blocked Whether it stays out.
         */
        public static function block( int $id, bool $blocked = true ): void {
                self::put( $id, array( 'blocked' => $blocked ) );
        }

        /**
         * Writes the wording of an event.
         *
         * @param int    $id   Post id.
         * @param string $text Wording.
         */
        public static function set_text( int $id, string $text ): void {
                $text = trim( wp_strip_all_tags( $text ) );
                self::put( $id, array( 'text' => $text ) );
                wp_update_post(
                        array(
                                'ID'           => $id,
                                'post_content' => $text,
                        )
                );
        }

        /**
         * Writes fields of one event.
         *
         * @param int                 $id     Post id.
         * @param array<string,mixed> $fields Fields of FIELDS.
         */
        private static function put( int $id, array $fields ): void {
                $meta = get_post_meta( $id, self::META, true );
                $meta = is_array( $meta ) ? $meta : array();
                update_post_meta( $id, self::META, array_merge( $meta, array_intersect_key( $fields, array_flip( self::FIELDS ) ) ) );
        }

        /**
         * The event with this hash.
         *
         * @param string $hash Hash of the entry.
         */
        private static function by_hash( string $hash ): ?Event {
                $posts = get_posts(
                        array(
                                'post_type'   => PostType::NAME,
                                'post_status' => 'publish',
                                'numberposts' => 1,
                                'fields'      => 'ids',
                                'meta_key'    => self::HASH, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One key of the collection.
                                'meta_value'  => $hash, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One key of the collection.
                        )
                );
                $post  = $posts ? (int) $posts[0] : 0;
                return $post > 0 ? self::find( $post ) : null;
        }

        /**
         * One event from its post.
         *
         * @param \WP_Post $post Post.
         */
        private static function of( \WP_Post $post ): ?Event {
                $meta = get_post_meta( (int) $post->ID, self::META, true );
                if ( ! is_array( $meta ) ) {
                        return null;
                }
                return Event::from_array(
                        $meta + array(
                                'id'   => (int) $post->ID,
                                'text' => (string) $post->post_content,
                        )
                );
        }
}
