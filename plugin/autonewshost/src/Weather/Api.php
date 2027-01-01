<?php
/**
 * Routes of the weather report.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Rest\Controller;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * The settings of a show of this type and a look at what the service says now. The settings belong
 * to a show and ask for `anh_manage_shows` in its newsroom; the look asks for nothing more than
 * reading, because it costs a request and no money.
 */
final class Api extends Controller {

        /**
         * Routes: method, path, capability, method of this class.
         *
         * @return array<int,array{0:string,1:string,2:string,3:string}>
         */
        public static function routes(): array {
                return array(
                        array( 'GET', '/wetter/(?P<id>\d+)', Capabilities::VIEW, 'settings' ),
                        array( 'POST', '/wetter/(?P<id>\d+)', Capabilities::MANAGE_SHOWS, 'save' ),
                        array( 'GET', '/wetter/(?P<id>\d+)/vorschau', Capabilities::VIEW, 'preview' ),
                );
        }

        /**
         * The settings of this show, the places to choose from and what the last report said.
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
                $used = Used::last( (int) $show['id'] );
                return array(
                        'show'     => array(
                                'id'    => (int) $show['id'],
                                'title' => (string) $show['title'],
                        ),
                        'settings' => Settings::get( (int) $show['id'] ),
                        'can'      => array( 'edit' => self::may_edit( $actor, $show ) ),
                        'offer'    => array(
                                'places' => Places::offer(),
                                'days'   => Settings::DAYS,
                                'max'    => Settings::MAX_PLACES,
                        ),
                        'last'     => array(
                                'time'    => $used['time'],
                                'service' => $used['service'],
                                'blocks'  => count( $used['blocks'] ),
                        ),
                );
        }

        /**
         * Stores the places and the days of this show.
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
                $saved = Settings::save( (int) $show['id'], self::input( $request ) );
                if ( is_wp_error( $saved ) ) {
                        return $saved;
                }
                return array( 'settings' => $saved );
        }

        /**
         * What the service says now for the places of this show, for a look before the episode.
         *
         * @param Actor            $actor   Who asks.
         * @param \WP_REST_Request $request Request.
         * @return array<string,mixed>|\WP_Error
         */
        public static function preview( Actor $actor, \WP_REST_Request $request ) {
                $show = self::show_for( $actor, self::id( $request ) );
                if ( is_wp_error( $show ) ) {
                        return $show;
                }
                $settings = Settings::get( (int) $show['id'] );
                $language = (string) ( $show['language'] ?? '' ) ?: 'de';
                $now      = new \DateTimeImmutable( 'now', wp_timezone() );
                $found    = ( new Fetcher() )->many( Places::many( $settings['places'] ), $now );
                $rows     = array();
                $days     = array();
                foreach ( $found['forecasts'] as $forecast ) {
                        $today  = $forecast->today( $now );
                        $rows[] = array(
                                'name'   => (string) $forecast->place['name'],
                                'temp'   => $forecast->temp( $now ),
                                'tmin'   => null === $today ? null : $today['tmin'],
                                'tmax'   => null === $today ? null : $today['tmax'],
                                'rain'   => null === $today ? null : $today['rain'],
                                'wind'   => null === $today ? null : $today['wind'],
                                'symbol' => null === $today ? '' : $today['symbol'],
                                'stamp'  => Speech::stamp( $forecast->updated, $language ),
                        );
                        if ( ! $days ) {
                                $days = $forecast->days( $now, (int) $settings['days'] );
                        }
                }
                return array(
                        'can'     => array( 'edit' => self::may_edit( $actor, $show ) ),
                        'places'  => $rows,
                        'days'    => $days,
                        'errors'  => $found['errors'],
                        'service' => $found['forecasts'] ? $found['forecasts'][0]->service : '',
                        'license' => $found['forecasts'] ? $found['forecasts'][0]->attribution : '',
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
