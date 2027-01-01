<?php
/**
 * The show type "weather report".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather;

use Autonewshost\Approval\Episode;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks the show type: its source, its rules and its part of the workspace. Nothing here changes
 * what the other show types say or check.
 */
final class Module {

        /**
         * Key of the area of this show type in the workspace.
         */
        public const AREA = 'wetter';

        /**
         * Hooks everything.
         */
        public static function register(): void {
                add_filter( 'anh_show_sources', array( self::class, 'sources' ) );
                add_filter( 'anh_approval_checks', array( self::class, 'checks' ), 10, 3 );
                add_filter( 'anh_redaktion_parts', array( self::class, 'parts' ) );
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
                $sources['weather'] = array(
                        'section'  => 'weather',
                        'label'    => __( 'Weather report', 'autonewshost' ),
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
         * Adds the settings of this show type to the workspace, as a part of its own.
         *
         * @param array<int,string> $parts Names of the parts.
         * @return array<int,string>
         */
        public static function parts( array $parts ): array {
                $parts[] = self::AREA;
                return $parts;
        }

        /**
         * Adds the area of this show type: its settings and the look at the data.
         *
         * @param mixed $areas Areas by key.
         * @return array<string,array{title:string,capability:string,nav:bool}>
         */
        public static function add_area( $areas ): array {
                $areas = (array) $areas;

                $areas[ self::AREA ] = array(
                        'title'      => __( 'Weather reports', 'autonewshost' ),
                        'capability' => Capabilities::VIEW,
                        'nav'        => true,
                );

                return $areas;
        }
}
