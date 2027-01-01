<?php
/**
 * Where the parts of a studio picture stand.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

defined( 'ABSPATH' ) || exit;

/**
 * The measurement table of the video, read from `assets/studio-layout.json`. The preview of the
 * workspace and the render scripts draw with the same numbers, so that the preview shows the
 * place that the video really uses. `worker/tests/test_layout.py` compares both.
 */
final class Layout {

        /**
         * The table, relative to the plugin directory.
         */
        public const FILE = 'assets/studio-layout.json';

        /**
         * The two formats the render scripts know.
         */
        public const FORMATS = array( 'landscape', 'portrait' );

        /**
         * The setting each area belongs to. Null: nobody can move it.
         */
        public const SETTINGS = array(
                'presenter'  => 'presenter_position',
                'sources'    => 'source_position',
                'subtitles'  => 'subtitle_position',
                'headline'   => null,
                'logo'       => null,
                'station'    => null,
                'disclosure' => null,
        );

        /**
         * The table, read once per request.
         *
         * @return array<string,mixed>
         */
        public static function table(): array {
                static $table = null;
                if ( null === $table ) {
                        // Local file of this plugin, no remote request.
                        $raw   = (string) file_get_contents( ANH_DIR . self::FILE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
                        $found = json_decode( $raw, true );
                        $table = is_array( $found ) ? $found : array();
                }
                return $table;
        }

        /**
         * The areas of one format in pixels, for every place that can be chosen.
         *
         * The sources stand in the band of the headline, which moves with the presenter; their
         * places are therefore listed per place of the presenter.
         *
         * @param string $format     Key of FORMATS.
         * @param string $disclosure Text of the disclosure label, which sets the width of its box.
         * @return array<string,array{setting:string|null,places:array<string,mixed>}>
         */
        public static function areas( string $format, string $disclosure ): array {
                $table = self::table();
                if ( ! isset( $table['frames'][ $format ][0], $table['frames'][ $format ][1] ) ) {
                        return array();
                }
                list( $width, $height ) = array_map( 'intval', $table['frames'][ $format ] );
                $portrait = $height > $width;
                $edge     = (int) $table['edge'];
                $margin   = (int) $table['margin'];
                $areas    = array();

                foreach ( self::SETTINGS as $area => $setting ) {
                        $areas[ $area ] = array(
                                'setting' => $setting,
                                'places'  => array(),
                        );
                }

                foreach ( Repository::PRESENTER_POSITIONS as $place ) {
                        $ratios = (array) $table['presenter'][ $portrait ? 'portrait' : 'landscape' ];
                        $ratio  = ! $portrait && 'center' === $place ? (float) $ratios['height_center'] : (float) $ratios['height'];
                        $size   = self::size( $width, $height, (float) $ratios['width'], $ratio );
                        if ( $portrait || 'center' === $place ) {
                                $left = intdiv( $width - $size[0], 2 );
                        } else {
                                $left = 'left' === $place ? $edge : $width - $size[0] - $edge;
                        }
                        $areas['presenter']['places'][ $place ] = self::box( $left, $height - $size[1], $size[0], $size[1] );
                }

                $head    = (array) $table['headline'][ $format ];
                $sources = (array) $table['sources'];
                $badge   = self::disclosure( $width, $height, $disclosure );
                $band    = (int) $sources['lines'] * (int) $sources['line_height'];

                foreach ( Repository::PRESENTER_POSITIONS as $place ) {
                        $left   = (int) $head['left'];
                        $right  = (int) $head['right'];
                        $top    = (int) $head['top'];
                        $bottom = (int) $head['bottom'];
                        if ( ! $portrait && 'right' === $place ) {
                                $right = (int) round( $width * (float) $table['headline']['beside_right'] );
                        } elseif ( ! $portrait && 'left' === $place ) {
                                $left = (int) round( $width * (float) $table['headline']['beside_left'] );
                        } elseif ( ! $portrait && 'center' === $place ) {
                                $top    = (int) $table['headline']['center']['top'];
                                $bottom = (int) $table['headline']['center']['bottom'];
                        }
                        $areas['headline']['places'][ $place ] = self::box( $left, $top, $right - $left, $bottom - $top );

                        // The sources stand over the left edge of that band: at the bottom above the
                        // disclosure label, or at the top next to the logo.
                        foreach ( Repository::SOURCE_POSITIONS as $where ) {
                                $areas['sources']['places'][ $place ][ $where ] = 'top_left' === $where
                                        ? self::box( $left, (int) $sources['top'], $right - $left - (int) $sources['logo_reserve'], $band )
                                        : self::box( $left, $badge['y'] - (int) $sources['gap'] - $band, $right - $left, $band );
                        }
                }

                $subtitles = (array) $table['subtitles'][ $format ];
                foreach ( Repository::SUBTITLE_POSITIONS as $where ) {
                        $top = 'top' === $where ? (int) $subtitles['top'] : (int) $subtitles['bottom'];
                        $areas['subtitles']['places'][ $where ] = self::box( $margin, $top, $width - 2 * $margin, (int) $table['subtitles']['height'] );
                }

                $logo = (array) $table['logo'];
                $areas['logo']['places']['top_right'] = self::box(
                        $width - (int) $logo['width'] - (int) $logo['right'],
                        (int) $logo['top'],
                        (int) $logo['width'],
                        (int) $logo['height']
                );

                $station = (array) $table['station'];
                $areas['station']['places']['top_left'] = self::box(
                        (int) $station['left'],
                        (int) $station['top'] - 6,
                        (int) round( $width * 0.4 ),
                        (int) $station['height']
                );

                $areas['disclosure']['places']['bottom_right'] = $badge;

                return $areas;
        }

        /**
         * The box of the disclosure label: bottom right, inside the picture, as in the video.
         *
         * @param int    $width  Width of the picture.
         * @param int    $height Height of the picture.
         * @param string $text   Text of the label.
         * @return array{x:int,y:int,w:int,h:int}
         */
        public static function disclosure( int $width, int $height, string $text ): array {
                $table = (array) self::table()['disclosure'];
                $size  = (int) $table['padding'] * 2 + (int) round( (int) preg_match_all( '/./u', $text ) * (float) $table['per_char'] );
                $size  = min( $size, $width - 2 * (int) ( self::table()['margin'] ?? 48 ) - 32 );
                return self::box(
                        $width - (int) $table['right'] - $size,
                        $height - (int) $table['bottom'] - (int) $table['height'],
                        $size,
                        (int) $table['height']
                );
        }

        /**
         * A box.
         *
         * @param int $x Left.
         * @param int $y Top.
         * @param int $w Width.
         * @param int $h Height.
         * @return array{x:int,y:int,w:int,h:int}
         */
        private static function box( int $x, int $y, int $w, int $h ): array {
                return array(
                        'x' => $x,
                        'y' => $y,
                        'w' => $w,
                        'h' => $h,
                );
        }

        /**
         * Size in pixels from two parts of the frame.
         *
         * @param int   $width  Width of the frame.
         * @param int   $height Height of the frame.
         * @param float $w      Part of the width.
         * @param float $h      Part of the height.
         * @return array{0:int,1:int}
         */
        private static function size( int $width, int $height, float $w, float $h ): array {
                return array( (int) round( $width * $w ), (int) round( $height * $h ) );
        }
}
