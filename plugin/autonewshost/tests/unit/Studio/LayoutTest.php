<?php
/**
 * The measurement table of the studio picture, as the preview uses it.
 *
 * @package Autonewshost
 */

use Autonewshost\Studio\Layout;
use Autonewshost\Studio\Repository;
use Brain\Monkey;
use PHPUnit\Framework\TestCase;

final class LayoutTest extends TestCase {

        protected function setUp(): void {
                parent::setUp();
                Monkey\setUp();
        }

        protected function tearDown(): void {
                Monkey\tearDown();
                parent::tearDown();
        }

        public function test_the_table_holds_both_formats(): void {
                $table = Layout::table();
                $this->assertSame( array( 1280, 720 ), $table['frames']['landscape'] );
                $this->assertSame( array( 720, 1280 ), $table['frames']['portrait'] );
        }

        public function test_every_area_says_which_setting_moves_it(): void {
                $areas = Layout::areas( 'landscape', 'KI-erzeugt' );
                $this->assertSame( array_keys( Layout::SETTINGS ), array_keys( $areas ) );
                $this->assertSame( 'presenter_position', $areas['presenter']['setting'] );
                $this->assertSame( 'source_position', $areas['sources']['setting'] );
                $this->assertSame( 'subtitle_position', $areas['subtitles']['setting'] );
                $this->assertNull( $areas['disclosure']['setting'] );
        }

        public function test_the_figure_stands_at_the_edge_it_was_chosen(): void {
                $areas = Layout::areas( 'landscape', 'KI-erzeugt' );
                $left  = $areas['presenter']['places']['left'];
                $right = $areas['presenter']['places']['right'];
                $this->assertSame( 24, $left['x'] );
                $this->assertSame( 1280 - 24 - $right['w'], $right['x'] );
                $this->assertSame( 720, $left['y'] + $left['h'] );
                $this->assertSame( 720, $right['y'] + $right['h'] );
                $this->assertSame( $left['w'], $right['w'] );
        }

        public function test_the_figure_in_the_middle_is_lower(): void {
                $areas  = Layout::areas( 'landscape', 'KI-erzeugt' );
                $left   = $areas['presenter']['places']['left'];
                $middle = $areas['presenter']['places']['center'];
                $this->assertLessThan( $left['h'], $middle['h'] );
                $this->assertSame( intdiv( 1280 - $middle['w'], 2 ), $middle['x'] );
        }

        public function test_in_nine_by_sixteen_the_figure_stands_in_the_middle(): void {
                $areas = Layout::areas( 'portrait', 'KI-erzeugt' );
                $first = $areas['presenter']['places']['left'];
                foreach ( $areas['presenter']['places'] as $place ) {
                        $this->assertSame( $first, $place );
                }
                $this->assertSame( 1280, $first['y'] + $first['h'] );
                $this->assertSame( intdiv( 720 - $first['w'], 2 ), $first['x'] );
        }

        public function test_the_disclosure_sits_bottom_right(): void {
                $areas = Layout::areas( 'landscape', 'KI-erzeugt' );
                $badge = $areas['disclosure']['places']['bottom_right'];
                $this->assertSame( 1280 - 24, $badge['x'] + $badge['w'] );
                $this->assertSame( 720 - 24, $badge['y'] + $badge['h'] );
                $this->assertSame( 44, $badge['h'] );

                $long = Layout::disclosure( 1280, 720, 'KI-erzeugt: automatisch erstellt und freigegeben' );
                $this->assertGreaterThan( $badge['w'], $long['w'] );
                $this->assertSame( 1280 - 24, $long['x'] + $long['w'] );
        }

        public function test_the_sources_move_with_the_figure(): void {
                $areas = Layout::areas( 'landscape', 'KI-erzeugt' );
                foreach ( Repository::PRESENTER_POSITIONS as $place ) {
                        $band = $areas['headline']['places'][ $place ];
                        foreach ( Repository::SOURCE_POSITIONS as $where ) {
                                $box = $areas['sources']['places'][ $place ][ $where ];
                                $this->assertSame( $band['x'], $box['x'] );
                                $this->assertLessThanOrEqual( $band['x'] + $band['w'], $box['x'] + $box['w'] );
                        }
                }

                $bottom = $areas['sources']['places']['left']['bottom_left'];
                $badge  = $areas['disclosure']['places']['bottom_right'];
                $this->assertSame( $badge['y'] - 16, $bottom['y'] + $bottom['h'] );
                $this->assertSame( 104, $areas['sources']['places']['left']['top_left']['y'] );
        }

        public function test_the_subtitles_keep_their_heights(): void {
                $landscape = Layout::areas( 'landscape', 'KI-erzeugt' );
                $this->assertSame( 652, $landscape['subtitles']['places']['bottom']['y'] );
                $this->assertSame( 130, $landscape['subtitles']['places']['top']['y'] );
                $this->assertSame( 60, $landscape['subtitles']['places']['bottom']['h'] );
                $this->assertSame( 48, $landscape['subtitles']['places']['bottom']['x'] );

                $portrait = Layout::areas( 'portrait', 'KI-erzeugt' );
                $this->assertSame( 48, $portrait['subtitles']['places']['bottom']['x'] );
                $this->assertSame( 720 - 96, $portrait['subtitles']['places']['bottom']['w'] );
        }

        public function test_the_logo_and_the_station_name_stand_at_the_top(): void {
                $areas = Layout::areas( 'landscape', 'KI-erzeugt' );
                $logo  = $areas['logo']['places']['top_right'];
                $this->assertSame( 1280 - 30, $logo['x'] + $logo['w'] );
                $this->assertSame( 30, $logo['y'] );

                $station = $areas['station']['places']['top_left'];
                $this->assertSame( 0, $station['x'] );
                $this->assertLessThanOrEqual( $logo['x'], $station['x'] + $station['w'] );
        }

        public function test_an_unknown_format_gives_nothing(): void {
                $this->assertSame( array(), Layout::areas( 'square', 'KI-erzeugt' ) );
        }
}
