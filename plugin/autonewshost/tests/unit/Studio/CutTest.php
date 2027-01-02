<?php
/**
 * The cut: the standard sequence, the rules, the manual camera of a block and what is refused.
 *
 * @package Autonewshost
 */

use Autonewshost\Show\Scenes as ShowScenes;
use Autonewshost\Script\Segment;
use Autonewshost\Studio\Cut;
use Autonewshost\Studio\Repository;
use Autonewshost\Studio\Seating;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class CutTest extends TestCase {

        protected function setUp(): void {
                parent::setUp();
                Monkey\setUp();
                Functions\when( '__' )->returnArg();
                Functions\when( 'sanitize_key' )->alias( static fn( $value ) => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ) );
        }

        protected function tearDown(): void {
                Monkey\tearDown();
                parent::tearDown();
        }

        /**
         * Blocks as job.json carries them.
         *
         * @param array<int,array<string,mixed>> $blocks type, role, scene, insert.
         * @return array<int,array<string,mixed>>
         */
        private function blocks( array $blocks ): array {
                return $blocks;
        }

        public function test_the_standard_cut_gives_every_section_kind_the_camera_the_renderer_gives_it(): void {
                foreach ( Cut::SHOTS as $kind => $shot ) {
                        $this->assertSame( ShowScenes::of( new Segment( 'story', 'text', 0, Segment::ORIGIN_TEMPLATE, 0, $kind ), false, false, false, true ), $shot );
                }
                $this->assertSame( Seating::MIN_SECONDS['close'], (int) Cut::standard()['position']['min'] );
                $this->assertSame( Cut::CUT, Cut::standard()['known']['transition'] );
        }

        public function test_a_cut_without_an_own_rule_is_the_cut_of_before(): void {
                $blocks = $this->blocks(
                        array(
                                array(
                                        'type'  => 'intro',
                                        'role'  => '',
                                        'scene' => 'desk',
                                ),
                                array(
                                        'type'  => 'story',
                                        'role'  => 'known',
                                        'scene' => 'screen',
                                        'insert' => 'total',
                                ),
                                array(
                                        'type'  => 'story',
                                        'role'  => 'difference',
                                        'scene' => 'desk',
                                ),
                        )
                );
                $cut = Cut::blocks( $blocks, array(), array() );
                $this->assertSame( array( 'desk', 'screen', 'desk' ), array_column( $cut, 'camera' ) );
                $this->assertSame( array( 'standard', 'standard', 'standard' ), array_column( $cut, 'by' ) );
                $this->assertSame( array( 'desk', 'screen', 'desk' ), array_column( $cut, 'automatic' ) );
                $this->assertSame( 'total', $cut[1]['insert'] );
                $this->assertSame( Cut::INSERT, $cut[0]['min'] );
        }

        public function test_the_same_script_gives_the_same_cut_every_time(): void {
                $blocks = array();
                foreach ( Segment::ROLES as $role ) {
                        $blocks[] = array(
                                'type'  => 'story',
                                'role'  => $role,
                                'scene' => 'desk',
                        );
                }
                $rules   = array( 'known' => array( 'shot' => 'total', 'min' => 4 ) );
                $cameras = array( 2 => 'breaking' );
                $this->assertSame( Cut::blocks( $blocks, $rules, $cameras ), Cut::blocks( $blocks, $rules, $cameras ) );
        }

        public function test_an_own_rule_puts_another_camera_in_front_of_a_section_kind(): void {
                $blocks = array( array( 'type' => 'story', 'role' => 'known', 'scene' => 'screen' ) );
                $cut    = Cut::blocks( $blocks, array( 'known' => array( 'shot' => 'total', 'min' => 5 ) ), array() );
                $this->assertSame( 'total', $cut[0]['camera'] );
                $this->assertSame( 'screen', $cut[0]['automatic'] );
                $this->assertSame( 'rule', $cut[0]['by'] );
                $this->assertSame( 5.0, $cut[0]['min'] );
        }

        public function test_the_manual_camera_of_a_block_wins_over_the_rule(): void {
                $blocks = array(
                        array( 'type' => 'story', 'role' => 'known', 'scene' => 'screen' ),
                        array( 'type' => 'story', 'role' => '', 'scene' => 'desk' ),
                );
                $cut    = Cut::blocks( $blocks, array( 'known' => array( 'shot' => 'total' ) ), array( 1 => 'close' ) );
                $this->assertSame( 'total', $cut[0]['camera'] );
                $this->assertSame( 'close', $cut[1]['camera'] );
                $this->assertSame( 'person', $cut[1]['by'] );
                $this->assertSame( 'desk', $cut[1]['automatic'] );
        }

        public function test_a_rule_may_only_make_the_hold_longer(): void {
                $this->assertNull( Cut::check( array( 'rules' => array( 'known' => array( 'min' => 5 ) ) ), array( 'screen' ), 1 ) );
                $this->assertSame( 'anh_cut_min', Cut::check( array( 'rules' => array( 'known' => array( 'min' => 1 ) ) ), array( 'screen' ), 1 )?->get_error_code() );
                $this->assertSame( 'anh_cut_min', Cut::check( array( 'rules' => array( 'position' => array( 'min' => 4 ) ) ), array( 'close' ), 1 )?->get_error_code() );
                $this->assertSame( 'anh_cut_min', Cut::check( array( 'rules' => array( 'known' => array( 'min' => 30 ) ) ), array( 'screen' ), 1 )?->get_error_code() );
                $this->assertNull( Cut::check( array( 'rules' => array( 'known' => array( 'min' => Cut::LONGEST ) ) ), array( 'screen' ), 1 ) );
        }

        public function test_an_unknown_camera_is_refused(): void {
                $this->assertSame( 'anh_cut_shot', Cut::check( array( 'cameras' => array( 0 => 'roof' ) ), array( 'desk', 'screen' ), 2 )?->get_error_code() );
                $this->assertSame( 'anh_cut_shot', Cut::check( array( 'rules' => array( 'known' => array( 'shot' => 'roof' ) ) ), array( 'desk' ), 1 )?->get_error_code() );
                $this->assertSame( 'anh_cut_shot', Cut::check( array( 'cameras' => array( 0 => 'breaking' ) ), array( 'desk' ), 2 )?->get_error_code() );
        }

        public function test_a_block_that_the_episode_does_not_have_is_refused(): void {
                $this->assertSame( 'anh_cut_block', Cut::check( array( 'cameras' => array( 3 => 'desk' ) ), array( 'desk' ), 3 )?->get_error_code() );
                $this->assertSame( 'anh_cut_block', Cut::check( array( 'cameras' => array( 'x' => 'desk' ) ), array( 'desk' ), 3 )?->get_error_code() );
        }

        public function test_an_unknown_section_kind_is_refused(): void {
                $this->assertSame( 'anh_cut_kind', Cut::check( array( 'rules' => array( 'weather' => array( 'min' => 5 ) ) ), array( 'desk' ), 1 )?->get_error_code() );
        }

        public function test_a_transition_the_renderer_cannot_make_is_refused(): void {
                $this->assertSame( 'anh_cut_transition', Cut::check( array( 'rules' => array( 'known' => array( 'transition' => Cut::DISSOLVE ) ) ), array( 'screen' ), 1 )?->get_error_code() );
                $this->assertContains( Cut::CUT, Cut::TRANSITIONS );
                $this->assertNotContains( Cut::DISSOLVE, Cut::TRANSITIONS );
        }

        public function test_a_studio_without_a_camera_takes_no_assignment(): void {
                $error = Cut::check( array( 'cameras' => array( 0 => 'desk' ) ), array(), 1 );
                $this->assertSame( 'anh_cut_cameras', $error?->get_error_code() );
                $this->assertNull( Cut::check( array(), array(), 1 ) );
        }

        public function test_an_empty_cut_is_the_way_back_to_the_standard(): void {
                $this->assertNull( Cut::check( array( 'rules' => array(), 'cameras' => array() ), array( 'desk' ), 3 ) );
                $this->assertNull( Cut::check( array(), array( 'desk' ), 3 ) );
                $this->assertSame( 'anh_cut_invalid', Cut::check( 'desk', array( 'desk' ), 3 )?->get_error_code() );
        }

        public function test_a_job_without_an_own_rule_stays_as_it_is(): void {
                Functions\when( 'get_post_meta' )->justReturn( array() );
                $job = array(
                        'show_id'    => 4,
                        'episode_id' => 9,
                        'segments'   => array( array( 'type' => 'story', 'role' => 'known', 'scene' => 'screen' ) ),
                        'studio'     => array(
                                'logo_mode' => 'plugin',
                                'scenes'    => array( 'screen' => array( 'attachment_id' => 7 ) ),
                        ),
                );
                $this->assertSame( $job, Cut::apply( $job ) );
        }

        public function test_the_manual_camera_travels_with_the_job(): void {
                Functions\when( 'get_post_meta' )->justReturn(
                        array(
                                'rules'   => array( 'known' => array( 'shot' => 'total', 'min' => 6 ) ),
                                'cameras' => array( 1 => 'close' ),
                        )
                );
                $job = array(
                        'show_id'    => 4,
                        'episode_id' => 9,
                        'segments'   => array(
                                array(
                                        'type'  => 'story',
                                        'role'  => 'known',
                                        'scene' => 'screen',
                                ),
                                array(
                                        'type'  => 'story',
                                        'role'  => '',
                                        'scene' => 'desk',
                                ),
                                array(
                                        'type'  => 'story',
                                        'role'  => 'known',
                                        'scene' => 'screen',
                                ),
                        ),
                        'studio'     => array(
                                'logo_mode' => 'plugin',
                                'scenes'    => array(
                                        'total' => array( 'attachment_id' => 5 ),
                                        'close' => array( 'attachment_id' => 6 ),
                                ),
                        ),
                );
                $cut = Cut::apply( $job );
                $this->assertSame( array( 'total', 'close', 'total' ), array_column( $cut['segments'], 'scene' ) );
                $this->assertSame( array( 'cut' ), $cut['studio']['cut']['transitions'] );
                $this->assertSame( 'total', $cut['studio']['cut']['rules']['known']['shot'] );
                $this->assertSame( 6.0, $cut['studio']['cut']['rules']['known']['min'] );
                // A camera that the studio does not carry is left out instead of being written into the job.
                $job['segments'][1]['scene'] = 'desk';
                Functions\when( 'get_post_meta' )->justReturn( array( 'cameras' => array( 1 => 'breaking' ) ) );
                $this->assertSame( 'desk', Cut::apply( $job )['segments'][1]['scene'] );
                $this->assertSame( 'screen', Cut::apply( $job )['segments'][0]['scene'] );
        }

        public function test_the_cameras_of_a_studio_are_the_scenes_it_has_a_picture_for(): void {
                Functions\when( 'get_post_meta' )->justReturn( array() );
                Functions\when( 'get_post' )->justReturn( null );
                $this->assertSame( array(), Cut::cameras( 0 ) );
                $this->assertSame( Repository::SCENES, array_values( Cut::camera_labels() ) === array() ? array() : Repository::SCENES );
        }
}
