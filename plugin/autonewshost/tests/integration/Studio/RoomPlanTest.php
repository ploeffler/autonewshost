<?php
/**
 * The room plan of a studio inside a real WordPress: what is stored, what is refused, and what
 * the preview of the studio page gets.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\StudioActions;
use Autonewshost\Data\Schema;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Roles\Installer;
use Autonewshost\Show\PostType as ShowPostType;
use Autonewshost\Studio\LayoutRest;
use Autonewshost\Studio\Module;
use Autonewshost\Studio\PostType;
use Autonewshost\Studio\Repository;
use Autonewshost\Studio\Room;

/**
 * A studio keeps its room plan, refuses an impossible one and hands it to the preview.
 */
class RoomPlanTest extends WP_UnitTestCase {

        private int $newsroom;

        public function set_up(): void {
                parent::set_up();
                PostTypes::register();
                ShowPostType::register_post_type();
                PostType::register_post_type();
                Module::register();
                Schema::create_tables();
                update_option( Schema::OPTION, (string) Schema::VERSION );
                delete_option( Seeder::DONE_OPTION );
                Seeder::maybe_seed();
                delete_option( Installer::OPTION );
                Installer::maybe_sync();
                $this->newsroom = Newsrooms::find( 'allgemein' )->id;
        }

        public function tear_down(): void {
                Actor::reset();
                parent::tear_down();
        }

        private function person( string $role = 'producer' ): Actor {
                $user_id = self::factory()->user->create( array( 'role' => "anh_$role" ) );
                Membership::set( $user_id, array( $this->newsroom ) );
                wp_set_current_user( $user_id );
                return Actor::real( $user_id );
        }

        private function picture( string $name = 'scene.png' ): int {
                $dir  = wp_upload_dir();
                $path = $dir['path'] . '/' . wp_unique_filename( $dir['path'], $name );
                file_put_contents( $path, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- test file.
                return self::factory()->attachment->create_object(
                        $path,
                        0,
                        array(
                                'post_mime_type' => 'image/png',
                                'post_type'      => 'attachment',
                        )
                );
        }

        /**
         * A room plan as the room view sends it.
         *
         * @param string $template Key of Room::TEMPLATES.
         * @param array<mixed> $cameras Cameras, empty for none sent.
         * @return array<string,mixed>
         */
        private function plan( string $template = 'round_four', array $cameras = array() ): array {
                $plan = array(
                        'template' => $template,
                        'places'   => Room::from_template( $template ),
                );
                if ( $cameras ) {
                        $plan['cameras'] = $cameras;
                }
                return $plan;
        }

        public function test_a_plan_is_stored_with_the_studio_and_comes_back(): void {
                $actor = $this->person( 'producer' );
                $id    = StudioActions::save(
                        $actor,
                        array(
                                'title' => 'Room',
                                'room'  => $this->plan( 'talk_two' ),
                        )
                );
                $this->assertIsInt( $id );

                $studio = Repository::get( $id );
                $this->assertSame( 'talk_two', $studio['room']['template'] );
                $this->assertSame( array( 'armchair_left', 'armchair_right' ), array_keys( $studio['room']['places'] ) );
                $this->assertSame( Room::RIGHT, $studio['room']['places']['armchair_left']['facing'] );
                // The marker that only told the check about a sent list is not stored.
                $this->assertArrayNotHasKey( 'cameras_sent', $studio['room'] );
        }

        public function test_the_plan_of_a_studio_that_never_had_one_stays_empty(): void {
                $actor = $this->person( 'producer' );
                $id    = StudioActions::save( $actor, array( 'title' => 'Plain' ) );

                $studio = Repository::get( $id );
                $this->assertSame( '', $studio['room']['template'] );
                $this->assertSame( array(), $studio['room']['places'] );
                $this->assertArrayNotHasKey( 'cameras', $studio['room'] );
                $this->assertFalse( Room::plan( $studio )['planned'] );
        }

        public function test_an_empty_camera_list_is_refused(): void {
                $actor = $this->person( 'producer' );

                $plan            = $this->plan( 'desk_one' );
                $plan['cameras'] = array();

                $this->assertWPError(
                        StudioActions::save(
                                $actor,
                                array(
                                        'title' => 'Room',
                                        'room'  => $plan,
                                )
                        )
                );
        }

        public function test_a_three_d_camera_is_refused(): void {
                $actor = $this->person( 'producer' );

                $this->assertWPError(
                        StudioActions::save(
                                $actor,
                                array(
                                        'title' => 'Room',
                                        'room'  => $this->plan( 'desk_one', array( 'desk' => array( 'shot' => Room::THREE_D, 'aim' => 'desk_centre' ) ) ),
                                )
                        )
                );
        }

        public function test_a_camera_without_a_target_is_refused(): void {
                $actor = $this->person( 'producer' );
                $plan  = $this->plan( 'desk_one', array( 'desk' => array( 'aim' => 'desk_centre' ) ) );
                $this->assertIsInt( StudioActions::save( $actor, array( 'title' => 'Room', 'room' => $plan ) ) );

                $plan['cameras']['desk']['aim'] = 'nowhere';
                $this->assertWPError( StudioActions::save( $actor, array( 'title' => 'Room', 'room' => $plan ) ) );
        }

        public function test_a_picture_keeps_the_mark_of_the_plan_it_was_made_for(): void {
                $actor  = $this->person( 'producer' );
                $plan   = $this->plan( 'desk_one', array( 'desk' => array( 'aim' => 'desk_centre' ) ) );
                $plan['places'] = Room::from_template( 'desk_one' );
                $id     = StudioActions::save(
                        $actor,
                        array(
                                'title' => 'Room',
                                'room'  => $plan,
                                'scenes' => array(
                                        'desk' => array(
                                                'id'     => $this->picture(),
                                                'source' => 'own photo',
                                                'rights' => 'all rights',
                                        ),
                                ),
                        )
                );
                $this->assertIsInt( $id );

                $studio = Repository::get( $id );
                $this->assertSame( Room::mark( $studio, 'desk' ), $studio['scenes']['desk']['plan'] );
                $this->assertTrue( Room::fits( $studio, 'desk' ) );
                $this->assertFalse( Room::fits( $studio, 'total' ) );

                // Another template moves the person, so the picture of the desk no longer fits.
                $plan['template'] = 'desk_two';
                $plan['places']   = Room::from_template( 'desk_two' );
                $this->assertIsInt(
                        StudioActions::save(
                                $actor,
                                array(
                                        'title'  => 'Room',
                                        'room'   => $plan,
                                        'scenes' => $studio['scenes'],
                                ),
                                $id
                        )
                );
                $this->assertFalse( Room::fits( Repository::get( $id ), 'desk' ) );
        }

        public function test_the_preview_gets_the_plan_with_every_camera(): void {
                $actor = $this->person( 'producer' );
                $id    = StudioActions::save(
                        $actor,
                        array(
                                'title' => 'Room',
                                'room'  => $this->plan( 'round_four' ),
                        )
                );
                $this->assertIsInt( $id );

                $request = new WP_REST_Request( 'GET', '/autonewshost/v1/sendungen/studios/flaechen' );
                $request->set_param( 'studio', $id );
                $request->set_param( 'show', 0 );
                $answer = LayoutRest::areas( $actor, $request );

                $this->assertIsArray( $answer );
                $this->assertArrayHasKey( 'room', $answer );
                $room = $answer['room'];
                $this->assertTrue( $room['planned'] );
                $this->assertSame( Repository::SCENES, array_keys( $room['cameras'] ) );
                $this->assertSame( array( 'round_1', 'round_2', 'round_3' ), $room['cameras']['total']['sees'] );
                $this->assertSame( array(), $room['cameras']['close']['sees'] );
                $this->assertNotEmpty( $room['templates'] );
                $this->assertArrayHasKey( 'screen', $room['places'] );
        }

        public function test_a_std_studio_answers_a_plan_without_places(): void {
                $actor   = $this->person( 'viewer' );
                $request = new WP_REST_Request( 'GET', '/autonewshost/v1/sendungen/studios/flaechen' );
                $request->set_param( 'studio', 0 );
                $request->set_param( 'show', 0 );
                $answer = LayoutRest::areas( $actor, $request );

                $this->assertIsArray( $answer );
                $this->assertFalse( $answer['room']['planned'] );
                $this->assertSame( array(), $answer['room']['places'] );
        }
}
