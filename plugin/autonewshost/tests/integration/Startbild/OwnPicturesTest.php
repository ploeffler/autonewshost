<?php
/**
 * Own start pictures of one episode: only the scenes the script has, one outfit, the price before the
 * first order, and the fixed pictures when something goes wrong (issue #561, point 6).
 *
 * @package Autonewshost
 */

use Autonewshost\Anchor\Wardrobe;
use Autonewshost\Approval\Episode;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Show\Template;
use Autonewshost\Startbild\Batch;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Settings;

require_once __DIR__ . '/StartbilderCase.php';

/**
 * No request leaves the test: fal answers as in Fal\FalAnswers, one picture costs 0.04 US dollars.
 */
class OwnPicturesTest extends StartbilderCase {

	/** The outfit this show uses in every test. */
	private string $outfit = '';

	public function set_up(): void {
		parent::set_up();
		$this->connect_fal();
		ImageMaker::save_limits( '1', '10' );
		$this->studio(
			array(
				'desk'  => $this->ids['room'],
				'total' => $this->ids['room'],
			)
		);
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$added        = Wardrobe::add(
			Repository::member( $this->ids['member'] ),
			array(
				'name'        => 'Blaue Jacke',
				'description' => '',
				'occasion'    => '',
				'shows'       => array(),
				'image'       => $this->ids['face'],
				'source'      => 'own photo',
			)
		);
		$this->outfit = (string) ( $added['id'] ?? '' );
		$this->assertNotSame( '', $this->outfit, 'The wardrobe takes the outfit.' );
	}

	/** Switches the own pictures on, with a limit for one episode and for the month. */
	private function on( float $per_episode = 1.0, float $limit = 5.0 ): void {
		Settings::save(
			$this->ids['show'],
			array(
				'on'          => true,
				'landscape'   => true,
				'mode'        => Settings::EPISODE,
				'per_episode' => $per_episode,
				'limit'       => $limit,
			)
		);
	}

	/** @return array<string,mixed> */
	private function show(): array {
		return Template::get( $this->ids['show'] );
	}

	/**
	 * @param string ...$scenes Scenes of the blocks.
	 * @return array<int,array<string,mixed>>
	 */
	private function segments( string ...$scenes ): array {
		return array_map(
			fn( string $scene ): array => array(
				'scene'     => $scene,
				'presenter' => $this->ids['member'],
			),
			$scenes
		);
	}

	/**
	 * The picture step of one episode. Waiting for pictures is the usual end of it.
	 *
	 * @param int                            $episode  Episode.
	 * @param array<int,array<string,mixed>> $segments Blocks.
	 * @param array<int,int>|null            $people   Staff ids by place, the speaking person only unless given.
	 * @return array<string,mixed> State after the step.
	 */
	private function step( int $episode, array $segments, ?array $people = null ): array {
		$people = $people ?? array( $this->ids['member'] => $this->ids['member'] );
		try {
			return Batch::run( Episode::load( $episode ), $this->show(), $segments, $people );
		} catch ( RenderLimit $waiting ) {
			$this->assertStringContainsString( Batch::WAITS, $waiting->getMessage(), 'Only the pictures of the episode make the video wait.' );
			return Batch::state( $episode );
		}
	}

	/** The name of the picture of the one person in a scene. */
	private function key( string $scene ): string {
		return Needs::key( $this->ids['member'], $scene, Settings::LANDSCAPE );
	}

	/** Orders that reached the paid queue of fal; nothing else of this step costs money. */
	private function paid(): int {
		return count( $this->orders );
	}

	public function test_a_fixed_show_has_no_own_pictures(): void {
		Settings::save(
			$this->ids['show'],
			array(
				'on'        => true,
				'landscape' => true,
			)
		);
		$segments = $this->segments( 'desk' );
		$state    = $this->step( $this->ids['episode'], $segments );
		$this->assertSame( array(), $state['keys'], 'Nothing of a fixed show is planned.' );
		$this->assertSame( '', $state['outfit']['id'], 'No outfit is taken out of the wardrobe.' );
		$this->assertSame( 0, $this->paid(), 'Nothing is ordered.' );
		$this->assertFalse( Batch::complete( $this->ids['episode'], $this->show(), $segments, array( $this->ids['member'] => $this->ids['member'] ) ) );
	}

	public function test_only_the_scenes_the_script_has_are_ordered(): void {
		$this->on();
		$segments = $this->segments( 'desk' );
		$state    = $this->step( $this->ids['episode'], $segments );
		$number   = (string) $state['keys'][ $this->key( 'desk' ) ]['id'];
		$this->assertSame( array( $this->key( 'desk' ) ), array_keys( $state['keys'] ), 'The scene the script has, and no other.' );
		$this->assertSame( $this->outfit, $state['outfit']['id'], 'One outfit for the whole episode.' );
		$this->assertSame( 0.04, $state['usd'], 'What the one order costs.' );

		$this->work( $number );
		$this->assertSame( 1, $this->paid(), 'One picture, not one for every scene of the show.' );
		$this->assertCount( 1, $this->orders );
		$outfit = (string) $this->orders[0]['image_urls'][0];
		$this->assertStringStartsWith( 'data:image/png;base64,', $outfit, 'The first picture of the request is the outfit of the episode.' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading back what was sent.
		$this->assertSame( (string) file_get_contents( (string) get_attached_file( $this->ids['face'] ) ), (string) base64_decode( substr( $outfit, 22 ) ), 'It is the picture the wardrobe holds.' );
	}

	public function test_the_estimate_counts_the_scenes_of_the_show_before_the_switch(): void {
		$this->on();
		$estimate = Batch::estimate( $this->show() );
		$this->assertSame( 2, $estimate['pictures'], 'Both scenes of the show with one person, before the script is known.' );
		$this->assertSame( 0.08, $estimate['usd'] );
		$this->assertSame( 2.4, $estimate['usd_month'], 'Thirty episodes a month.' );
		$this->assertSame( '', $estimate['refusal'] );
		$this->assertSame( 0, $this->paid(), 'An estimate orders nothing.' );
	}

	public function test_a_second_run_of_the_same_attempt_orders_nothing(): void {
		$this->on();
		$segments = $this->segments( 'desk' );
		$key      = $this->key( 'desk' );
		$state    = $this->step( $this->ids['episode'], $segments );
		$number   = (string) $state['keys'][ $key ]['id'];
		$again    = $this->step( $this->ids['episode'], $segments );
		$this->assertSame( $number, (string) $again['keys'][ $key ]['id'], 'The restarted episode finds its own order.' );
		$this->assertSame( 0, $this->paid(), 'Nothing is ordered a second time.' );
		$this->work( $number );
		$this->assertSame( 1, $this->paid() );

		$state = $this->step( $this->ids['episode'], $segments );
		$this->assertSame( 'review', $state['keys'][ $key ]['state'], 'A made picture waits for a person, it is not used by itself.' );
		$this->assertSame( 1, $this->paid() );
	}

	public function test_a_taken_picture_is_the_picture_of_the_episode(): void {
		$this->on();
		$segments = $this->segments( 'desk' );
		$key      = $this->key( 'desk' );
		$state    = $this->step( $this->ids['episode'], $segments );
		$this->work( (string) $state['keys'][ $key ]['id'] );
		$ready = $this->step( $this->ids['episode'], $segments );
		$image = (int) $ready['keys'][ $key ]['image'];
		$this->assertGreaterThan( 0, $image, 'A finished picture is there to look at.' );
		$this->assertSame( 0, Batch::picture( $this->ids['episode'], $this->ids['show'], $this->ids['member'], 'desk' ), 'Before somebody takes it, the episode has no own picture.' );

		$data = $this->ask(
			'POST',
			'/startbilder/folgen/{episode}/bilder/' . $key,
			array(
				'action' => 'take',
				'image'  => $image,
			)
		);
		$this->assertSame( 'taken', $data['pictures'][0]['state'] );
		$this->assertSame( $image, Batch::picture( $this->ids['episode'], $this->ids['show'], $this->ids['member'], 'desk' ), 'The video shows the picture a person took.' );
		$this->assertTrue( Batch::complete( $this->ids['episode'], $this->show(), $segments, array( $this->ids['member'] => $this->ids['member'] ) ), 'Nothing is missing any more.' );

		$next = $this->episode( $this->ids['show'] );
		$same = $this->step( $next, $segments );
		$this->assertSame( $image, (int) $same['taken'][ $key ], 'The next episode with the same outfit and scene uses the picture that is there.' );
		$this->assertSame( 1, $this->paid(), 'It orders nothing.' );
	}

	public function test_a_refused_picture_keeps_the_fixed_pictures(): void {
		$this->on();
		$segments = $this->segments( 'desk' );
		$key      = $this->key( 'desk' );
		$state    = $this->step( $this->ids['episode'], $segments );
		$this->work( (string) $state['keys'][ $key ]['id'] );
		$ready = $this->step( $this->ids['episode'], $segments );
		$data  = $this->ask(
			'POST',
			'/startbilder/folgen/{episode}/bilder/' . $key,
			array(
				'action' => 'drop',
				'image'  => (int) $ready['keys'][ $key ]['image'],
			)
		);
		$this->assertNotSame( '', $data['fallback'], 'The reason is named.' );
		$this->assertSame( 0, Batch::picture( $this->ids['episode'], $this->ids['show'], $this->ids['member'], 'desk' ), 'The episode shows the fixed pictures.' );
		$this->assertFalse( Batch::complete( $this->ids['episode'], $this->show(), $segments, array( $this->ids['member'] => $this->ids['member'] ) ) );
		$this->assertSame( 1, $this->paid(), 'A refused picture is not made again by itself.' );
	}

	public function test_a_picture_of_an_older_attempt_is_not_seen(): void {
		$this->on();
		$segments = $this->segments( 'desk' );
		$key      = $this->key( 'desk' );
		$state    = $this->step( $this->ids['episode'], $segments );
		$this->work( (string) $state['keys'][ $key ]['id'] );
		$ready = $this->step( $this->ids['episode'], $segments );

		$refused = $this->call(
			'POST',
			'/startbilder/folgen/{episode}/bilder/' . $key,
			array(
				'action' => 'take',
				'image'  => (int) $ready['keys'][ $key ]['image'] + 1000,
			)
		);
		$this->assertSame( 400, $refused->get_status(), 'Only the picture a person saw can be taken.' );
		$this->assertSame( 0, Batch::picture( $this->ids['episode'], $this->ids['show'], $this->ids['member'], 'desk' ) );
	}

	public function test_a_price_above_the_limit_of_the_episode_keeps_the_fixed_pictures(): void {
		$this->on( 0.01 );
		$state = $this->step( $this->ids['episode'], $this->segments( 'desk' ) );
		$this->assertSame( 0, $this->paid(), 'Nothing is ordered above the limit.' );
		$this->assertStringContainsString( 'cost more than', $state['fallback'], 'The reason names the limit.' );
		$this->assertSame( 0, Batch::picture( $this->ids['episode'], $this->ids['show'], $this->ids['member'], 'desk' ) );
	}

	public function test_a_picture_that_failed_keeps_the_fixed_pictures_and_is_made_once_more(): void {
		$this->on();
		$segments                    = $this->segments( 'desk' );
		$key                         = $this->key( 'desk' );
		$state                       = $this->step( $this->ids['episode'], $segments );
		$number                      = (string) $state['keys'][ $key ]['id'];
		$this->answers['requests/1'] = array( 422, array( 'detail' => 'unsafe' ) );
		$this->work( $number );
		$state = $this->step( $this->ids['episode'], $segments );
		$this->assertNotSame( '', $state['fallback'], 'A failed picture keeps the fixed pictures.' );
		$this->assertSame( 0, Batch::picture( $this->ids['episode'], $this->ids['show'], $this->ids['member'], 'desk' ) );

		$data = $this->ask( 'POST', '/startbilder/folgen/{episode}/nochmal', array() );
		$this->assertSame( '', $data['fallback'], 'A person may try again.' );
		$again = $this->step( $this->ids['episode'], $segments );
		$this->assertNotSame( $number, (string) $again['keys'][ $key ]['id'], 'The new attempt has its own number, so the old one is never paid twice.' );
		$this->work( (string) $again['keys'][ $key ]['id'] );
		$this->assertSame( 2, $this->paid(), 'The new attempt is one order of its own.' );
	}

	public function test_two_people_speaking_keep_the_fixed_pictures(): void {
		$this->on();
		$other    = Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['home'],
				'role'        => 'presenter',
				'name'        => 'Zweite Person',
				'voice'       => 'anna',
				'duties'      => array( 'Evening' ),
				'images'      => array( $this->image() ),
			)
		);
		$segments = array(
			array(
				'scene'     => 'desk',
				'presenter' => $this->ids['member'],
			),
			array(
				'scene'     => 'total',
				'presenter' => $other,
			),
		);
		$people   = array(
			$this->ids['member'] => $this->ids['member'],
			$other               => $other,
		);
		$state    = $this->step( $this->ids['episode'], $segments, $people );
		$this->assertSame( 0, $this->paid(), 'Two people in one outfit are not ordered.' );
		$this->assertStringContainsString( 'more than one person', $state['fallback'], 'The reason names the second person.' );
	}

	public function test_an_episode_without_an_outfit_keeps_the_fixed_pictures(): void {
		$this->on();
		$member = Repository::member( $this->ids['member'] );
		$this->assertNotNull( $member );
		$this->assertTrue( Wardrobe::remove( $member, $this->outfit ) );
		$state = $this->step( $this->ids['episode'], $this->segments( 'desk' ) );
		$this->assertSame( 0, $this->paid() );
		$this->assertStringContainsString( 'wardrobe', $state['fallback'], 'The reason names the wardrobe.' );
	}
}
