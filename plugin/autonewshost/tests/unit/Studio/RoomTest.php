<?php
/**
 * The room plan of a studio: places, cameras, the cones and what is refused.
 *
 * @package Autonewshost
 */

use Autonewshost\Startbild\Prompts;
use Autonewshost\Studio\Repository;
use Autonewshost\Studio\Room;
use Autonewshost\Style\Styles;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class RoomTest extends TestCase {

        protected function setUp(): void {
                parent::setUp();
                Monkey\setUp();
                Functions\when( '__' )->returnArg();
                Functions\when( 'wp_json_encode' )->alias( static fn( $value ) => json_encode( $value ) );
                Functions\when( 'sanitize_text_field' )->alias( static fn( $value ) => trim( (string) preg_replace( '/<[^>]*>/', '', (string) $value ) ) );
                Functions\when( 'sanitize_key' )->alias( static fn( $value ) => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ) );
        }

        protected function tearDown(): void {
                Monkey\tearDown();
                parent::tearDown();
        }

        /**
         * A studio with a plan.
         *
         * @param string       $template Key of Room::TEMPLATES.
         * @param array<mixed> $cameras  Cameras to store, empty for the ones of the scenes.
         * @return array<string,mixed>
         */
        private function studio( string $template = 'round_four', array $cameras = array() ): array {
                $studio           = Repository::defaults();
                $studio['room']   = array(
                        'template' => $template,
                        'places'   => Room::from_template( $template ),
                        'cameras'  => $cameras,
                );
                return $studio;
        }

        public function test_a_studio_without_a_plan_says_nothing_about_a_room(): void {
                $studio = Repository::defaults();
                $plan   = Room::plan( $studio );

                $this->assertFalse( $plan['planned'] );
                $this->assertSame( array(), $plan['places'] );
                $this->assertSame( '', Room::prompt_words( $studio, 'desk' ) );
                $this->assertSame( '', Room::mark( $studio, 'desk' ) );
                $this->assertTrue( Room::fits( $studio, 'desk' ) );
                foreach ( Repository::SCENES as $scene ) {
                        $this->assertTrue( $plan['cameras'][ $scene ]['fits'], $scene );
                        $this->assertTrue( $plan['cameras'][ $scene ]['available'], $scene );
                }
        }

        public function test_every_scene_is_a_camera_with_its_key_and_its_picture(): void {
                $plan = Room::plan( $this->studio() );

                $this->assertSame( Repository::SCENES, array_keys( $plan['cameras'] ) );
                foreach ( $plan['cameras'] as $scene => $camera ) {
                        $this->assertSame( $scene, $camera['id'] );
                        $this->assertNotSame( '', $camera['name'] );
                        $this->assertNotSame( '', $camera['shot_name'] );
                        $this->assertNotSame( '', $camera['aim_label'] );
                        $this->assertContains( $camera['shot'], Room::SHOTS );
                }
        }

        public function test_a_camera_shows_the_places_that_stand_in_its_cone(): void {
                $room    = Room::saved( $this->studio( 'round_four' ) );
                $total   = Room::camera( 'total', $room );
                $close   = Room::camera( 'close', $room );
                $places  = $room['places'];

                $this->assertSame( array( 'round_1', 'round_2', 'round_3' ), Room::seen( $total, $places ) );
                $this->assertSame( array(), Room::seen( $close, $places ) );
        }

        public function test_a_place_beside_the_cone_is_not_in_the_picture(): void {
                $room   = Room::saved( $this->studio( 'desk_two' ) );
                $camera = Room::camera( 'desk', $room );
                $left   = Room::PLACES['desk_left'];
                $right  = Room::PLACES['desk_right'];

                $this->assertTrue( Room::in_view( $camera, $left ) );
                $this->assertTrue( Room::in_view( $camera, $right ) );

                $camera['angle'] = 20;
                $this->assertFalse( Room::in_view( $camera, $left ) );
                $this->assertFalse( Room::in_view( $camera, $right ) );
        }

        public function test_a_place_on_the_left_stands_on_the_left_of_the_picture(): void {
                $room   = Room::saved( $this->studio( 'desk_two' ) );
                $camera = Room::camera( 'desk', $room );
                $left   = Room::across( $camera, Room::PLACES['desk_left'] );
                $right  = Room::across( $camera, Room::PLACES['desk_right'] );

                $this->assertNotNull( $left );
                $this->assertNotNull( $right );
                $this->assertLessThan( 0.5, $left );
                $this->assertGreaterThan( 0.5, $right );
                $this->assertNull( Room::across( $camera, array( 'x' => 0.99, 'y' => 0.95 ) ) );
        }

        public function test_a_template_brings_the_places_it_is_named_for(): void {
                $this->assertCount( 1, Room::from_template( 'desk_one' ) );
                $this->assertCount( 2, Room::from_template( 'talk_two' ) );
                $this->assertCount( 3, Room::from_template( 'round_three' ) );
                $this->assertSame( array( 'round_1', 'round_2', 'round_3', 'round_4' ), array_keys( Room::from_template( 'round_four' ) ) );
                $this->assertNotSame( '', Room::template_labels()['round_four'] );

                foreach ( Room::TEMPLATES as $template => $places ) {
                        foreach ( $places as $place ) {
                                $this->assertArrayHasKey( $place, Room::PLACES, $template );
                        }
                }
        }

        public function test_the_plan_puts_place_and_direction_into_the_prompt(): void {
                $studio = $this->studio( 'desk_two' );
                $words  = Room::prompt_words( $studio, 'desk' );

                $this->assertStringContainsString( 'Desk, centre', $words );
                $this->assertStringContainsString( 'seated', $words );
                $this->assertStringContainsString( 'into the camera', $words );

                $round = Room::prompt_words( $this->studio( 'round_four' ), 'total' );
                $this->assertStringContainsString( 'at the table', $round );
        }

        public function test_a_plan_without_a_place_near_a_camera_says_nothing(): void {
                $studio = $this->studio( 'couch' );
                $this->assertSame( '', Room::prompt_words( $studio, 'close' ) );
        }

        public function test_a_studio_without_a_plan_gets_the_same_prompt_as_before(): void {
                $before = Prompts::snapshot( array(), '', 'desk', 'landscape' )['text'];
                $after  = Prompts::snapshot( array(), '', 'desk', 'landscape', Styles::REAL, null, null, null, Repository::defaults() )['text'];

                $this->assertSame( $before, $after );
                $this->assertStringNotContainsString( 'room plan', $after );
        }

        public function test_a_plan_puts_the_place_and_the_direction_into_the_prompt(): void {
                $studio = $this->studio( 'desk_two' );
                $before = Prompts::snapshot( array(), '', 'desk', 'landscape' )['text'];
                $after  = Prompts::snapshot( array(), '', 'desk', 'landscape', Styles::REAL, null, null, null, $studio )['text'];

                $this->assertNotSame( $before, $after );
                $this->assertStringContainsString( 'Desk, centre', $after );
                $this->assertStringContainsString( 'looking into the camera', $after );
                $this->assertStringContainsString( 'seated', $after );
        }

        public function test_an_invalid_plan_is_refused(): void {
                $room                          = Room::sanitize( array( 'template' => 'desk_one', 'places' => Room::from_template( 'desk_one' ), 'cameras' => array( 'desk' => array( 'aim' => 'desk_centre' ) ) ) );
                $this->assertSame( array(), Room::errors( $room ) );

                $outside             = $room;
                $outside['places']['desk_centre']['x'] = 1.4;
                $this->assertNotSame( array(), Room::errors( $outside ) );

                $no_target           = $room;
                $no_target['cameras']['desk']['aim'] = '';
                $this->assertNotSame( array(), Room::errors( $no_target ) );

                $strange_target      = $room;
                $strange_target['cameras']['desk']['aim'] = 'somewhere';
                $this->assertNotSame( array(), Room::errors( $strange_target ) );

                $zoom                = $room;
                $zoom['cameras']['desk']['zoom'] = 9.0;
                $this->assertNotSame( array(), Room::errors( $zoom ) );

                $angle               = $room;
                $angle['cameras']['desk']['angle'] = 2.0;
                $this->assertNotSame( array(), Room::errors( $angle ) );

                $crop                = $room;
                $crop['cameras']['desk']['frame'] = array( 'x' => 0.2, 'y' => 0.2, 'w' => 0.0, 'h' => 0.5 );
                $this->assertNotSame( array(), Room::errors( $crop ) );

                $template            = $room;
                $template['template'] = 'nowhere';
                $this->assertNotSame( array(), Room::errors( $template ) );
        }

        public function test_an_empty_camera_list_is_refused_when_it_was_sent(): void {
                $studio            = $this->studio( 'desk_one' );
                $studio['room']['cameras_sent'] = true;
                $room              = Room::sanitize( $studio['room'] );
                $room['cameras_sent'] = true;

                $this->assertNotSame( array(), Room::errors( $room ) );

                $room['cameras_sent'] = false;
                $this->assertSame( array(), Room::errors( $room ) );
        }

        public function test_a_three_d_camera_is_named_as_not_available_and_refused(): void {
                $room              = Room::sanitize( array( 'template' => 'desk_one', 'places' => Room::from_template( 'desk_one' ), 'cameras' => array( 'desk' => array( 'shot' => '3d', 'aim' => 'desk_centre' ) ) ) );
                $errors            = Room::errors( $room );

                $this->assertNotSame( array(), $errors );
                $this->assertStringContainsString( '3D', implode( ' ', $errors ) );
                $this->assertStringContainsString( 'not available', Room::shot_labels()[ Room::THREE_D ] );
        }

        public function test_the_mark_of_a_scene_follows_the_plan(): void {
                $studio = $this->studio( 'desk_two' );
                $mark   = Room::mark( $studio, 'desk' );
                $this->assertNotSame( '', $mark );
                $this->assertFalse( Room::fits( $studio, 'desk' ) );

                $studio['scenes']['desk']['plan'] = $mark;
                $this->assertTrue( Room::fits( $studio, 'desk' ) );

                $studio['room']['places']['desk_left']['facing'] = Room::RIGHT;
                $this->assertFalse( Room::fits( $studio, 'desk' ) );
                $this->assertNotSame( $mark, Room::mark( $studio, 'desk' ) );
        }

        public function test_what_a_person_sends_is_cleaned_before_it_is_stored(): void {
                $room = Room::sanitize(
                        array(
                                'template' => 'Desk One!',
                                'places'   => array(
                                        'desk_centre' => array( 'x' => '0.4567', 'y' => 2, 'facing' => 'Sideways?', 'posture' => 'seated' ),
                                        'nowhere'     => array( 'x' => 0.5 ),
                                ),
                                'cameras'  => array(
                                        'desk'   => array( 'name' => '<b>Camera one</b>', 'aim' => 'desk_centre', 'zoom' => '1.5' ),
                                        'nowhere' => array( 'aim' => 'desk_centre' ),
                                ),
                        )
                );

                $this->assertSame( 'deskone', $room['template'] );
                $this->assertSame( array( 'desk_centre' ), array_keys( $room['places'] ) );
                $this->assertSame( 0.457, $room['places']['desk_centre']['x'] );
                $this->assertSame( 2.0, $room['places']['desk_centre']['y'] );
                $this->assertSame( 'sideways', $room['places']['desk_centre']['facing'] );
                $this->assertSame( array( 'desk' ), array_keys( $room['cameras'] ) );
                $this->assertSame( 'Camera one', $room['cameras']['desk']['name'] );
                $this->assertSame( 1.5, $room['cameras']['desk']['zoom'] );
                $this->assertSame( array( 'x' => 0.0, 'y' => 0.0, 'w' => 1.0, 'h' => 1.0 ), $room['cameras']['desk']['frame'] );
        }

        public function test_a_camera_that_was_changed_keeps_what_was_chosen(): void {
                $studio = $this->studio(
                        'desk_two',
                        array(
                                'desk' => array(
                                        'name'  => 'Kamera eins',
                                        'shot'  => Room::MEDIUM,
                                        'aim'   => 'desk_left',
                                        'x'     => 0.4,
                                        'y'     => 0.9,
                                        'dir'   => 20,
                                        'angle' => 40,
                                        'reach' => 1.1,
                                        'zoom'  => 2.0,
                                        'layer' => 0.8,
                                        'frame' => array( 'x' => 0.1, 'y' => 0.1, 'w' => 0.8, 'h' => 0.8 ),
                                ),
                        )
                );

                $camera = Room::camera( 'desk', Room::saved( $studio ) );

                $this->assertSame( 'Kamera eins', $camera['name'] );
                $this->assertSame( 'desk_left', $camera['aim'] );
                $this->assertSame( 0.4, $camera['x'] );
                $this->assertSame( 20.0, $camera['dir'] );
                $this->assertSame( 40.0, $camera['angle'] );
                $this->assertSame( 2.0, $camera['zoom'] );
                $this->assertSame( 0.8, $camera['layer'] );
                $this->assertSame( array( 'x' => 0.1, 'y' => 0.1, 'w' => 0.8, 'h' => 0.8 ), $camera['frame'] );
        }
}
