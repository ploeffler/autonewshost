<?php
/**
 * The show type "on this day".
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

use Autonewshost\Approval\Episode;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks the show type: its collection, its source, its rules and its part of the workspace. Nothing
 * here changes what the other show types say or check.
 */
final class Module {

        /**
         * Key of the area of this show type in the workspace.
         */
        public const AREA = 'heute-vor';

        /**
         * Hooks everything.
         */
        public static function register(): void {
                PostType::register();
                add_filter( 'anh_show_sources', array( self::class, 'sources' ) );
                add_filter( 'anh_approval_checks', array( self::class, 'checks' ), 10, 3 );
                add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
                add_action( 'rest_api_init', array( Api::class, 'register_routes' ) );
        }

        /**
         * Adds the source of this show type to the sources of the show formats.
         *
         * @param array<string,mixed> $sources Sources by id.
         * @return array<string,mixed>
         */
        public static function sources( array $sources ): array {
                $sources['on_this_day'] = array(
                        'section'  => 'on_this_day',
                        'label'    => __( 'On this day', 'autonewshost' ),
                        'material' => new Material(),
                );
                return $sources;
        }

        /**
         * Adds the rules of this show type.
         *
         * @param array<int,mixed>    $checks  Rules.
         * @param Episode             $episode Episode.
         * @param array<string,mixed> $show    Show.
         * @param string              $source  Id of the source of the material.
         * @return array<int,mixed>
         */
        public static function checks( array $checks, Episode $episode, array $show, string $source = '' ): array {
                foreach ( Checks::of( $episode, $show, $source ) as $check ) {
                        $checks[] = $check;
                }
                return $checks;
        }

        /**
         * Adds the area of this show type: its settings, the events of the day and their release.
         *
         * @param mixed $areas Areas by key.
         * @return array<string,array{title:string,capability:string,nav:bool}>
         */
        public static function add_area( $areas ): array {
                $areas = (array) $areas;

                $areas[ self::AREA ] = array(
                        'title'      => __( 'On this day', 'autonewshost' ),
                        'capability' => Capabilities::VIEW,
                        'nav'        => true,
                );

                return $areas;
        }
}
