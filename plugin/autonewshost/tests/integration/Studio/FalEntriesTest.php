<?php
/**
 * Entries of a studio in the fal library.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Studio\Repository;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once dirname( __DIR__ ) . '/Fal/FalAnswers.php';
require_once dirname( __DIR__ ) . '/Fal/RelayAnswers.php';

class FalEntriesTest extends RestCase {

	use FalAnswers;
	use RelayAnswers;

	private Connection $connection;

	public function set_up(): void {
		parent::set_up();
		$this->connection = $this->connect_fal();
		$this->studio_library( $this->ids['studio'] );
		$this->calls    = array();
		$this->requests = array();
		self::login( 'anh_producer', $this->ids['home'] );
	}

	/**
	 * Everything this feature may ever do at fal.
	 */
	public function tear_down(): void {
		$this->assertSame( array(), array_values( array_diff( $this->calls, array( 'library_search list_entities', 'library_search get_entity', 'library_create create_entity', 'library_update update_entity' ) ) ) );
		$this->assertSame( array(), $this->orders );
		parent::tear_down();
	}

	private function check(): array {
		$response = $this->call( 'POST', '/fal/bibliothek/{studio}' );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	/**
	 * Clicks a button and returns the message of the error, empty on success.
	 */
	private function put( string $key, string $action, int $status = 200 ): string {
		$response = $this->call( 'POST', "/fal/bibliothek/{studio}/$key", array( 'action' => $action ) );
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return 200 === $status ? '' : $response->get_data()['message'];
	}

	/**
	 * States by key as the page shows them.
	 *
	 * @return array<string,string>
	 */
	private function states(): array {
		return array_column( $this->call( 'GET', '/sendungen/studios/{studio}/szenen' )->get_data()['library']['entries'], 'state', 'key' );
	}

	private function change( array $fields ): void {
		$this->assertSame( 200, $this->call( 'POST', '/sendungen/studios/{studio}', $fields )->get_status() );
	}

	private function new_picture( string $scene ): int {
		$id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/test-image.jpg' );
		$this->change(
			array(
				'scenes' => array(
					$scene => array(
						'id'     => $id,
						'source' => 'own photo',
						'rights' => 'all rights',
					),
				),
			)
		);
		return $id;
	}

	private function stored( string $key ): array {
		return (array) ( get_post_meta( $this->ids['studio'], '_anh_studio_fal_' . $key, true )[ $this->connection->id ] ?? array() );
	}

	/**
	 * As if the unclear request was long ago.
	 */
	private function wait( string $key ): void {
		update_post_meta( $this->ids['studio'], '_anh_studio_fal_' . $key, array( $this->connection->id => array( 'at' => time() - 1000 ) + $this->stored( $key ) ) );
	}

	public function test_room_and_scene_become_entries(): void {
		$this->change( array( 'environment' => 'Glass wall' ) );
		$data = $this->check();
		$this->assertSame(
			array(
				'ok'      => true,
				'account' => 'Beispiel Studio (Test)',
				'error'   => '',
			),
			$data['check']
		);
		$this->assertSame( array( 'environment', 'desk' ), array_column( $data['entries'], 'key' ) );
		$this->assertSame( array(), $this->writes, 'The check only reads.' );

		$this->put( 'environment', 'create' );
		$this->put( 'desk', 'create' );
		$this->assertSame(
			array(
				'environment' => 'current',
				'desk'        => 'current',
			),
			$this->states()
		);
		list( $room, $desk ) = $this->writes;
		$this->assertSame( array( 'environment', 'Blue studio', 'Glass wall' ), array( $room['type'], $room['name'], $room['description'] ) );
		$this->assertSame( array( 'scene', 'Blue studio – Desk' ), array( $desk['type'], $desk['name'] ) );
		$this->assertStringContainsString( 'news desk', $desk['description'] );
		$this->assertSame( array( 'https://v3b.fal.media/files/up1.jpg' ), $desk['referenceImages'], 'The picture of the room is not sent twice.' );
		$this->assertNotSame( $room['metadata'], $desk['metadata'] );
		$this->assertSame( array( 'image/jpeg', file_get_contents( DIR_TESTDATA . '/images/canola.jpg' ) ), $this->uploads['https://v3b.fal.media/files/up1.jpg'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$this->assertSame( '{"expiration_duration_seconds":null}', $this->places[0]['X-Fal-Object-Lifecycle-Preference'] );
	}

	public function test_a_second_click_makes_no_second_entry(): void {
		$this->put( 'desk', 'create' );
		$this->assertStringContainsString( 'has changed in the meantime', $this->put( 'desk', 'create', 400 ) );
		$this->assertCount( 1, $this->entries );
	}

	public function test_while_a_request_runs_a_second_one_is_refused(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		WP_Upgrader::create_lock( 'anh_studio_fal_' . $this->ids['studio'], 600 );
		$this->assertStringContainsString( 'still running', $this->put( 'desk', 'create', 503 ) );
		$this->assertSame( array(), $this->writes );
	}

	public function test_after_a_lost_answer_the_entry_is_found_and_not_made_again(): void {
		$this->trouble = array( 'create_entity' => 'lost' );
		$this->assertStringContainsString( 'unclear', $this->put( 'desk', 'create', 503 ) );
		$this->trouble = array();
		$this->assertSame( 'unclear', $this->states()['desk'] );
		$this->put( 'desk', 'create', 400 );
		$this->assertCount( 1, $this->entries );
		$this->check();
		$this->assertSame( 'current', $this->states()['desk'] );
		$this->change( array( 'style_text' => 'Calm' ) );
		$this->put( 'desk', 'update' );
		$this->assertCount( 1, $this->entries );
	}

	/**
	 * Answers after which nobody knows what fal has done.
	 *
	 * @return array<string,array{0:int|string}>
	 */
	public static function unclear(): array {
		return array(
			'no answer'     => array( 'never' ),
			'server error'  => array( 502 ),
			'error of tool' => array( 'tool 500' ),
			'without code'  => array( 'tool 0' ),
		);
	}

	/**
	 * @dataProvider unclear
	 * @param int|string $trouble Trouble.
	 */
	public function test_an_entry_that_never_arrived_can_be_made_later( $trouble ): void {
		$this->trouble = array( 'create_entity' => $trouble );
		$this->put( 'desk', 'create', 503 );
		$this->trouble = array();
		$this->check();
		$this->assertSame( 'unclear', $this->states()['desk'], 'It may still arrive.' );
		$this->wait( 'desk' );
		$this->trouble = array( 'list_entities' => 500 );
		$this->assertFalse( $this->check()['check']['ok'] );
		$this->assertSame( 'unclear', $this->states()['desk'], 'Nothing is known without the list.' );
		$this->trouble = array();
		$this->check();
		$this->assertSame( 'none', $this->states()['desk'] );
		$this->put( 'desk', 'create' );
		$this->assertCount( 1, $this->entries );
		$this->assertCount( 1, $this->uploads, 'The picture is not sent twice.' );
	}

	public function test_a_refusal_and_a_failed_upload_leave_everything_as_it_was(): void {
		$before = Repository::get( $this->ids['studio'] );
		foreach ( array(
			array( 'place' => 403 ),
			array( 'upload' => 500 ),
			array( 'create_entity' => 'tool 422' ),
			array( 'create_entity' => 'tool 403' ),
			array( 'create_entity' => 429 ),
		) as $trouble ) {
			$this->trouble = $trouble;
			$message       = $this->put( 'desk', 'create', 503 );
			$this->assertStringNotContainsString( 'geheim', $message );
			$this->assertSame( 'none', $this->states()['desk'], (string) wp_json_encode( $trouble ) );
		}
		$this->trouble = array();
		$this->assertSame( array(), $this->entries );
		$this->assertSame( $before, Repository::get( $this->ids['studio'] ) );
		$this->put( 'desk', 'create' );
	}

	public function test_a_half_finished_round_has_the_right_state_for_each_scene(): void {
		$this->put( 'environment', 'create' );
		$this->trouble = array( 'create_entity' => 'tool 422' );
		$this->put( 'desk', 'create', 503 );
		$this->assertSame(
			array(
				'environment' => 'current',
				'desk'        => 'none',
			),
			$this->states()
		);
	}

	public function test_an_update_sends_only_what_has_changed_and_keeps_pictures_added_at_fal(): void {
		$this->put( 'desk', 'create' );
		$this->entries['ent1']['references'][] = array(
			'assetRecordId' => 'rec-added',
			'url'           => 'https://v3b.fal.media/files/added.jpg',
		);
		$this->put( 'desk', 'update' );
		$this->assertArrayNotHasKey( 'referenceImages', $this->writes[1] );

		$this->change( array( 'title' => 'Green studio' ) );
		$this->assertSame( 'outdated', $this->states()['desk'] );
		$this->put( 'desk', 'update' );
		$this->assertSame( 'Green studio – Desk', $this->entries['ent1']['name'] );

		$this->new_picture( 'desk' );
		$this->assertSame( 'outdated', $this->states()['desk'] );
		$this->trouble = array( 'update_entity' => 'lost' );
		$this->put( 'desk', 'update', 503 );
		$this->assertSame( 'outdated', $this->states()['desk'] );
		$this->trouble = array();
		$this->put( 'desk', 'update' );
		$this->assertSame( array( 'rec-up2', 'rec-added' ), array_column( $this->entries['ent1']['references'], 'assetRecordId' ) );
		$this->assertSame( 'current', $this->states()['desk'] );
		$this->assertCount( 1, $this->entries );
		$this->assertCount( 2, $this->uploads );
	}

	public function test_entries_of_others_are_never_changed(): void {
		$foreign       = self::fal_entry(
			'other',
			array(
				'type'            => 'scene',
				'name'            => 'Blue studio – Desk',
				'referenceImages' => array( 'rec-1' ),
			)
		);
		$this->entries = array( 'other' => $foreign );
		$this->put( 'desk', 'create' );
		$this->assertCount( 2, $this->entries );

		$this->entries['ent2']['metadata'] = null;
		$this->assertStringContainsString( 'no longer carries the mark', $this->put( 'desk', 'update', 503 ) );
		$this->assertSame( 'foreign', $this->states()['desk'] );
		$this->assertCount( 1, $this->writes );
		$this->put( 'desk', 'create' );
		$this->assertSame( array( 'other', 'ent2', 'ent3' ), array_keys( $this->entries ) );
		$this->assertSame( $foreign, $this->entries['other'] );
	}

	public function test_a_deleted_entry_can_be_made_again(): void {
		$this->put( 'desk', 'create' );
		$this->put( 'environment', 'create' );
		$this->entries = array();
		$this->assertStringContainsString( 'no longer in this fal account', $this->put( 'desk', 'update', 503 ) );
		$this->check();
		$this->assertSame(
			array(
				'environment' => 'gone',
				'desk'        => 'gone',
			),
			$this->states()
		);
		$this->put( 'desk', 'create' );
		$this->assertCount( 1, $this->entries );
	}

	public function test_an_entry_stays_when_its_picture_is_removed(): void {
		$this->put( 'desk', 'create' );
		$this->change( array( 'scenes' => array( 'desk' => array( 'id' => 0 ) ) ) );
		$this->assertSame( array( 'desk' => 'kept' ), $this->states() );
		$this->put( 'desk', 'update', 400 );
		Repository::trash( $this->ids['studio'] );
		$this->assertCount( 1, $this->entries );
	}

	public function test_all_pages_of_the_library_are_read(): void {
		$this->put( 'desk', 'create' );
		$own           = $this->entries['ent1'];
		$this->entries = array();
		for ( $i = 0; $i < 150; $i++ ) {
			$this->entries[ "x$i" ] = self::fal_entry( "x$i", array( 'type' => 'scene' ) );
		}
		$this->entries['ent1'] = $own;
		$this->plain           = true;
		$this->check();
		$this->assertSame( 'current', $this->states()['desk'] );
	}

	public function test_a_changed_or_missing_tool_stops_everything(): void {
		$tools   = $this->tools;
		$changes = array(
			'missing'   => static function ( array $tools ): array {
				unset( $tools[3] );
				return $tools;
			},
			'field'     => static function ( array $tools ): array {
				unset( $tools[2]['inputSchema']['properties']['request']['anyOf'][1]['properties']['metadata'] );
				return $tools;
			},
			'required'  => static function ( array $tools ): array {
				$tools[2]['inputSchema']['properties']['request']['anyOf'][1]['required'][] = 'license';
				return $tools;
			},
			'type'      => static function ( array $tools ): array {
				$tools[2]['inputSchema']['properties']['request']['anyOf'][1]['properties']['type']['enum'] = array( 'character' );
				return $tools;
			},
			'operation' => static function ( array $tools ): array {
				$tools[1]['inputSchema']['properties']['request']['anyOf'][2]['properties']['operation']['const'] = 'read_entity';
				return $tools;
			},
		);
		foreach ( $changes as $name => $change ) {
			$this->tools = $tools;
			$this->check();
			$this->tools = array_values( $change( $tools ) );
			$this->assertStringContainsString( 'changed or removed', $this->put( 'desk', 'create', 503 ), $name );
			$this->assertFalse( $this->check()['check']['ok'] );
			$this->assertStringContainsString( 'Check the connection', $this->put( 'desk', 'create', 400 ) );
		}
		$this->assertSame( array(), $this->uploads );
		$this->assertSame( array(), $this->writes );
	}

	public function test_a_refused_key_is_explained_and_never_shown(): void {
		$this->trouble = array( 'list_entities' => 'tool 401' );
		$data          = $this->check();
		$this->assertFalse( $data['check']['ok'] );
		$this->assertStringContainsString( 'refuses access to its library', $data['check']['error'] );
		$this->trouble = array( 'initialize' => 401 );
		$this->assertStringContainsString( 'HTTP 401', $this->check()['check']['error'] );
		$this->assertStringNotContainsString( 'fal-secret', (string) wp_json_encode( $this->check() ) );
	}

	public function test_another_key_needs_a_new_check(): void {
		Connections::save( new Connection( $this->connection->id, 'fal', 'fal.ai', true, array( 'image' ), array( 'key' => 'fal-secret-999:abcdef' ) ) );
		$this->assertStringContainsString( 'Check the connection', $this->put( 'desk', 'create', 400 ) );
		$this->assertSame( array(), $this->calls );
	}

	public function test_nothing_secret_is_stored_or_logged(): void {
		global $wpdb;
		$this->put( 'desk', 'create' );
		$this->assertStringNotContainsString( 'fal.media', (string) wp_json_encode( $this->stored( 'desk' ) ) );
		$log = (string) wp_json_encode( $wpdb->get_results( 'SELECT * FROM ' . Autonewshost\Data\Schema::table( 'log' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->assertStringContainsString( 'fal_entry_created', $log );
		foreach ( array( 'fal.media', 'github|', 'Beispiel Studio', 'ent1' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $log );
		}
	}

	public function test_without_fal_or_the_right_nothing_is_shown_or_done(): void {
		self::login( 'anh_producer', $this->ids['general'] );
		$this->assertNull( $this->call( 'GET', '/sendungen/studios/{studio}/szenen' )->get_data()['library'] );
		$this->put( 'desk', 'create', 403 );
		self::login( 'anh_producer', $this->ids['home'] );
		$this->put( 'kitchen', 'create', 400 );
		$this->put( 'talk', 'create', 400 );
		$this->assertSame( 404, $this->call( 'POST', '/fal/bibliothek/999999' )->get_status() );
		Connections::save( new Connection( $this->connection->id, 'fal', 'fal.ai', false, array( 'image' ), array( 'key' => 'fal-secret-123:abcdef' ) ) );
		$this->assertNull( $this->call( 'GET', '/sendungen/studios/{studio}/szenen' )->get_data()['library'] );
		$this->assertStringContainsString( 'no fal connection', $this->put( 'desk', 'create', 400 ) );
		$this->assertSame( array(), $this->calls );
	}
}
