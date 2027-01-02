<?php
/**
 * The ways and the model of one show, chosen at the member of the role that owns them (issues #589, #590).
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\Models;
use Autonewshost\Ai\Writing;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Core\Models as VideoModels;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Core\Ways;
use Autonewshost\Roles\Assignments;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Show\Template;

require_once __DIR__ . '/RestCase.php';

/**
 * The card at "Production" and at "Script editor" lists every show of its newsroom once, with what
 * applies to it; changing one show changes no other.
 */
class ShowChoicesTest extends RestCase {

	/**
	 * The card at the virtual member "Producer" of a newsroom.
	 */
	private const PRODUCER = '/redaktion/mitarbeiter/{producer}/wege';

	/**
	 * The card at the virtual member "Script editor" of a newsroom.
	 */
	private const WRITER = '/redaktion/mitarbeiter/{writer}/schreiben';

	/**
	 * The models of the ways of a newsroom (issue #589).
	 */
	private const MODELS = '/redaktion/mitarbeiter/{producer}/wege/modelle';

	/**
	 * The models of the ways of one show.
	 */
	private const SHOW_MODELS = '/sendungen/{show}/modelle';

	public function set_up(): void {
		parent::set_up();
		$this->ids['producer'] = Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['home'],
				'role'        => 'producer',
				'name'        => 'Geheim Produktion',
			)
		);
		$this->ids['writer']   = Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['home'],
				'role'        => 'script_editor',
				'name'        => 'Geheim Skript',
			)
		);
		// A second show of the same newsroom, so that a change can be seen to stay with one show.
		$this->ids['second'] = (int) Template::save(
			array(
				'title'       => 'Geheim Zweitsendung',
				'newsroom_id' => $this->ids['home'],
				'format'      => 'short',
				'language'    => 'de',
			)
		);
		Ways::forget();
		Writing::forget();
		Models::forget();
		VideoModels::forget();
	}

	public function tear_down(): void {
		Ways::forget();
		Writing::forget();
		Models::forget();
		VideoModels::forget();
		parent::tear_down();
	}

	/**
	 * The shows of a card, by id.
	 *
	 * @param array<string,mixed> $data Card.
	 * @return array<int,array<string,mixed>>
	 */
	private static function by_id( array $data ): array {
		$shows = array();
		foreach ( $data['shows'] as $show ) {
			$shows[ (int) $show['id'] ] = $show;
		}
		return $shows;
	}

	/**
	 * An AI connection that answers from the test, for all newsrooms.
	 *
	 * @param string $name Name, host and model.
	 */
	private function connection( string $name ): Connection {
		return Connections::save(
			new Connection(
				'',
				'openai_compatible',
				ucfirst( $name ),
				true,
				array( 'check', 'group', 'translate', 'categorize' ),
				array(
					'base_url' => "https://$name.example.org/v1",
					'api_key'  => "key-of-$name",
					'model'    => "model-of-$name",
				),
				50
			)
		);
	}

	/**
	 * One way to a video that this website knows and that costs nothing, so that a test without the
	 * administrator's right may choose it.
	 */
	private static function one_way(): string {
		foreach ( array_keys( Renderers::all() ) as $id ) {
			if ( Ways::PAID !== Ways::cost( (string) $id ) ) {
				return (string) $id;
			}
		}
		self::markTestSkipped( 'This website knows no way to a video that costs nothing.' );
	}

	/**
	 * Two ways to a video that this website knows, so that a show and the default can differ.
	 *
	 * @return string[]
	 */
	private static function two_ways(): array {
		$ways = array_keys( Renderers::all() );
		if ( count( $ways ) < 2 ) {
			self::markTestSkipped( 'This website knows fewer than two ways to a video.' );
		}
		return array( (string) $ways[0], (string) $ways[1] );
	}

	public function test_the_card_at_the_production_lists_the_shows_of_its_newsroom_once(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$answer = self::call( 'GET', self::PRODUCER );
		$this->assertSame( 200, $answer->get_status() );

		$shows = self::by_id( $answer->get_data() );
		$this->assertCount( 2, $shows, 'Every show of the newsroom exactly once.' );
		$this->assertArrayHasKey( $this->ids['show'], $shows );
		$this->assertSame( 'Geheim Show', $shows[ $this->ids['show'] ]['title'] );
		$this->assertArrayNotHasKey( $this->ids['other'], $shows, 'A show of another newsroom does not appear.' );
	}

	public function test_the_card_at_the_script_editor_lists_the_shows_with_their_model(): void {
		$connection = $this->connection( 'geheim' );
		$saved      = Writing::save_show(
			$this->ids['show'],
			array(
				'connection' => $connection->id,
				'model'      => 'model-of-geheim',
			),
			true
		);
		$this->assertIsArray( $saved, 'The choice of the show is stored.' );
		Writing::forget();

		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$shows = self::by_id( self::call( 'GET', self::WRITER )->get_data() );

		$this->assertCount( 2, $shows, 'Every show of the newsroom exactly once.' );
		$this->assertSame( 'model-of-geheim', $shows[ $this->ids['show'] ]['chosen']['model'] );
		$this->assertSame( 'model-of-geheim', $shows[ $this->ids['show'] ]['effective']['model'], 'Its own choice applies to this show.' );
		$this->assertSame( array(), $shows[ $this->ids['second'] ]['chosen'], 'The other show has no choice of its own.' );
	}

	public function test_a_show_keeps_its_own_ways_and_the_default_stays_with_the_others(): void {
		[ $own, $default ] = self::two_ways();
		self::login( 'administrator', $this->ids['home'] );
		$saved = self::call( 'POST', '/sendungen/{show}/wege', array( 'ways' => array( $own ) ) );
		$this->assertSame( 200, $saved->get_status() );
		$this->assertSame( array( $own ), $saved->get_data()['chosen'] );

		$changed = self::call( 'POST', self::PRODUCER, array( 'ways' => array( $default ) ) );
		$this->assertSame( 200, $changed->get_status() );
		Ways::forget();

		$shows = self::by_id( self::call( 'GET', self::PRODUCER )->get_data() );
		$this->assertSame( array( $own ), $shows[ $this->ids['show'] ]['chosen'] );
		$this->assertSame( array( $own ), $shows[ $this->ids['show'] ]['effective'], 'The own choice beats a changed default.' );
		$this->assertSame( array(), $shows[ $this->ids['second'] ]['chosen'] );
		$this->assertSame( array( $default ), $shows[ $this->ids['second'] ]['effective'], 'A show without a choice follows the default.' );
	}

	public function test_back_to_the_default_takes_the_own_choice_away_for_that_show_alone(): void {
		[ $own, $other ] = self::two_ways();
		self::login( 'administrator', $this->ids['home'] );
		self::call( 'POST', '/sendungen/{show}/wege', array( 'ways' => array( $own ) ) );
		self::call( 'POST', '/sendungen/{second}/wege', array( 'ways' => array( $other ) ) );

		$taken = self::call( 'POST', '/sendungen/{show}/wege', array( 'ways' => array() ) );
		$this->assertSame( 200, $taken->get_status() );
		$this->assertSame( array(), $taken->get_data()['chosen'] );

		$shows = self::by_id( self::call( 'GET', self::PRODUCER )->get_data() );
		$this->assertSame( array(), $shows[ $this->ids['show'] ]['chosen'] );
		$this->assertSame( array( $other ), $shows[ $this->ids['second'] ]['chosen'], 'The other show keeps its choice.' );
	}

	public function test_only_those_who_manage_shows_change_a_show_but_read_the_default(): void {
		self::login( 'anh_editor', $this->ids['home'] );
		$card  = self::call( 'GET', self::PRODUCER )->get_data();
		$shows = self::by_id( $card );

		$this->assertTrue( $shows[ $this->ids['show'] ]['can']['edit'], 'Those who manage shows change the section of a show.' );
		$this->assertFalse( $card['can']['edit'], 'The default belongs to those who manage staff.' );
		$this->assertSame( 200, self::call( 'POST', '/sendungen/{show}/wege', array( 'ways' => array( self::one_way() ) ) )->get_status() );
		$this->assertSame(
			403,
			self::call( 'POST', self::PRODUCER, array( 'ways' => array( self::one_way() ) ) )->get_status(),
			'A show editor does not set the default.'
		);
	}

	public function test_those_who_manage_staff_change_the_default_and_read_the_shows(): void {
		// One right only: no standard role beside the editor-in-chief may manage staff without the shows too.
		$roles = static function ( array $all ): array {
			$all['staff_keeper'] = array(
				'name'         => 'Staff keeper',
				'capabilities' => array( Capabilities::VIEW, Capabilities::MANAGE_STAFF ),
			);
			return $all;
		};
		add_filter( 'anh_roles', $roles );
		$user = self::login( 'anh_observer', $this->ids['home'] );
		Assignments::set( $user, $this->ids['home'], array( 'staff_keeper' ) );

		$card  = self::call( 'GET', self::PRODUCER )->get_data();
		$shows = self::by_id( $card );
		$this->assertTrue( $card['can']['edit'], 'Those who manage staff change the default.' );
		$this->assertFalse( $shows[ $this->ids['show'] ]['can']['edit'], 'The shows stay with those who manage shows.' );
		$this->assertSame( 200, self::call( 'POST', self::PRODUCER, array( 'ways' => array( self::one_way() ) ) )->get_status() );
		$this->assertSame( 403, self::call( 'POST', '/sendungen/{show}/wege', array( 'ways' => array( self::one_way() ) ) )->get_status() );

		remove_filter( 'anh_roles', $roles );
	}

	public function test_reading_alone_shows_the_choices_without_the_way_to_change_them(): void {
		self::login( 'anh_observer', $this->ids['home'] );
		$card  = self::call( 'GET', self::PRODUCER )->get_data();
		$shows = self::by_id( $card );

		$this->assertFalse( $card['can']['edit'] );
		$this->assertFalse( $shows[ $this->ids['show'] ]['can']['edit'] );
		$this->assertArrayHasKey( 'chosen', $shows[ $this->ids['show'] ] );
		$this->assertSame( 403, self::call( 'POST', '/sendungen/{show}/wege', array( 'ways' => array( self::one_way() ) ) )->get_status() );
	}

	public function test_the_show_names_the_member_where_both_choices_are_set(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$show = self::call( 'GET', '/sendungen/{show}' )->get_data();

		$this->assertSame( $this->ids['producer'], $show['ways_state']['member'], 'The ways are chosen at the producer.' );
		$this->assertSame( $this->ids['writer'], $show['writing']['member'], 'The model is chosen at the script editor.' );
	}

	public function test_without_an_active_producer_the_hint_appears_for_a_show_that_has_a_choice(): void {
		self::login( 'administrator', $this->ids['home'] );
		self::call( 'POST', '/sendungen/{show}/wege', array( 'ways' => array( self::one_way() ) ) );
		Repository::set_active( $this->ids['producer'], false );
		Ways::forget();

		$ways = self::call( 'GET', '/sendungen/{show}/wege' )->get_data();
		$this->assertNotSame( '', $ways['hint'], 'A show with a choice of its own needs the hint too.' );
		$this->assertSame( array(), $ways['effective'], 'Without the role the ways of the website count.' );

		$shows = self::by_id( self::call( 'GET', self::PRODUCER )->get_data() );
		$this->assertNotSame( '', $shows[ $this->ids['show'] ]['hint'] );
		$this->assertSame( '', $shows[ $this->ids['second'] ]['hint'], 'A show without a choice needs no hint.' );
	}

	public function test_without_an_active_script_editor_the_hint_appears_for_a_show_that_has_a_choice(): void {
		$connection = $this->connection( 'geheim' );
		Writing::save_show(
			$this->ids['show'],
			array(
				'connection' => $connection->id,
				'model'      => 'model-of-geheim',
			),
			true
		);
		Repository::set_active( $this->ids['writer'], false );
		Writing::forget();

		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$writing = self::call( 'GET', '/sendungen/{show}/schreiben' )->get_data();
		$this->assertNotSame( '', $writing['hint'] );
		$this->assertSame( array(), $writing['effective'] );

		$shows = self::by_id( self::call( 'GET', self::WRITER )->get_data() );
		$this->assertNotSame( '', $shows[ $this->ids['show'] ]['hint'] );
	}

	/**
	 * A sandbox whose model needs no confirmed price, so that a test may choose one.
	 */
	private static function sandbox(): string {
		return 'sandbox-anthropic';
	}

	public function test_a_newsroom_keeps_a_model_of_its_own_and_a_show_beats_it(): void {
		self::login( 'administrator', $this->ids['home'] );
		$saved = self::call( 'POST', self::MODELS, array( 'models' => array( self::sandbox() => array( 'model' => 'claude-of-newsroom' ) ) ) );
		$this->assertSame( 200, $saved->get_status() );
		$this->assertSame( 'claude-of-newsroom', $saved->get_data()['models'][ self::sandbox() ]['chosen']['model'] );
		$this->assertSame( 'own', $saved->get_data()['models'][ self::sandbox() ]['applies']['from'] );

		$own = self::call( 'POST', self::SHOW_MODELS, array( 'models' => array( self::sandbox() => array( 'model' => 'claude-of-show' ) ) ) );
		$this->assertSame( 200, $own->get_status() );
		$this->assertSame( 'claude-of-show', $own->get_data()['models'][ self::sandbox() ]['applies']['model'] );

		$shows = self::by_id( self::call( 'GET', self::PRODUCER )->get_data() );
		$this->assertSame( 'claude-of-show', $shows[ $this->ids['show'] ]['models'][ self::sandbox() ]['applies']['model'], 'The own model counts for this show.' );
		$this->assertSame( 'newsroom', $shows[ $this->ids['second'] ]['models'][ self::sandbox() ]['applies']['from'], 'The other show follows its newsroom.' );
		$this->assertSame( 'claude-of-newsroom', $shows[ $this->ids['second'] ]['models'][ self::sandbox() ]['applies']['model'] );
	}

	public function test_back_to_the_website_takes_the_model_of_that_show_alone_away(): void {
		self::login( 'administrator', $this->ids['home'] );
		self::call( 'POST', self::SHOW_MODELS, array( 'models' => array( self::sandbox() => array( 'model' => 'claude-of-show' ) ) ) );

		$taken = self::call( 'POST', self::SHOW_MODELS, array( 'models' => array() ) );
		$this->assertSame( 200, $taken->get_status() );
		$this->assertSame( array(), $taken->get_data()['chosen'] );
		$this->assertSame( 'website', $taken->get_data()['models'][ self::sandbox() ]['applies']['from'] );
	}

	public function test_a_model_that_this_way_does_not_know_is_refused(): void {
		self::login( 'administrator', $this->ids['home'] );
		$answer = self::call( 'POST', self::MODELS, array( 'models' => array( 'local' => array( 'model' => 'gpt-of-local' ) ) ) );

		$this->assertSame( 400, $answer->get_status(), 'This server has no model of its own.' );
		$this->assertSame( array(), VideoModels::of_newsroom( $this->ids['home'] ), 'Nothing is stored.' );

		$broken = self::call( 'POST', self::MODELS, array( 'models' => array( self::sandbox() => array( 'model' => '<script>' ) ) ) );
		$this->assertSame( 400, $broken->get_status() );
	}

	public function test_a_way_that_does_not_exist_is_refused(): void {
		self::login( 'administrator', $this->ids['home'] );
		$answer = self::call( 'POST', self::MODELS, array( 'models' => array( 'erfunden' => array( 'model' => 'claude-x' ) ) ) );

		$this->assertSame( 400, $answer->get_status() );
	}

	public function test_the_models_of_a_show_need_the_right_to_manage_shows(): void {
		self::login( 'anh_script_editor', $this->ids['home'] );
		$answer = self::call( 'POST', self::SHOW_MODELS, array( 'models' => array( self::sandbox() => array( 'model' => 'claude-of-show' ) ) ) );

		$this->assertSame( 403, $answer->get_status() );
		$this->assertSame( array(), VideoModels::of_show( $this->ids['show'] ) );
	}
}
