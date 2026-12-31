<?php
/**
 * Pose and picture of the room of start pictures.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\ImageMaker;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Pictures;
use Autonewshost\Studio\Repository as Studios;

require_once __DIR__ . '/StartbilderCase.php';

class PosesTest extends StartbilderCase {

	private const A = '11111111-2222-4333-8444-555555555555';

	/** The prompt of a picture as long as nobody chooses anything, as before there was a choice. */
	private const USUAL = "Image 1 shows the person, image 2 shows the studio. Make one photorealistic picture of this person in this studio, looking into the camera, mouth closed, face fully visible. Keep face, hair and outfit exactly as in image 1. Keep room, furniture, colours and light of the studio as in image 2. Match light, shadows and perspective. If a text below contradicts the images, the images count.\nPlace the person from image 1 in the studio from image 2. Pose and framing: seated at the desk, medium shot from the front, upper body and hands visible.";

	public function set_up(): void {
		parent::set_up();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
	}

	private function path( string $scene, string $more = '' ): string {
		return '/startbilder/{show}/bilder/' . Needs::key( $this->ids['member'], $scene, 'landscape' ) . $more;
	}

	private function prompt( string $scene, array $body = array() ): string {
		return $this->ask( 'POST', $this->path( $scene, '/vorschau' ), $body + array( 'text' => '' ) )['prompt'];
	}

	private function settings( array $body, int $status = 200 ): array {
		return $this->ask( 'POST', '/startbilder/{show}', $body, $status );
	}

	public function test_without_a_choice_prompt_and_pictures_are_as_before(): void {
		$prompt = $this->prompt( 'desk' );
		$this->assertStringStartsWith( self::USUAL . "\n", $prompt );
		$this->assertSame( $prompt, $this->prompt( 'desk', array( 'pose' => 'scene' ) ) );
		// A picture from before there was a choice has no such entries in its state.
		$this->put( $this->ids['member'], 'desk', $this->image() );
		$key = Needs::key( $this->ids['member'], 'desk', 'landscape' );
		Pictures::change(
			$this->ids['show'],
			static function ( array $all ) use ( $key ): array {
				unset( $all['cells'][ $key ]['state']['pose'], $all['cells'][ $key ]['state']['room'] );
				return $all;
			}
		);
		$data = $this->ask( 'GET', '/startbilder/{show}' );
		$this->assertSame( 'present', self::column( $data, 'state' )['desk-landscape'] );
		$this->assertSame( array( 'scene', '' ), array( $data['settings']['pose'], $data['settings']['room'] ) );
	}

	public function test_standing_leaves_desk_and_table_out(): void {
		$prompt = $this->prompt( 'desk', array( 'pose' => 'standing' ) );
		$this->assertMatchesRegularExpression( '/Pose and framing: standing upright[^\n]*\./', $prompt );
		preg_match( '/Pose and framing: [^\n]*/', $prompt, $line );
		$this->assertStringNotContainsString( 'desk', $line[0] );
		$this->assertStringContainsString( 'leave out every desk and table, even if image 2 shows one', $prompt );
		$this->assertStringNotContainsString( 'Keep room, furniture, colours', $prompt );
		$this->assertStringNotContainsString( 'leave out every desk', $this->prompt( 'desk', array( 'pose' => 'close' ) ) );
		// An own text without @scene does not use the choice.
		$own = $this->prompt(
			'desk',
			array(
				'pose' => 'standing',
				'text' => 'Place @person in @studio, waving.',
			)
		);
		$this->assertStringNotContainsString( 'leave out every desk', $own );
		$this->assertStringNotContainsString( 'standing upright', $own );
	}

	public function test_the_show_sets_the_desk_scenes_and_a_picture_can_differ(): void {
		$this->put( $this->ids['member'], 'desk', $this->image() );
		$this->put( $this->ids['member'], 'screen', $this->image() );
		$this->settings( array( 'pose' => 'sideways' ), 400 );
		$this->settings( array( 'pose' => 'own' ), 400 );
		$this->settings( array( 'pose' => 'standing' ) );
		$this->assertStringContainsString( 'standing upright', $this->prompt( 'desk' ) );
		$data = $this->ask( 'GET', '/startbilder/{show}' );
		$this->assertSame( array( 'stale', 'stale' ), array_values( self::column( $data, 'state' ) ) );
		$this->assertSame( array( 'pose' ), self::column( $data, 'changed' )['desk-landscape'] );

		// This picture keeps the pose of the scene.
		$data = $this->ask( 'POST', $this->path( 'desk' ), array( 'pose' => 'scene' ) );
		$this->assertSame( 'present', self::column( $data, 'state' )['desk-landscape'] );
		$this->assertStringStartsWith( self::USUAL . "\n", $this->prompt( 'desk' ) );

		// And this one gets words of its own.
		$this->ask( 'POST', $this->path( 'screen' ), array( 'pose' => 'own' ), 400 );
		$this->ask(
			'POST',
			$this->path( 'screen' ),
			array(
				'pose' => 'own',
				'own'  => 'leaning on a railing.',
			)
		);
		$this->assertStringContainsString( 'Pose and framing: leaning on a railing.', $this->prompt( 'screen' ) );
		$this->assertStringNotContainsString( 'leave out every desk', $this->prompt( 'screen' ) );
		$this->ask( 'POST', $this->path( 'screen' ), array( 'nodesk' => true ) );
		$this->assertStringContainsString( 'leave out every desk', $this->prompt( 'screen' ) );

		// Saving the text alone leaves the choice.
		$data = $this->ask( 'POST', $this->path( 'screen' ), array( 'text' => 'Show @person: @scene.' ) );
		$this->assertSame( 'own', self::column( $data, 'pose' )['screen-landscape'] );
	}

	public function test_another_picture_of_the_studio_can_be_the_room(): void {
		$talk = $this->image();
		$this->studio(
			array(
				'desk' => $this->ids['room'],
				'talk' => $talk,
			)
		);
		$before = Studios::get( $this->ids['studio'] );
		$this->put( $this->ids['member'], 'desk', $this->image() );
		$this->settings( array( 'room' => 'round' ), 400 );
		$data = $this->settings( array( 'room' => 'talk' ) );
		$this->assertSame( array( 'desk', 'talk' ), array_column( $data['rooms'], 'slot' ) );
		$this->assertSame( $talk, self::column( $data, 'studio_picture' )['desk-landscape']['id'] );
		$this->assertSame( array( 'room' ), self::column( $data, 'changed' )['desk-landscape'] );
		$data = $this->ask( 'POST', $this->path( 'desk' ), array( 'room' => 'scene' ) );
		$this->assertSame( $this->ids['room'], self::column( $data, 'studio_picture' )['desk-landscape']['id'] );
		$this->assertSame( 'present', self::column( $data, 'state' )['desk-landscape'] );
		$this->assertSame( $before, Studios::get( $this->ids['studio'] ) );
	}

	public function test_pose_and_room_go_to_fal_and_stay_with_the_taken_picture(): void {
		$this->connect_fal();
		ImageMaker::save_limits( '1', '10' );
		$talk = $this->image( 320, 180 );
		$this->studio(
			array(
				'desk' => $this->ids['room'],
				'talk' => $talk,
			)
		);
		$this->ask(
			'POST',
			$this->path( 'desk' ),
			array(
				'pose' => 'chair',
				'room' => 'talk',
			)
		);
		$this->ask(
			'POST',
			'/startbilder/{show}/bilder',
			array(
				'orders' => array( Needs::key( $this->ids['member'], 'desk', 'landscape' ) => self::A ),
				'usd'    => 0.04,
			)
		);
		$this->work( self::A );
		$this->assertStringContainsString( 'seated upright in an armchair', $this->orders[0]['prompt'] );
		$this->assertCount( 2, $this->orders[0]['image_urls'] );
		$data = $this->ask( 'GET', '/startbilder/{show}' );
		$data = $this->ask(
			'POST',
			$this->path( 'desk' ),
			array(
				'action' => 'take',
				'image'  => self::column( $data, 'next' )['desk-landscape']['id'],
			)
		);
		$this->assertSame( 'present', self::column( $data, 'state' )['desk-landscape'] );
		$this->assertSame( 'chair', self::column( $data, 'pose' )['desk-landscape'] );
		$this->assertCount( 1, $this->orders );
	}
}
