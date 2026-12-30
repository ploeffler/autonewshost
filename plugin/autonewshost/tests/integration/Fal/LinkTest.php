<?php
/**
 * "Choose from fal" starts with the newsroom, and a chosen character is linked instead of made again.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\Importer;
use Autonewshost\Fal\Shelf\Queue;
use Autonewshost\Maintenance\Module as Maintenance;
use Autonewshost\Newsroom\Repository;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once __DIR__ . '/ShelfAnswers.php';

class LinkTest extends RestCase {

	use ShelfAnswers;

	public function set_up(): void {
		parent::set_up();
		self::login( 'administrator' );
		foreach ( array( 'char-1', 'char-2' ) as $id ) {
			$this->people[ $id ] = array(
				'id'               => $id,
				'type'             => 'character',
				'name'             => 'Geheim Presenter',
				'description'      => 'Grey hair',
				'reference_images' => array( "https://v3.fal.media/files/$id-a.png", "https://v3.fal.media/files/$id-b.png" ),
			);
		}
		$this->rooms['room-x'] = array(
			'id'   => 'room-x',
			'type' => 'manual',
			'name' => 'Geheim Newsroom',
		);
	}

	/**
	 * Nothing is ever deleted and no model is started.
	 */
	public function tear_down(): void {
		foreach ( $this->sent as $request ) {
			$this->assertNotSame( 'DELETE', $request['method'] );
			$this->assertStringNotContainsString( 'fal.run', $request['url'] );
		}
		parent::tear_down();
	}

	private function get( string $path ): array {
		$response = $this->call( 'GET', $path );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	private function link( string $character, array $input = array(), int $status = 200 ): array {
		$response = $this->call(
			'POST',
			"/fal/figuren/$character",
			$input + array(
				'member'    => $this->ids['member'],
				'images'    => array(),
				'confirmed' => true,
			)
		);
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	private function say_invented(): void {
		$this->assertSame( 200, $this->call( 'POST', '/redaktion/mitarbeiter/{member}/herkunft', array( 'kind' => 'invented' ) )->get_status() );
	}

	private function give_picture(): int {
		$file = get_temp_dir() . 'link-own.png';
		imagepng( imagecreatetruecolor( 41, 31 ), $file );
		$id = self::factory()->attachment->create_upload_object( $file );
		$this->assertSame(
			200,
			$this->call(
				'POST',
				'/redaktion/mitarbeiter/{member}',
				array(
					'images'     => array( $id ),
					'appearance' => 'Grey hair',
				)
			)->get_status()
		);
		return $id;
	}

	private function shelf(): ?array {
		return $this->get( '/redaktion/mitarbeiter/{member}' )['shelf'];
	}

	/**
	 * The character a person is linked with, as the area shows it.
	 */
	private function entry(): string {
		return array_column( $this->get( '/fal' )['people'], 'entry', 'id' )[ $this->ids['member'] ];
	}

	private function characters( string $newsroom = 'home' ): array {
		return array_column( $this->get( "/fal/redaktionen/{{$newsroom}}/figuren" )['items'], 'id' );
	}

	public function test_linking_and_saving_again_make_no_second_entry(): void {
		$this->give_picture();
		$this->say_invented();
		$this->connect_shelf();
		$this->link( 'char-1' );
		$this->assertSame( 'char-1', $this->entry() );
		$this->transfer();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		for ( $i = 0; $i < 2; $i++ ) {
			$this->call( 'POST', '/redaktion/mitarbeiter/{member}', array( 'appearance' => "Long hair $i" ) );
			$this->transfer();
		}
		$this->link( 'char-1' );
		do_action( Maintenance::HOOK );
		$this->transfer();
		$this->assertSame( array( 'char-1', 'char-2' ), array_keys( $this->people ) );
		$this->assertSame( array(), preg_grep( '#POST /v1/assets/characters#', $this->sent() ) );
		$this->assertSame( 'Long hair 1', $this->people['char-1']['description'] );
		$this->assertCount( 3, $this->people['char-1']['reference_images'], 'The picture of the person was added.' );
		$this->assertSame( 'Grey hair', $this->people['char-2']['description'] );
		$this->assertSame( 'stored', $this->shelf()['state'] );
	}

	public function test_a_new_person_is_linked_at_once(): void {
		$this->connect_shelf();
		$this->ids['member'] = $this->link(
			'char-1',
			array(
				'member'      => 0,
				'newsroom_id' => $this->ids['home'],
				'name'        => 'Geheim Presenter',
				'appearance'  => 'Grey hair',
				'images'      => array( 'https://v3.fal.media/files/char-1-a.png' ),
			)
		)['member'];
		$this->assertSame( 'char-1', $this->entry() );
		$this->transfer();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertCount( 2, $this->people );
	}

	public function test_another_entry_is_only_left_on_request_and_stays_at_fal(): void {
		$this->give_picture();
		$this->say_invented();
		$this->connect_shelf();
		$this->transfer();
		$this->assertSame( 'char-new-3', $this->entry() );
		$before     = $this->people;
		$this->sent = array();

		$answer = $this->link( 'char-1', array(), 400 );
		$this->assertStringContainsString( 'another entry', $answer['message'] );
		$this->assertSame( 'char-new-3', $this->entry() );

		$image = array( 'https://v3.fal.media/files/char-1-a.png' );
		$this->link(
			'char-1',
			array(
				'entry'  => 'keep',
				'images' => $image,
			)
		);
		$this->assertSame( 'char-new-3', $this->entry() );
		$this->assertCount( 2, Repository::member( $this->ids['member'] )->images );
		$this->transfer();
		$this->assertCount( 2, $this->people['char-new-3']['reference_images'] );
		$this->assertSame( $before['char-1'], $this->people['char-1'] );

		$before     = $this->people;
		$this->sent = array();
		$this->link( 'char-2', array( 'entry' => 'switch' ) );
		$this->assertSame( 'char-2', $this->entry() );
		$this->transfer();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertSame( array( $before['char-new-3'], $before['char-1'] ), array( $this->people['char-new-3'], $this->people['char-1'] ) );
		$this->assertSame( array( 'PATCH /v1/assets/characters/char-2' ), array_values( preg_grep( '#characters#', $this->sent() ) ) );
		$this->assertCount( 3, $this->people );
	}

	public function test_keeping_an_entry_that_was_only_taken_over_yet(): void {
		$this->connect_shelf( 'off' );
		$this->link( 'char-1' );
		$this->connect_shelf();
		$this->assertSame( 'char-1', $this->entry() );
		$this->link( 'char-2', array( 'entry' => 'keep' ) );
		$this->transfer();
		$this->assertSame( 'char-1', $this->entry() );
	}

	public function test_an_entry_deleted_at_fal_is_replaced_without_a_question(): void {
		$this->give_picture();
		$this->say_invented();
		$this->connect_shelf();
		$this->transfer();
		unset( $this->people['char-new-3'] );
		do_action( Maintenance::HOOK );
		$this->transfer();
		$this->assertSame( 'gone', $this->shelf()['state'] );
		$this->assertSame( '', $this->entry() );
		$this->link( 'char-1' );
		$this->transfer();
		$this->assertSame( array( 'char-1', 'stored' ), array( $this->entry(), $this->shelf()['state'] ) );
	}

	public function test_nothing_is_linked_while_a_transfer_runs_or_its_outcome_is_unclear(): void {
		$this->give_picture();
		$this->say_invented();
		$this->connect_shelf();
		$this->assertTrue( Queue::lock() );
		$this->assertStringContainsString( 'running', $this->link( 'char-1', array(), 400 )['message'] );
		Queue::unlock();
		$this->trouble = array( 'POST assets/characters' => 'lost' );
		$this->transfer();
		$this->trouble = array();
		$this->assertStringContainsString( 'unclear', $this->link( 'char-1', array(), 400 )['message'] );
		$this->assertTrue( Queue::lock(), 'The lock is given back after a refusal.' );
		Queue::unlock();
	}

	public function test_pictures_that_went_to_fal_from_here_are_not_loaded_again(): void {
		$own = $this->give_picture();
		$this->say_invented();
		$this->connect_shelf();
		$this->transfer();
		$url = $this->people['char-new-3']['reference_images'][0];
		$this->link( 'char-new-3', array( 'images' => array( $url ) ) );
		$this->assertSame( array( $own ), Repository::member( $this->ids['member'] )->images );
		$this->assertCount( 0, Importer::recent() );
		$this->assertSame( array(), $this->get( '/fal/figuren/char-new-3?fresh=1' )['members'][0]['changes']['new'] );
	}

	public function test_characters_and_collection_of_the_newsroom_come_first(): void {
		$this->connect_shelf();
		$this->assertTrue( $this->get( '/fal' )['shelf'] );
		$this->assertSame( array(), $this->characters() );
		$this->assertSame(
			array(
				'collection' => null,
				'gone'       => false,
			),
			$this->get( '/fal/redaktionen/{home}/sammlung' )
		);
		$this->link( 'char-2' );
		$this->transfer();
		$this->assertSame( array( 'char-2' ), $this->characters() );
		$this->assertSame( array(), $this->characters( 'general' ) );
		$this->assertCount( 2, $this->get( '/fal/figuren?fresh=1' )['items'], 'All others are still there.' );

		// The own collection, not the one of the same name.
		$found = $this->get( '/fal/redaktionen/{home}/sammlung' );
		$this->assertSame( 'Geheim Newsroom', $found['collection']['name'] );
		$this->assertNotSame( 'room-x', $found['collection']['id'] );
		$this->assertFalse( $found['gone'] );

		unset( $this->rooms[ $found['collection']['id'] ] );
		for ( $i = 0; $i < 2; $i++ ) { // Before and after the profile of the newsroom knows it.
			$this->assertSame(
				array(
					'collection' => null,
					'gone'       => true,
				),
				$this->get( '/fal/redaktionen/{home}/sammlung' )
			);
			$this->transfer();
			$this->assertSame( 'gone', $this->get( '/redaktion/{home}' )['shelf']['collection']['state'] );
		}
		$this->assertContains( 'room-x', array_column( $this->get( '/fal/sammlungen?fresh=1' )['items'], 'id' ) );
		$this->assertSame( 404, $this->call( 'GET', '/fal/redaktionen/999999/sammlung' )->get_status() );
		$this->assertSame( 404, $this->call( 'GET', '/fal/redaktionen/999999/figuren' )->get_status() );
	}

	public function test_a_linked_character_deleted_at_fal_is_left_out(): void {
		$this->connect_shelf();
		$this->link( 'char-2' );
		unset( $this->people['char-2'] );
		$this->assertSame( array(), $this->characters() );
	}

	public function test_an_error_of_fal_is_no_missing_collection(): void {
		$this->connect_shelf();
		$this->transfer();
		$this->trouble = array( 'GET assets/collections' => 500 ); // The list and the single one.
		$response      = $this->call( 'GET', '/fal/redaktionen/{home}/sammlung' );
		$this->assertSame( 503, $response->get_status() );
		$this->assertStringNotContainsString( 'shelf-secret', (string) wp_json_encode( $response->get_data() ) );
	}

	public function test_without_the_switch_a_character_is_only_taken_over(): void {
		$this->connect_shelf( 'off' );
		$this->link( 'char-1' );
		$this->link( 'char-2' ); // No question.
		$this->transfer();
		$this->assertSame( array(), $this->sent() );
		$this->assertFalse( $this->get( '/fal' )['shelf'] );
		$this->assertSame( '', $this->entry() );
		$this->assertNull( $this->shelf() );
		$this->assertSame( '', get_post_meta( $this->ids['member'], '_anh_fal_shelf', true ) );
		$this->assertSame( array(), $this->characters() );
		$this->assertFalse( $this->get( '/fal/redaktionen/{home}/sammlung' )['gone'] );
	}

	public function test_only_administrators_may_look_and_link(): void {
		$this->connect_shelf();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->sent = array();
		foreach ( array( 'figuren', 'sammlung' ) as $what ) {
			$this->assertSame( 403, $this->call( 'GET', "/fal/redaktionen/{home}/$what" )->get_status() );
		}
		$this->link( 'char-1', array(), 403 );
		$this->assertSame( array(), $this->sent );
	}
}
