<?php
/**
 * Routes of the events of the day.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Rest\Controller;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * The settings of a show of this type, the events of its day, the fetch and the release of an event.
 * The settings belong to a show and ask for `anh_manage_shows` in its newsroom. The collection belongs
 * to all newsrooms together, as the studios do; only a person releases an event, never a virtual
 * account.
 */
final class Api extends Controller {

        /**
         * How many events of a day are checked against their article when the day is read.
         */
        public const CHECKED = 5;

        /**
         * Routes: method, path, capability, method of this class.
         *
         * @return array<int,array{0:string,1:string,2:string,3:string}>
         */
        public static function routes(): array {
                return array(
                        array( 'GET', '/heute-vor/(?P<id>\d+)', Capabilities::VIEW, 'settings' ),
                        array( 'POST', '/heute-vor/(?P<id>\d+)', Capabilities::MANAGE_SHOWS, 'save' ),
                        array( 'GET', '/heute-vor/(?P<id>\d+)/vorrat', Capabilities::VIEW, 'stock' ),
                        array( 'POST', '/heute-vor/(?P<id>\d+)/tag', Capabilities::MANAGE_SHOWS, 'fetch' ),
                        array( 'POST', '/heute-vor/ereignis/(?P<id>\d+)', Capabilities::MANAGE_SHOWS, 'release' ),
                );
        }

        /**
         * Settings, the offer and what the collection holds for the day of the show.
         *
         * @param Actor            $actor   Who asks.
         * @param \WP_REST_Request $request Request.
         * @return array<string,mixed>|\WP_Error
         */
        public static function settings( Actor $actor, \WP_REST_Request $request ) {
                $show = self::show_for( $actor, self::id( $request ) );
                if ( is_wp_error( $show ) ) {
                        return $show;
                }
                $now = new \DateTimeImmutable( 'now', wp_timezone() );
                return array(
                        'show'     => array(
                                'id'    => (int) $show['id'],
                                'title' => (string) $show['title'],
                        ),
                        'settings' => Settings::get( (int) $show['id'] ),
                        'can'      => array( 'edit' => self::may_edit( $actor, $show ) ),
                        'offer'    => array(
                                'tones'  => self::tones(),
                                'source' => array(
                                        'label'  => __( 'Day articles of Wikipedia', 'autonewshost' ),
                                        'url'    => Wikitext::day_url( $now->format( 'm-d' ) ),
                                        'rights' => Wikitext::RIGHTS,
                                ),
                        ),
                        'day'      => array(
                                'day'   => $now->format( 'm-d' ),
                                'title' => Wikitext::day_title( $now->format( 'm-d' ) ),
                                'url'   => Wikitext::day_url( $now->format( 'm-d' ) ),
                        ),
                        'stock'    => array(
                                'count'   => Store::count(),
                                'waiting' => Store::waiting(),
                                'used'    => Used::last( (int) $show['id'] ),
                        ),
                );
        }

        /**
         * Stores the settings of the show.
         *
         * @param Actor            $actor   Who asks.
         * @param \WP_REST_Request $request Request.
         * @return array<string,mixed>|\WP_Error
         */
        public static function save( Actor $actor, \WP_REST_Request $request ) {
                $show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
                if ( is_wp_error( $show ) ) {
                        return $show;
                }
                if ( $actor->is_virtual() ) {
                        return self::forbidden();
                }
                $saved = Settings::save( (int) $show['id'], self::switches( self::input( $request ), array( 'ai' ) ) );
                if ( is_wp_error( $saved ) ) {
                        return $saved;
                }
                return array( 'settings' => $saved );
        }

        /**
         * The events of the day in the collection.
         *
         * @param Actor            $actor   Who asks.
         * @param \WP_REST_Request $request Request.
         * @return array<string,mixed>|\WP_Error
         */
        public static function stock( Actor $actor, \WP_REST_Request $request ) {
                $show = self::show_for( $actor, self::id( $request ) );
                if ( is_wp_error( $show ) ) {
                        return $show;
                }
                return self::list_of( $actor, $show, new \DateTimeImmutable( 'now', wp_timezone() ) );
        }

        /**
         * Reads the day article now, keeps its events and checks the first of them against their
         * articles. A day that cannot be read answers with the reason, and the workspace shows it.
         *
         * @param Actor            $actor   Who asks.
         * @param \WP_REST_Request $request Request.
         * @return array<string,mixed>|\WP_Error
         */
        public static function fetch( Actor $actor, \WP_REST_Request $request ) {
                $show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
                if ( is_wp_error( $show ) ) {
                        return $show;
                }
                if ( $actor->is_virtual() ) {
                        return self::forbidden();
                }
                $now  = new \DateTimeImmutable( 'now', wp_timezone() );
                $day  = $now->format( 'm-d' );
                $read = ( new Wikipedia() )->day( $day, 'de' );
                if ( is_wp_error( $read ) ) {
                        return $read;
                }
                $added = 0;
                foreach ( $read['events'] as $event ) {
                        if ( Store::add( $event ) > 0 ) {
                                ++$added;
                        }
                }
                $checked = array();
                $checker = new Verify();
                foreach ( array_slice( Store::of_day( $day, 'de' ), 0, self::CHECKED ) as $event ) {
                        $result                = $checker->check( $event );
                        $checked[ $event->id ] = array(
                                'ok'     => (bool) $result['ok'],
                                'reason' => (string) $result['reason'],
                        );
                }
                return array_merge(
                        self::list_of( $actor, $show, $now ),
                        array(
                                'read'    => array(
                                        'events' => count( $read['events'] ),
                                        'added'  => $added,
                                ),
                                'checked' => $checked,
                        )
                );
        }

        /**
         * Releases an event, takes the release back, takes it out of use or writes its wording.
         *
         * @param Actor            $actor   Who asks.
         * @param \WP_REST_Request $request Request.
         * @return array<string,mixed>|\WP_Error
         */
        public static function release( Actor $actor, \WP_REST_Request $request ) {
                $id    = self::id( $request );
                $event = Store::find( $id );
                if ( ! $event ) {
                        return self::missing();
                }
                if ( $actor->is_virtual() ) {
                        return self::forbidden();
                }
                $input = self::switches( self::input( $request ), array( 'approved', 'blocked' ) );
                if ( array_key_exists( 'text', $input ) ) {
                        $text  = sanitize_textarea_field( (string) $input['text'] );
                        $wrong = '' === trim( $text ) ? '' : Model::fault( $text, $event );
                        if ( '' !== $wrong ) {
                                return new \WP_Error( 'anh_otd_text', $wrong );
                        }
                        Store::set_text( $id, $text );
                }
                if ( array_key_exists( 'approved', $input ) ) {
                        Store::approve( $id, (bool) $input['approved'] );
                }
                if ( array_key_exists( 'blocked', $input ) ) {
                        Store::block( $id, (bool) $input['blocked'] );
                }
                $again = Store::find( $id );
                return array(
                        'id'       => $id,
                        'approved' => (bool) ( $again?->approved ),
                        'blocked'  => (bool) ( $again?->blocked ),
                        'text'     => (string) ( $again?->text ),
                        'waiting'  => Store::waiting(),
                );
        }

        /**
         * The events of the day, with the number of years and the state of the collection.
         *
         * @param Actor              $actor Who asks.
         * @param array<string,mixed> $show  Show.
         * @param \DateTimeImmutable $now   Time.
         * @return array<string,mixed>
         */
        private static function list_of( Actor $actor, array $show, \DateTimeImmutable $now ): array {
                $day    = $now->format( 'm-d' );
                $events = Store::of_day( $day, 'de' );
                $tone   = (string) Settings::get( (int) $show['id'] )['tone'];
                return array(
                        'can'     => array( 'edit' => self::may_edit( $actor, $show ) ),
                        'day'     => array(
                                'day'   => $day,
                                'title' => Wikitext::day_title( $day ),
                                'url'   => Wikitext::day_url( $day ),
                        ),
                        'events'  => array_map(
                                static fn( Event $event ): array => self::row( $event, $now, $tone ),
                                array_slice( $events, 0, 300 )
                        ),
                        'total'   => count( $events ),
                        'waiting' => Store::waiting(),
                );
        }

        /**
         * One event for the list.
         *
         * @param Event              $event Event.
         * @param \DateTimeImmutable $now   Time.
         * @param string             $tone  Tone of the show.
         * @return array<string,mixed>
         */
        public static function row( Event $event, \DateTimeImmutable $now, string $tone ): array {
                return array(
                        'id'        => $event->id,
                        'year'      => $event->year,
                        'bc'        => $event->bc,
                        'years'     => Years::since( $event, $now ),
                        'headline'  => $event->headline,
                        'text'      => $event->text,
                        'article'   => $event->article,
                        'url'       => $event->url,
                        'section'   => $event->section,
                        'sensitive' => $event->sensitive,
                        'usable'    => $event->usable( 'de', $tone ),
                        'approved'  => $event->approved,
                        'blocked'   => $event->blocked,
                        'used_at'   => $event->used_at,
                        'rights'    => $event->rights,
                );
        }

        /**
         * The tones with their names.
         *
         * @return array<int,array{id:string,label:string,help:string}>
         */
        public static function tones(): array {
                return array(
                        array(
                                'id'    => Event::TONE_SOBER,
                                'label' => __( 'Sober, without jokes', 'autonewshost' ),
                                'help'  => __( 'War, attacks and disasters are told plainly, without music and without a joke.', 'autonewshost' ),
                        ),
                        array(
                                'id'    => Event::TONE_SKIP,
                                'label' => __( 'Leave them out', 'autonewshost' ),
                                'help'  => __( 'An event of war, an attack or a disaster is not told at all.', 'autonewshost' ),
                        ),
                );
        }

        /**
         * Whether the person may change these settings.
         *
         * @param Actor               $actor Who asks.
         * @param array<string,mixed> $show  Show.
         */
        private static function may_edit( Actor $actor, array $show ): bool {
                return ! $actor->is_virtual()
                && ! is_wp_error( NewsroomGuard::deny( $actor, Capabilities::MANAGE_SHOWS, (int) ( $show['newsroom_id'] ?? 0 ) ) );
        }
}
