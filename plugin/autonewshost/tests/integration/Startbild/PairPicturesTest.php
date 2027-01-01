<?php
/**
 * One start picture with both presenters together: what the show needs, what an order is made of,
 * and which changes make it outdated.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\ImageMaker;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Show\Template;
use Autonewshost\Show\Together;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;
use Autonewshost\Startbild\Actions;
use Autonewshost\Startbild\Material;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Pictures;
use Autonewshost\Startbild\Poses;
use Autonewshost\Startbild\Production;
use Autonewshost\Startbild\Prompts;
use Autonewshost\Startbild\Settings;

require_once __DIR__ . '/StartbilderCase.php';

class PairPicturesTest extends StartbilderCase {

	private const A = '11111111-2222-4333-8444-555555555555';

	/** Second presenter of the newsroom. */
	private int $second = 0;

	/** The show whose two presenters are on air together. */
	private int $pair = 0;

	public function set_up(): void {
		parent::set_up();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->second = Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['home'],
				'role'        => 'presenter',
				'name'        => 'Zweite Moderation',
				'voice'       => 'bert',
			)
		);
		$this->person( $this->second, array( $this->image(), $this->image() ) );
		$this->pair = (int) Template::save(
			array(
				'title'       => 'Paar',
				'newsroom_id' => $this->ids['home'],
				'format'      => 'main',
				'language'    => 'de',
				'studio_id'   => $this->ids['studio'],
				'together'    => Together::ALWAYS,
				'sections'    => array(
					array(
						'section' => 'politik',
						'weight'  => 1,
					),
				),
			)
		);
		Presenters::save_show( $this->pair, array( $this->ids['member'], $this->second ), Rotation::FIXED, 2 );
		Settings::save( $this->pair, array( 'on' => true ) );
	}

	/** The show of the two presenters as Show\Template describes it. */
	private function show(): array {
		return Template::get( $this->pair );
	}

	/** The scene in which both are shown together, out of what the show needs. */
	private function scene(): string {
		$pairs = Needs::pairs( $this->show() );
		return Needs::parts( $pairs[0] )['scene'];
	}

	/** The scene of an own picture of the first presenter. */
	private function alone(): string {
		$people = Needs::people( $this->show() );
		return $people[ $this->ids['member'] ][0];
	}

	/** Name of a pair picture of both presenters. */
	private function pair_key( string $scene, int $one = 0, int $two = 0, string $format = 'landscape' ): string {
		return Needs::pair_key( $one ? $one : $this->ids['member'], $two ? $two : $this->second, $scene, $format );
	}

	/** Puts a picture with both presenters into use, as if a person had taken it. */
	private function put_pair( string $scene, int $image, string $format = 'landscape' ): void {
		$key   = $this->pair_key( $scene );
		$state = Material::pair_state( $this->show(), $this->ids['member'], $this->second, $scene );
		Pictures::change(
			$this->pair,
			static function ( array $all ) use ( $key, $image, $state ): array {
				$all['cells'][ $key ] = array(
					'image' => $image,
					'state' => $state,
					'at'    => time(),
				);
				return $all;
			}
		);
	}

	private function fal( string $day = '10' ): void {
		$this->connect_fal();
		ImageMaker::save_limits( $day, '20' );
	}

	/** All pictures of the show, by name. */
	private function cells(): array {
		$data = $this->ask( 'GET', '/startbilder/' . $this->pair );
		return array_column( $data['cells'], null, 'key' );
	}

	public function test_the_lower_id_stands_left_and_swapping_the_two_is_the_same_picture(): void {
		$one = $this->pair_key( 'total' );
		$this->assertSame( $one, Needs::pair_key( $this->second, $this->ids['member'], 'total', 'landscape' ) );
		$this->assertSame( min( $this->ids['member'], $this->second ) . '+' . max( $this->ids['member'], $this->second ) . '-total-landscape', $one );
		$this->assertSame(
			array(
				'person'  => min( $this->ids['member'], $this->second ),
				'partner' => max( $this->ids['member'], $this->second ),
				'people'  => array( min( $this->ids['member'], $this->second ), max( $this->ids['member'], $this->second ) ),
				'scene'   => 'total',
				'format'  => 'landscape',
			),
			Needs::parts( $one )
		);
		$this->assertSame(
			array(
				'left'  => min( $this->ids['member'], $this->second ),
				'right' => max( $this->ids['member'], $this->second ),
			),
			Needs::places( $one )
		);
		$this->assertSame( '', Needs::pair_key( $this->ids['member'], $this->ids['member'], 'total', 'landscape' ), 'One person twice is no pair.' );
		$this->assertSame( array( 0, 0 ), array_values( Needs::places( Needs::key( $this->ids['member'], 'total', 'landscape' ) ) ) );
	}

	public function test_a_pair_is_needed_for_each_scene_the_two_are_shown_in_and_never_upright(): void {
		$pairs = Needs::pairs( $this->show() );
		$this->assertNotEmpty( $pairs );
		foreach ( $pairs as $key ) {
			$this->assertSame( 'landscape', Needs::parts( $key )['format'], 'A short video in 9:16 keeps one person.' );
		}
		$of = Needs::of( $this->show() );
		$this->assertSame( array(), array_diff( $pairs, $of ), 'The list of a show names them.' );
		foreach ( $pairs as $key ) {
			$this->assertContains( Needs::parts( $key )['scene'], array( 'total', 'desk', 'screen', 'pair' ), $key );
		}
	}

	public function test_a_missing_pair_is_named_but_never_holds_an_episode_up(): void {
		$pairs = Production::pairs_missing( $this->show() );
		$this->assertNotEmpty( $pairs );
		$this->assertSame( $pairs, $this->ask( 'GET', '/startbilder/' . $this->pair )['pairs_missing'], 'The workspace names them.' );

		$summary = Actions::summary( $this->show() );
		$this->assertSame( count( Needs::of( $this->show() ) ), $summary['total'] );
		$this->assertSame( 0, $summary['ready'] );

		$waiting = array_merge( array(), ...array_values( Production::waiting( $this->pair ) ) );
		foreach ( $pairs as $key ) {
			$this->assertNotContains( $key, $waiting, 'What an episode waits for never names a pair.' );
		}

		$this->put_pair( Needs::parts( $pairs[0] )['scene'], $this->image() );
		$this->assertCount( count( $pairs ) - 1, Production::pairs_missing( $this->show() ) );
	}

	public function test_a_pair_is_ordered_from_both_faces_and_the_studio(): void {
		$this->fal();
		$key    = $this->pair_key( $this->scene() );
		$orders = array( $key => self::A );
		$price  = $this->ask( 'POST', '/startbilder/' . $this->pair . '/preis', array( 'cells' => array( $key ) ) );
		$this->assertSame( 1, $price['count'] );
		$this->assertSame( '', $price['refusal'] );
		$data = $this->ask(
			'POST',
			'/startbilder/' . $this->pair . '/bilder',
			array(
				'orders' => $orders,
				'usd'    => $price['usd'],
			)
		);
		$this->assertSame( 'working', array_column( $data['cells'], null, 'key' )[ $key ]['state'] );
		$this->work( self::A );

		$sent = $this->orders[0];
		$this->assertSame( '16:9', $sent['aspect_ratio'] );
		$this->assertCount( 3, $sent['image_urls'], 'First and second presenter, then the studio.' );
		$this->assertStringContainsString( 'image 1 shows the first person, image 2 shows the second person, image 3 shows the studio', strtolower( $sent['prompt'] ) );
		$this->assertStringContainsString( 'The first person is on the left of the picture, the second person on the right.', $sent['prompt'] );
		$this->assertStringContainsString( 'Place @person and @partner in @studio', Prompts::TEXT_PAIR );

		$cell = $this->cells()[ $key ];
		$this->assertSame( 'review', $cell['state'] );
		$this->assertSame( 'Geheim Presenter', $cell['left'] );
		$this->assertSame( 'Zweite Moderation', $cell['right'] );
		$this->assertSame( array( min( $this->ids['member'], $this->second ), max( $this->ids['member'], $this->second ) ), array( $cell['person'], $cell['partner'] ) );

		$this->ask(
			'POST',
			'/startbilder/' . $this->pair . '/bilder/' . $key,
			array(
				'action' => 'take',
				'image'  => $cell['next']['id'],
			)
		);
		$this->assertSame( $cell['next']['id'], Pictures::pair_image( $this->pair, $this->ids['member'], $this->second, $this->scene() ) );
		$this->assertSame( 0, Pictures::pair_image( $this->pair, $this->ids['member'], $this->second, $this->scene(), 'portrait' ) );
		$this->assertNotContains( $key, Production::pairs_missing( $this->show() ) );
	}

	public function test_the_description_of_a_pair_knows_the_second_person_and_a_single_one_does_not(): void {
		$key     = $this->pair_key( $this->scene() );
		$preview = $this->ask( 'POST', '/startbilder/' . $this->pair . '/bilder/' . $key . '/vorschau', array( 'text' => '@person and @partner in @studio, @scene.' ) );
		$this->assertSame( array(), $preview['unknown'], 'A pair knows @partner.' );
		$this->assertSame( array( 'person', 'partner', 'studio', 'scene' ), array_values( array_filter( array_column( $preview['pieces'], 'block' ) ) ) );
		$this->assertStringContainsString( 'the first person from image 1', $preview['prompt'] );
		$this->assertStringContainsString( 'the second person from image 2', $preview['prompt'] );

		$alone   = Needs::key( $this->ids['member'], $this->alone(), 'landscape' );
		$preview = $this->ask( 'POST', '/startbilder/' . $this->pair . '/bilder/' . $alone . '/vorschau', array( 'text' => '@person and @partner in @studio.' ) );
		$this->assertSame( array( '@partner' ), $preview['unknown'], 'A picture of one person has no second one.' );
	}

	public function test_a_change_of_one_person_makes_only_her_or_his_pictures_outdated(): void {
		$key = $this->pair_key( $this->scene() );
		$this->put_pair( $this->scene(), $this->image() );
		$this->put( $this->second, $this->alone(), $this->image(), 'landscape', $this->pair );
		$this->assertSame( 'present', $this->cells()[ $key ]['state'] );

		$this->person( $this->second, array( $this->image() ) );
		$cells = $this->cells();
		$this->assertSame( 'stale', $cells[ $key ]['state'] );
		$this->assertSame( array( 'picture' ), $cells[ $key ]['changed'] );
		$this->assertSame( array(), $cells[ Needs::key( $this->ids['member'], $this->alone(), 'landscape' ) ]['changed'], 'Nobody else becomes outdated.' );

		$this->put_pair( $this->scene(), $this->image() );
		$this->assertSame( 'present', $this->cells()[ $key ]['state'] );
	}

	public function test_the_shelf_offers_the_pictures_of_both_presenters(): void {
		$key  = $this->pair_key( $this->scene() );
		$data = $this->ask( 'GET', '/startbilder/' . $this->pair . '/vorhanden?cell=' . rawurlencode( $key ) . '&source=startbilder' );
		$this->assertSame( 'Start pictures of both presenters', $data['sources']['startbilder']['label'] );
		$this->assertSame( '', $data['sources']['startbilder']['why'] );
		$names = array_column( $data['pictures'], 'where' );
		$this->assertContains( 'Geheim Presenter', $names );
		$this->assertContains( 'Zweite Moderation', $names );

		$alone = $this->ask( 'GET', '/startbilder/' . $this->pair . '/vorhanden?cell=' . rawurlencode( Needs::key( $this->ids['member'], $this->alone(), 'landscape' ) ) . '&source=startbilder' );
		$this->assertSame( 'Start pictures of this person', $alone['sources']['startbilder']['label'] );
		$this->assertNotContains( 'Zweite Moderation', array_column( $alone['pictures'], 'where' ) );
	}

	public function test_a_picture_with_two_presenters_needs_the_consent_of_both(): void {
		$key = $this->pair_key( $this->scene() );
		$one = $this->ask(
			'POST',
			'/startbilder/' . $this->pair . '/bilder/' . $key . '/wahl',
			array(
				'source' => 'startbilder',
				'id'     => $this->ids['face'],
			),
			400
		);
		$this->assertSame( array( 'Confirm that you may use this picture, and that both people shown agree.' ), $one['data']['errors'] );

		$data = $this->ask(
			'POST',
			'/startbilder/' . $this->pair . '/bilder/' . $key . '/wahl',
			array(
				'source'    => 'startbilder',
				'id'        => $this->ids['face'],
				'confirmed' => true,
			)
		);
		$cell = array_column( $data['cells'], null, 'key' )[ $key ];
		$this->assertSame( 'review', $cell['state'] );
	}

	public function test_the_pose_of_a_pair_keeps_the_place_of_the_other_one(): void {
		$chosen = array(
			'pose'    => 'chair',
			'own'     => '',
			'nodesk'  => false,
			'room'    => '',
			'picture' => 0,
		);
		$both   = Poses::words( $chosen, 'pair', true );
		$this->assertStringNotContainsString( 'stays empty', (string) $both['text'], 'The second presenter takes the other place.' );
		$alone = Poses::words( $chosen, 'pair', false );
		$this->assertStringContainsString( 'the other half stays empty', (string) $alone['text'] );
	}

	public function test_a_show_without_two_presenters_or_with_them_in_turn_needs_no_pair(): void {
		Presenters::save_show( $this->pair, array( $this->ids['member'], $this->second ), Rotation::FIXED, 1 );
		$this->assertSame( array(), Needs::pairs( $this->show() ) );

		Presenters::save_show( $this->pair, array( $this->ids['member'], $this->second ), Rotation::FIXED, 2 );
		Template::save( array( 'together' => Together::ALTERNATE ) + Template::get( $this->pair ), $this->pair );
		$this->assertSame( array(), Needs::pairs( $this->show() ) );

		Template::save( array( 'together' => Together::ENDS ) + Template::get( $this->pair ), $this->pair );
		$this->assertCount( 1, Needs::pairs( $this->show() ), 'Greeting and sign-off are spoken together.' );
	}
}
