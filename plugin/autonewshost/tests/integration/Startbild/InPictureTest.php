<?php
/**
 * Whether the moderation is embedded or stands in the scene, and where it stands there.
 *
 * @package Autonewshost
 */

use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Avatar\Module;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Pictures;
use Autonewshost\Startbild\Places;
use Autonewshost\Startbild\Prompts;

require_once __DIR__ . '/StartbilderCase.php';

class InPictureTest extends StartbilderCase {

	private const LEFT = 'The person is on the left half of the picture, seen from the viewer.';

	public function set_up(): void {
		parent::set_up();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
	}

	/** Switches the avatar service on, as if somebody had set it up. */
	private function on(): void {
		$this->assertTrue(
			Config::save(
				true,
				'fal',
				'key-id:secret',
				5.0,
				0.0,
				false,
				array(
					'model'        => FalDriver::HEYGEN,
					'prices'       => array( FalDriver::HEYGEN => 3.0 ),
					'usd_per_1000' => 0.1,
				)
			)
		);
		if ( ! Module::ready() ) {
			$this->markTestSkipped( 'ffmpeg with drawtext is not installed.' );
		}
	}

	private function path( string $scene, string $more = '', string $format = 'landscape' ): string {
		return '/startbilder/{show}/bilder/' . Needs::key( $this->ids['member'], $scene, $format ) . $more;
	}

	private function prompt( string $scene, array $body = array(), string $format = 'landscape' ): string {
		return $this->ask( 'POST', $this->path( $scene, '/vorschau', $format ), $body + array( 'text' => '' ) )['prompt'];
	}

	/** The show page of the sendungen area. */
	private function show(): array {
		return $this->ask( 'GET', '/sendungen/{show}' )['startbilder'];
	}

	public function test_without_a_choice_the_moderation_is_embedded_as_before(): void {
		$start = $this->show();
		$this->assertSame( 'embedded', $start['in_picture'] );
		$this->assertSame( 'scene', $this->ask( 'GET', '/startbilder/{show}' )['settings']['place'] );
		$this->assertStringNotContainsString( self::LEFT, $this->prompt( 'desk' ) );
		// The ways are those of this server, and they say what they do with the moderation.
		$this->assertSame(
			array(
				'openhands' => 'embedded',
				'local'     => 'nobody',
			),
			array_column( $start['ways'], 'shows', 'id' )
		);
	}

	public function test_the_scene_needs_the_avatar_service(): void {
		$this->assertFalse( $this->show()['possible'] );
		$this->assertNotSame( '', $this->show()['missing'] );
		$refused = $this->ask( 'POST', '/sendungen/{show}/moderation-im-bild', array( 'picture' => 'scene' ), 400 );
		$this->assertStringContainsString( $this->show()['missing'], $refused['message'] );

		$this->on();
		$start = $this->ask( 'POST', '/sendungen/{show}/moderation-im-bild', array( 'picture' => 'scene' ) );
		$this->assertTrue( $start['startbilder']['possible'] );
		$this->assertSame( 'scene', $start['startbilder']['in_picture'] );
		$this->assertSame( 'scene', array_column( $start['startbilder']['ways'], 'shows', 'id' )['avatar'] );
		$this->assertTrue( $start['startbilder']['on'] );
		$this->assertTrue( $this->ask( 'GET', '/startbilder/{show}' )['settings']['landscape'] );

		// And back: embedded switches the 16:9 pictures off, and the avatar service shows a portrait.
		$start = $this->ask( 'POST', '/sendungen/{show}/moderation-im-bild', array( 'picture' => 'embedded' ) );
		$this->assertSame( 'embedded', $start['startbilder']['in_picture'] );
		$this->assertSame( 'portrait', array_column( $start['startbilder']['ways'], 'shows', 'id' )['avatar'] );
		$this->assertFalse( $this->ask( 'GET', '/startbilder/{show}' )['settings']['landscape'] );
		$this->assertFalse( $this->ask( 'GET', '/startbilder/{show}' )['settings']['on'] );
	}

	public function test_a_place_this_page_does_not_know_is_refused(): void {
		$this->ask( 'POST', '/startbilder/{show}', array( 'place' => 'round' ), 400 );
		$this->ask( 'POST', '/sendungen/{show}/moderation-im-bild', array( 'picture' => 'round' ), 400 );
		$this->ask( 'POST', '/sendungen/{show}/moderation-im-bild', array(), 400 );
	}

	public function test_the_place_of_the_show_reaches_the_prompt_and_marks_pictures(): void {
		$this->put( $this->ids['member'], 'desk', $this->image() );
		$data = $this->ask( 'POST', '/startbilder/{show}', array( 'place' => Places::LEFT ) );
		$this->assertSame( Places::LEFT, $data['settings']['place'] );
		$this->assertSame( array( 'place' ), self::column( $data, 'changed' )['desk-landscape'] );
		$this->assertSame( 'stale', self::column( $data, 'state' )['desk-landscape'] );
		$this->assertStringContainsString( self::LEFT, $this->prompt( 'desk' ) );

		// Back to the place of the scene: the prompt is as before.
		$this->ask( 'POST', '/startbilder/{show}', array( 'place' => Places::SCENE ) );
		$this->assertStringNotContainsString( self::LEFT, $this->prompt( 'desk' ) );
	}

	public function test_one_picture_can_differ_from_the_show(): void {
		$this->ask( 'POST', '/startbilder/{show}', array( 'place' => Places::LEFT ) );
		$data = $this->ask( 'POST', $this->path( 'screen' ), array( 'place' => Places::RIGHT ) );
		$this->assertSame( Places::RIGHT, self::column( $data, 'place' )['screen-landscape'] );
		$this->assertStringContainsString( 'right half of the picture', $this->prompt( 'screen' ) );
		// Saving the text alone keeps the choice.
		$data = $this->ask( 'POST', $this->path( 'screen' ), array( 'text' => 'Show @person in @scene.' ) );
		$this->assertSame( Places::RIGHT, self::column( $data, 'place' )['screen-landscape'] );
		// Back to the place of the show.
		$data = $this->ask( 'POST', $this->path( 'screen' ), array( 'place' => '' ) );
		$this->assertSame( '', self::column( $data, 'place' )['screen-landscape'] );
		$this->assertStringContainsString( self::LEFT, $this->prompt( 'screen' ) );
	}

	public function test_in_the_middle_the_screen_stays_visible_beside_the_person(): void {
		$this->assertStringContainsString( 'a little to the side so that the large screen stays visible', $this->prompt( 'screen' ) );
		$this->ask( 'POST', '/startbilder/{show}', array( 'place' => Places::CENTER ) );
		$prompt = $this->prompt( 'screen' );
		$this->assertStringContainsString( 'in the middle so that the large screen stays visible beside the person', $prompt );
		$this->assertStringNotContainsString( 'a little to the side so that the large screen', $prompt );
		// A pose of its own replaces the words of the scene, and then nothing contradicts the place.
		$this->ask( 'POST', $this->path( 'screen' ), array( 'pose' => 'standing' ) );
		$this->assertStringContainsString( 'standing upright', $this->prompt( 'screen' ) );
	}

	public function test_a_place_is_only_for_16_by_9_and_for_one_person(): void {
		$this->ask(
			'POST',
			'/startbilder/{show}',
			array(
				'place'    => Places::LEFT,
				'portrait' => true,
			)
		);

		$this->assertStringNotContainsString( self::LEFT, $this->prompt( 'desk', array(), 'portrait' ) );

		// Two presenters keep the fixed places of the scene.
		$pair = Prompts::pair_snapshot( array(), Prompts::TEXT_PAIR, 'desk', 'landscape', '', null );
		$this->assertStringNotContainsString( self::LEFT, $pair['text'] );
	}

	public function test_an_own_text_without_the_scene_keeps_the_choice_but_does_not_use_it(): void {
		$this->put( $this->ids['member'], 'desk', $this->image() );
		$data = $this->ask(
			'POST',
			$this->path( 'desk' ),
			array(
				'place' => Places::LEFT,
				'text'  => 'Show @person, waving.',
			)
		);
		$this->assertSame( Places::LEFT, self::column( $data, 'place' )['desk-landscape'] );
		$this->assertStringNotContainsString( self::LEFT, $this->prompt( 'desk', array( 'text' => 'Show @person, waving.' ) ) );
	}

	public function test_a_picture_from_before_the_choice_is_not_outdated(): void {
		$this->put( $this->ids['member'], 'desk', $this->image() );
		$key = Needs::key( $this->ids['member'], 'desk', 'landscape' );
		Pictures::change(
			$this->ids['show'],
			static function ( array $all ) use ( $key ): array {
				unset( $all['cells'][ $key ]['state']['place'] );
				return $all;
			}
		);
		$data = $this->ask( 'GET', '/startbilder/{show}' );
		$this->assertSame( 'present', self::column( $data, 'state' )['desk-landscape'] );
		$this->assertSame( array( 'scene', '' ), array( $data['settings']['place'], self::column( $data, 'place' )['desk-landscape'] ) );
	}
}
