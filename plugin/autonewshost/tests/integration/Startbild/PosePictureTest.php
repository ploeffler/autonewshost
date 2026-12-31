<?php
/**
 * The pose of a start picture taken over from a picture: the third template and nothing else.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\ImageMaker;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Pictures;

require_once __DIR__ . '/StartbilderCase.php';

class PosePictureTest extends StartbilderCase {

	private const A = '11111111-2222-4333-8444-555555555555';

	public function set_up(): void {
		parent::set_up();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->connect_fal();
		ImageMaker::save_limits( '1', '10' );
	}

	private function key(): string {
		return Needs::key( $this->ids['member'], 'desk', 'landscape' );
	}

	/**
	 * Chooses a pose from a picture of the person's own start pictures.
	 *
	 * @param int $picture Attachment the posture comes from.
	 * @param int $status  Expected status.
	 * @return array<string,mixed> Answer.
	 */
	private function write( int $picture, int $status = 200 ): array {
		return $this->ask(
			'POST',
			'/startbilder/{show}/bilder/' . $this->key(),
			array(
				'text'        => '@person @scene',
				'pose'        => 'picture',
				'pose_image'  => $picture,
				'pose_source' => 'startbilder',
			),
			$status
		);
	}

	public function test_the_pose_from_a_picture_asks_for_the_posture_only_and_sends_a_third_template(): void {
		$pose = $this->image( 320, 180 );
		$this->person( $this->ids['member'], array( $this->ids['face'], $pose ) );

		$this->write( $pose );
		$stored = Pictures::all( $this->ids['show'] )['cells'][ $this->key() ];
		$this->assertSame( array( 'picture', $pose ), array( $stored['pose'], (int) $stored['pose_image'] ) );

		$preview = $this->ask(
			'POST',
			'/startbilder/{show}/bilder/' . $this->key() . '/vorschau',
			array(
				'text'       => '@person @scene',
				'pose'       => 'picture',
				'pose_image' => $pose,
			)
		);
		$this->assertStringContainsString( 'image 3 shows a body posture', $preview['prompt'] );
		$this->assertStringContainsString( 'Image 3 serves for the posture only', $preview['prompt'] );
		$this->assertStringContainsString( 'the same body posture as the person in image 3', $preview['prompt'] );
		$this->assertStringNotContainsString( 'Image 1 shows the person, image 2 shows the studio.', $preview['prompt'] );

		$this->ask(
			'POST',
			'/startbilder/{show}/bilder',
			array(
				'orders' => array( $this->key() => self::A ),
				'usd'    => 0.04,
			)
		);
		$this->work( self::A );
		$sent = $this->orders[0];
		$this->assertSame( $preview['prompt'], $sent['prompt'], 'fal gets what the preview shows.' );
		$this->assertCount( 3, $sent['image_urls'], 'The posture is a template of its own.' );
	}

	public function test_the_pose_from_a_picture_needs_a_picture(): void {
		$answer = $this->ask(
			'POST',
			'/startbilder/{show}/bilder/' . $this->key(),
			array(
				'text' => '@person @scene',
				'pose' => 'picture',
			),
			400
		);
		$this->assertStringContainsString( 'picture the posture comes from', $answer['message'] );
	}

	public function test_a_picture_the_person_may_not_see_is_no_pose(): void {
		$foreign = $this->image( 320, 180 );
		$this->write( $foreign, 403 );
		$this->assertSame( array(), Pictures::all( $this->ids['show'] )['cells'], 'Nothing is stored.' );
	}

	public function test_another_picture_for_the_posture_marks_the_taken_picture_as_outdated(): void {
		$one = $this->image( 320, 180 );
		$two = $this->image( 320, 180 );
		$this->person( $this->ids['member'], array( $this->ids['face'], $one, $two ) );
		$this->write( $one );
		$this->put( $this->ids['member'], 'desk', $this->ids['room'] );
		$this->assertSame( 'present', Pictures::find( Autonewshost\Show\Template::get( $this->ids['show'] ), 'desk', 'landscape' )['state'] );

		$this->write( $two );
		$this->assertSame( 'stale', Pictures::find( Autonewshost\Show\Template::get( $this->ids['show'] ), 'desk', 'landscape' )['state'] );
	}

	public function test_the_person_and_the_studio_are_no_posture_of_their_own(): void {
		$answer = $this->write( $this->ids['face'], 400 );
		$this->assertStringContainsString( 'images 1 and 2 already', $answer['message'] );
		$this->assertSame( array(), Pictures::all( $this->ids['show'] )['cells'], 'Nothing is stored.' );
	}
}
