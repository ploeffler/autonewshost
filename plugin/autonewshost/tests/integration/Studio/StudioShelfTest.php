<?php
/**
 * Studios and their scenes kept at fal without a click.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\StudioActions;
use Autonewshost\Fal\Importer;
use Autonewshost\Fal\Shelf\Queue;
use Autonewshost\Maintenance\Module as Maintenance;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Mirror\Vault;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Studio\Repository;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once dirname( __DIR__ ) . '/Fal/FalAnswers.php';
require_once dirname( __DIR__ ) . '/Fal/RelayAnswers.php';
require_once dirname( __DIR__ ) . '/Fal/ShelfAnswers.php';

class StudioShelfTest extends RestCase {

	use FalAnswers;
	use RelayAnswers;
	use ShelfAnswers;

	private int $picture;

	public function set_up(): void {
		parent::set_up();
		self::login( 'administrator' );
		$this->tools = self::relay_tools();
		add_filter( 'pre_http_request', array( $this, 'answer' ), 50, 3 );
		$this->picture = $this->set_picture( 'desk', 'canola.jpg' );
	}

	/**
	 * Nothing is deleted, no model is started, and nothing secret is stored or shown.
	 */
	public function tear_down(): void {
		global $wpdb;
		$this->assertSame( array(), array_values( array_diff( $this->calls, array( 'library_search list_entities', 'library_search get_entity', 'library_create create_entity', 'library_update update_entity' ) ) ) );
		foreach ( $this->sent as $request ) {
			$this->assertNotSame( 'DELETE', $request['method'] );
			$this->assertStringNotContainsString( 'fal.run', $request['url'] );
		}
		$stored  = (string) wp_json_encode( $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE '\_anh\_studio\_fal%' OR meta_key LIKE '\_anh\_fal\_shelf%'" ) );
		$stored .= wp_json_encode( $wpdb->get_results( 'SELECT * FROM ' . Autonewshost\Data\Schema::table( 'log' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$stored .= wp_json_encode( $this->page() );
		foreach ( array( 'fal.media', 'fal-secret', 'github|' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $stored );
		}
		parent::tear_down();
	}

	/**
	 * Filter `pre_http_request`: the library of entries, else the rest of the account.
	 *
	 * @param mixed               $response Answer so far.
	 * @param array<string,mixed> $args     Request.
	 * @param string              $url      Address.
	 * @return mixed
	 */
	public function answer( $response, $args, $url ) {
		$operation = json_decode( is_string( $args['body'] ) ? $args['body'] : '', true )['params']['arguments']['request']['operation'] ?? '';
		// Collections and their pictures belong to the rest of the account.
		$rest = in_array( $operation, array( 'list_collections', 'create_collection', 'update_collection', 'save_asset', 'set_collection_asset' ), true );
		if ( 'mcp.fal.ai' === wp_parse_url( $url, PHP_URL_HOST ) && ! $rest ) {
			return $this->answer_relay( $response, $args, $url );
		}
		$trouble       = $this->trouble;
		$this->trouble = array_filter( $trouble, static fn( string $where ): bool => str_contains( $where, ' ' ), ARRAY_FILTER_USE_KEY );
		$answer        = $this->answer_shelf( $response, $args, $url );
		$this->trouble = $trouble;
		return $answer;
	}

	private function connect( string $value = 'on', string $id = 'fal-7' ): void {
		Connections::save(
			new Connection(
				$id,
				'fal',
				'fal.ai',
				true,
				array(),
				array(
					'key'   => 'fal-secret-123:abcdef',
					'shelf' => $value,
				)
			)
		);
	}

	private function keep(): void {
		$this->connect();
		$this->transfer();
	}

	private function change( array $fields ): void {
		$response = $this->call( 'POST', '/sendungen/studios/{studio}', $fields );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
	}

	private function set_picture( string $scene, string $file ): int {
		$id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/' . $file );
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

	private function page(): array {
		return (array) $this->call( 'GET', '/sendungen/studios/{studio}/szenen' )->get_data();
	}

	private function shelf(): ?array {
		return $this->page()['shelf'];
	}

	/**
	 * States by key.
	 *
	 * @return array<string,string>
	 */
	private function states(): array {
		return array_column( $this->shelf()['entries'], 'state', 'key' );
	}

	private function entry( string $key ): array {
		return array_column( $this->shelf()['entries'], null, 'key' )[ $key ];
	}

	/**
	 * The entry at fal of a kind; there must be exactly one.
	 */
	private function at_fal( string $type ): array {
		$found = array_filter( $this->entries, static fn( array $entry ): bool => $type === $entry['type'] );
		$this->assertCount( 1, $found );
		return reset( $found );
	}

	private function decide( string $key, string $action, array $more = array(), int $status = 200 ): void {
		$body     = $more + array(
			'action'  => $action,
			'version' => $this->entry( $key )['theirs']['version'] ?? '',
		);
		$response = $this->call( 'POST', "/sendungen/studios/{studio}/ablage/$key", $body );
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
	}

	private function compare(): void {
		$this->assertSame( 200, $this->call( 'POST', '/sendungen/studios/{studio}/ablage' )->get_status() );
		$this->transfer();
	}

	/**
	 * As if the last attempt was long ago.
	 */
	private function later(): void {
		$id = $this->ids['studio'];
		foreach ( array( 'environment', 'desk' ) as $key ) {
			$rows = get_post_meta( $id, '_anh_studio_fal_' . $key, true );
			if ( isset( $rows['fal-7'] ) ) {
				$rows['fal-7']['at'] -= 1000;
				update_post_meta( $id, '_anh_studio_fal_' . $key, $rows );
			}
		}
		if ( get_post_meta( $id, '_anh_fal_shelf_due', true ) ) {
			update_post_meta( $id, '_anh_fal_shelf_due', ( time() - 1 ) . '-later' );
		}
		wp_clear_scheduled_hook( Queue::HOOK );
		wp_schedule_single_event( time() - 1, Queue::HOOK );
		$this->transfer();
	}

	private function uploads(): int {
		return count( preg_grep( '#^POST /storage/upload#', $this->sent() ) );
	}

	/**
	 * Collection of a newsroom.
	 */
	private function room( string $newsroom ): string {
		return get_post_meta( $this->ids[ $newsroom ], '_anh_fal_shelf', true )['fal-7']['id'];
	}

	public function test_without_the_switch_nothing_leaves_the_site(): void {
		$this->connect( 'off' );
		$this->change( array( 'title' => 'Green studio' ) );
		$this->transfer();
		do_action( Maintenance::HOOK );
		do_action( Queue::HOOK );
		$this->assertSame( array( array(), array() ), array( $this->sent, $this->calls ) );
		$this->assertNull( $this->shelf() );
		$this->assertSame( array( 'environment', 'desk' ), array_column( $this->page()['library']['entries'], 'key' ) );
		$this->assertSame( 400, $this->call( 'POST', '/sendungen/studios/{studio}/ablage' )->get_status() );
	}

	public function test_switching_on_and_saving_keep_one_entry_each_without_a_click(): void {
		$this->keep();
		$this->assertSame(
			array(
				'environment' => 'stored',
				'desk'        => 'stored',
			),
			$this->states()
		);
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertNull( $this->page()['library'] );
		$this->assertSame( 'Blue studio – Desk', $this->at_fal( 'scene' )['name'] );
		$this->assertSame( 1, $this->uploads(), 'Room, scene and collection share one upload.' );
		$this->assertCount( 1, $this->placed[ $this->room( 'home' ) ] );

		$this->calls = array();
		$this->change( array( 'title' => 'Green studio' ) );
		$this->assertSame( array(), $this->calls, 'Saving never waits for fal.' );
		$this->assertSame( 'pending', $this->states()['desk'] );
		$this->transfer();
		for ( $i = 0; $i < 3; $i++ ) {
			$this->change( array( 'title' => 'Green studio' ) );
			$this->compare();
		}
		$this->assertSame( array( 'Green studio', 'Green studio – Desk' ), array( $this->at_fal( 'environment' )['name'], $this->at_fal( 'scene' )['name'] ) );
		$this->assertCount( 4, $this->writes, 'Two made, two renamed.' );

		$this->set_picture( 'talk', 'test-image.jpg' );
		$this->transfer();
		$this->assertCount( 3, $this->entries );
		$this->assertSame( 'stored', $this->states()['talk'] );
		$this->assertCount( 2, $this->placed[ $this->room( 'home' ) ] );
	}

	public function test_the_pictures_are_in_the_collection_of_every_newsroom_with_the_studio(): void {
		$this->keep();
		$this->assertArrayNotHasKey( $this->room( 'general' ), $this->placed );
		StudioActions::assign( Actor::real( get_current_user_id() ), $this->ids['other'], $this->ids['studio'] );
		$this->transfer();
		$this->assertCount( 1, $this->placed[ $this->room( 'general' ) ] );
		$this->assertSame( 1, $this->uploads() );
		$this->calls = array();
		update_post_meta( $this->ids['other'], '_anh_show', array( 'length' => 90 ) + get_post_meta( $this->ids['other'], '_anh_show', true ) );
		$this->transfer();
		$this->assertSame( array(), $this->calls, 'Other changes to the show do not matter.' );
	}

	public function test_a_collection_that_comes_later_gets_the_pictures(): void {
		$this->trouble = array( 'POST assets/collections' => 403 );
		$this->keep();
		$this->assertSame( array(), $this->placed );
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->trouble = array();
		$this->call( 'POST', '/redaktion/{home}', array( 'name' => 'Geheim Newsroom 2' ) );
		$this->transfer();
		$this->assertCount( 1, $this->placed[ $this->room( 'home' ) ] );
	}

	public function test_a_lost_answer_makes_no_second_entry(): void {
		$this->trouble = array( 'create_entity' => 'lost' );
		$this->keep();
		$this->assertCount( 1, $this->entries );
		$this->assertSame( 'failed', $this->states()['environment'] );
		$this->assertGreaterThan( time(), $this->shelf()['again'] );
		$this->trouble = array();
		$this->change( array( 'title' => 'Green studio' ) );
		$this->transfer();
		$this->later();
		$this->assertSame( 'Green studio', $this->at_fal( 'environment' )['name'] );
		$this->assertCount( 2, $this->entries );
		$this->assertSame( 'stored', $this->shelf()['state'] );
	}

	public function test_a_request_that_never_arrived_is_repeated_later_only(): void {
		$this->trouble = array( 'create_entity' => 'never' );
		$this->keep();
		$this->trouble = array();
		$this->compare();
		$this->assertSame( 'failed', $this->states()['environment'], 'It could still arrive.' );
		$this->assertSame( 'stored', $this->states()['desk'], 'The others go on.' );
		$this->assertCount( 1, $this->entries );
		$this->later();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertCount( 2, $this->entries );
	}

	public function test_a_change_without_an_answer_is_no_change_by_others(): void {
		$this->keep();
		$this->trouble = array( 'update_entity' => 'lost' );
		$this->set_picture( 'desk', 'test-image.jpg' );
		$this->transfer();
		$this->assertSame( 'failed', $this->states()['environment'] );
		$this->trouble = array();
		$writes        = count( $this->writes );
		$this->later();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertCount( $writes + 1, $this->writes, 'Only the scene was left.' );
		$this->assertCount( 1, $this->at_fal( 'environment' )['references'] );
	}

	/**
	 * An entry as version 1.2 has left it.
	 */
	private function old_entry( string $connection ): void {
		$this->entries['old1'] = self::fal_entry(
			'old1',
			array(
				'type'            => 'environment',
				'name'            => 'Blue studio',
				'description'     => '',
				'referenceImages' => array( 'https://v3b.fal.media/files/old.jpg' ),
				'metadata'        => array( 'autonewshost' => 'mark-1' ),
			)
		);
		update_post_meta(
			$this->ids['studio'],
			'_anh_studio_fal_environment',
			array(
				'state'   => 'linked',
				'id'      => 'old1',
				'mark'    => 'mark-1',
				'text'    => md5( "Blue studio\n" ),
				'picture' => $this->picture . ':' . filesize( get_attached_file( $this->picture ) ),
				'asset'   => 'rec-old',
				'at'      => time() - 5000,
				'upload'  => Vault::protect(
					(string) wp_json_encode(
						array(
							'url'        => 'https://v3b.fal.media/files/old.jpg',
							'picture'    => 'x',
							'connection' => $connection,
						)
					)
				),
			)
		);
	}

	/**
	 * Connection the old entry was made with.
	 *
	 * @return array<string,string[]>
	 */
	public static function connections(): array {
		return array(
			'the same'                    => array( 'fal-7' ),
			'another to the same account' => array( 'fal-1' ),
		);
	}

	/**
	 * @dataProvider connections
	 */
	public function test_entries_of_version_1_2_stay_linked( string $connection ): void {
		$this->old_entry( $connection );
		$this->keep();
		$this->assertSame( 'stored', $this->states()['environment'] );
		$this->assertSame( 'old1', $this->at_fal( 'environment' )['id'] );
		$this->assertCount( 1, $this->writes, 'Only the scene is new.' );
		$this->change( array( 'environment' => 'Glass wall' ) );
		$this->transfer();
		$this->assertSame( 'Glass wall', $this->at_fal( 'environment' )['description'] );
	}

	public function test_an_old_entry_changed_at_fal_is_not_overwritten(): void {
		$this->old_entry( 'fal-7' );
		$this->entries['old1']['name'] = 'Renamed there';
		$this->keep();
		$this->assertSame( 'changed', $this->states()['environment'] );
		$this->assertSame( 'Renamed there', $this->at_fal( 'environment' )['name'] );
	}

	public function test_entries_of_others_with_the_same_name_stay_untouched(): void {
		$foreign                = self::fal_entry(
			'other',
			array(
				'type'            => 'scene',
				'name'            => 'Blue studio – Desk',
				'referenceImages' => array( 'rec-1' ),
			)
		);
		$this->entries['other'] = $foreign;
		$this->keep();
		$this->change( array( 'title' => 'Green studio' ) );
		$this->transfer();
		$this->assertSame( $foreign, $this->entries['other'] );
		$this->assertCount( 3, $this->entries );

		$id                               = array_key_last( array_filter( $this->entries, static fn( array $entry ): bool => 'Green studio – Desk' === $entry['name'] ) );
		$this->entries[ $id ]['metadata'] = null;
		$this->change( array( 'title' => 'Red studio' ) );
		$this->transfer();
		$this->assertSame( 'Green studio – Desk', $this->entries[ $id ]['name'] );
		$this->assertSame( 'gone', $this->states()['desk'] );
		$this->assertStringContainsString( 'mark of Autonewshost', $this->entry( 'desk' )['reason'] );
	}

	public function test_a_change_at_fal_asks_first(): void {
		$this->keep();
		$id                                   = $this->at_fal( 'scene' )['id'];
		$this->entries[ $id ]['description']  = 'A red desk';
		$this->entries[ $id ]['references'][] = array(
			'assetRecordId' => 'rec-added',
			'url'           => 'https://v3b.fal.media/files/added.jpg',
		);
		do_action( Maintenance::HOOK );
		$this->transfer();
		$theirs = $this->entry( 'desk' )['theirs'];
		$this->assertSame( array( 'changed', 'A red desk', 2, false ), array( $this->shelf()['state'], $theirs['description'], $theirs['pictures'], $theirs['other'] ) );
		$writes = count( $this->writes );
		$this->change( array( 'title' => 'Green studio' ) );
		$this->transfer();
		$this->assertCount( $writes + 1, $this->writes, 'Only the room.' );
		$this->assertSame( 'A red desk', $this->entries[ $id ]['description'] );

		// It changes once more after the person has looked at it.
		$old                                 = $this->entry( 'desk' )['theirs']['version'];
		$this->entries[ $id ]['description'] = 'A green desk';
		$this->decide( 'desk', 'anh', array( 'version' => $old ) );
		$this->transfer();
		$this->assertSame( array( 'changed', 'A green desk' ), array( $this->states()['desk'], $this->entries[ $id ]['description'] ) );
		$this->decide( 'desk', 'anh' );
		$this->transfer();
		$this->assertStringContainsString( 'news desk', $this->entries[ $id ]['description'] );
		$this->assertSame( 'Green studio – Desk', $this->entries[ $id ]['name'] );
		$this->assertContains( 'rec-added', array_column( $this->entries[ $id ]['references'], 'assetRecordId' ) );
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->decide( 'desk', 'anh', array(), 400 );
	}

	public function test_the_version_of_fal_can_be_taken_over(): void {
		$this->change(
			array(
				'environment' => 'Glass wall',
				'style_text'  => 'Calm',
			)
		);
		$this->keep();
		$id                   = $this->at_fal( 'scene' )['id'];
		$this->entries[ $id ] = array(
			'name'        => 'Red studio – Desk',
			'description' => "A red desk\nGlass wall\nCalm",
			'references'  => array(
				array(
					'assetRecordId' => 'rec-new',
					'url'           => 'https://v3b.fal.media/files/new.png',
				),
			),
		) + $this->entries[ $id ];
		$this->compare();
		$this->assertTrue( $this->entry( 'desk' )['theirs']['other'] );
		$this->decide( 'desk', 'fal', array(), 400 );
		$this->assertSame( 'Blue studio', Repository::get( $this->ids['studio'] )['title'] );
		$this->writes = array();
		$this->decide(
			'desk',
			'fal',
			array(
				'source'    => 'fal.ai',
				'rights'    => 'own account',
				'confirmed' => true,
			)
		);
		$this->transfer();
		$studio = Repository::get( $this->ids['studio'] );
		$desk   = $studio['scenes']['desk'];
		$this->assertSame( array( 'Red studio', 'Glass wall', 'Calm', 'A red desk', 'own account' ), array( $studio['title'], $studio['environment'], $studio['style_text'], $desk['prompt'], $desk['rights'] ) );
		$this->assertNotSame( $this->picture, $desk['id'] );
		$this->assertSame( $id, get_post_meta( $desk['id'], Importer::META, true )['id'] );
		$this->assertSame( array( $this->ids['show'] ), array_keys( Repository::shows_of( $this->ids['studio'] ) ), 'The show keeps its studio.' );
		$this->assertSame( array( 'Red studio' ), array_column( $this->writes, 'name' ), 'The scene is as it was at fal; the room follows.' );
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->change( array( 'title' => 'Green studio' ) );
		$this->transfer();
		$this->assertSame( 'Green studio – Desk', $this->at_fal( 'scene' )['name'] );
	}

	public function test_texts_of_the_room_can_be_taken_over(): void {
		$this->change(
			array(
				'environment' => 'Glass wall',
				'style_text'  => 'Calm',
			)
		);
		$this->keep();
		$id                                  = $this->at_fal( 'environment' )['id'];
		$this->entries[ $id ]['description'] = "Brick wall\nCalm";
		$this->compare();
		$this->decide( 'environment', 'fal' );
		$this->transfer();
		$studio = Repository::get( $this->ids['studio'] );
		$this->assertSame( array( 'Brick wall', 'Calm' ), array( $studio['environment'], $studio['style_text'] ) );
		$this->entries[ $id ]['description'] = 'Something else';
		$this->compare();
		$this->decide( 'environment', 'fal' );
		$this->transfer();
		$studio = Repository::get( $this->ids['studio'] );
		$this->assertSame( array( 'Something else', '' ), array( $studio['environment'], $studio['style_text'] ) );
		$this->assertStringEndsWith( "\nSomething else", $this->at_fal( 'scene' )['description'] );
		$this->entries[ $id ]['description'] = str_repeat( 'x', 1500 );
		$this->compare();
		$this->decide( 'environment', 'fal', array(), 400 );
	}

	public function test_an_entry_deleted_at_fal_comes_back_only_on_request(): void {
		$this->keep();
		unset( $this->entries[ $this->at_fal( 'scene' )['id'] ] );
		do_action( Maintenance::HOOK );
		$this->transfer();
		$this->assertSame( array( 'gone', 'gone' ), array( $this->states()['desk'], $this->shelf()['state'] ) );
		$this->change( array( 'title' => 'Green studio' ) );
		$this->transfer();
		$this->assertCount( 1, $this->entries );
		$this->entries['x'] = self::fal_entry( 'x', array( 'type' => 'character' ) ); // Keeps the stand-in from giving an id twice.
		$this->decide( 'desk', 'new' );
		$this->transfer();
		$this->assertSame( 'Green studio – Desk', $this->at_fal( 'scene' )['name'] );
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->decide( 'desk', 'new', array(), 400 );
	}

	public function test_fal_out_of_reach_changes_nothing_here(): void {
		$this->trouble = array(
			'initialize'       => 503,
			'GET api.fal.ai'   => 'never',
			'POST api.fal.ai'  => 'never',
			'POST rest.fal.ai' => 503,
		);
		$before        = Repository::get( $this->ids['studio'] );
		$this->keep();
		$this->assertSame( $before, Repository::get( $this->ids['studio'] ) );
		$this->assertSame( array( 'failed', 'failed' ), array( $this->shelf()['state'], $this->states()['desk'] ) );
		for ( $i = 0; $i < 8; $i++ ) {
			$this->later();
		}
		$this->assertSame( 0, $this->shelf()['again'], 'After some attempts it stops.' );
		$this->trouble = array();
		$this->compare();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertCount( 2, $this->entries );
	}

	public function test_a_refused_key_is_explained_once_and_pictures_and_people_go_on(): void {
		$this->trouble = array( 'initialize' => 401 );
		$this->keep();
		$shelf = $this->shelf();
		$this->assertSame( array( 'failed', 0 ), array( $shelf['state'], $shelf['again'] ) );
		$this->assertStringContainsString( 'refuses access to its library', $shelf['reason'] );
		$this->assertSame( '', $this->entry( 'desk' )['reason'], 'Not said twice.' );
		$this->assertCount( 1, $this->placed[ $this->room( 'home' ) ] );
		$this->assertNotSame( '', get_post_meta( $this->ids['member'], '_anh_fal_shelf', true )['fal-7']['state'] );
		$this->calls = array();
		$this->sent  = array();
		do_action( Maintenance::HOOK );
		$this->transfer();
		$this->assertSame( array(), preg_grep( '/^(?!GET)/', $this->sent() ) );
		$this->assertSame( 'failed', $this->shelf()['state'] );
		$this->assertSame( '', (string) get_post_meta( $this->ids['studio'], '_anh_fal_shelf_due', true ) );
	}

	public function test_one_refused_picture_does_not_hold_up_the_others(): void {
		$this->trouble = array( 'create_entity' => 'tool 422' );
		$this->keep();
		$this->assertSame( array( 'failed', 'failed' ), array_values( $this->states() ) );
		$this->assertCount( 2, preg_grep( '/create_entity/', $this->calls ), 'Each was tried once.' );
		$this->assertSame( 0, $this->shelf()['again'] );
		$this->assertSame( array(), $this->entries );
		$this->trouble = array();
		$this->change( array( 'style_text' => 'Calm' ) );
		$this->transfer();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertSame( array( '', '' ), array_column( $this->shelf()['entries'], 'reason' ) );
	}

	public function test_a_studio_saved_a_second_before_its_newsroom_is_transferred_once(): void {
		$this->trouble = array( 'create_entity' => 'tool 422' );
		$this->connect();
		update_post_meta( $this->ids['studio'], '_anh_fal_shelf_due', ( time() - 1 ) . '-earlier' );
		$this->transfer();
		$this->assertSame( array( 'failed', 'failed' ), array_values( $this->states() ) );
		$this->assertCount( 2, preg_grep( '/create_entity/', $this->calls ), 'The newsroom comes first, so its collection does not send the studio again.' );
	}

	public function test_a_save_during_the_transfer_is_not_lost(): void {
		$this->keep();
		$this->meanwhile = fn() => $this->change( array( 'title' => 'Third studio' ) );
		$this->set_picture( 'desk', 'test-image.jpg' );
		$this->transfer();
		$this->assertSame( 'Third studio – Desk', $this->at_fal( 'scene' )['name'] );
		$this->assertSame( 'stored', $this->shelf()['state'] );
	}

	public function test_the_way_on_a_click_is_closed_while_the_shelf_is_on(): void {
		$this->keep();
		$this->assertSame( 400, $this->call( 'POST', '/fal/bibliothek/{studio}' )->get_status() );
		$this->assertSame( 400, $this->call( 'POST', '/fal/bibliothek/{studio}/desk', array( 'action' => 'create' ) )->get_status() );
		$this->connect( 'off' );
		$this->calls = array();
		$library     = $this->call( 'POST', '/fal/bibliothek/{studio}' )->get_data();
		$this->assertSame( array( 'current', 'current' ), array_column( $library['entries'], 'state' ) );
	}

	public function test_deleting_here_leaves_the_entries_and_names_them(): void {
		$this->keep();
		$names = array(
			'environment' => 'Blue studio',
			'desk'        => 'Blue studio – Desk',
		);
		$this->assertSame( $names, (array) $this->call( 'GET', '/sendungen/studios/{studio}/ablage' )->get_data()['kept'] );
		$this->connect( 'off' );
		$this->assertSame( $names, (array) $this->call( 'GET', '/sendungen/studios/{studio}/ablage' )->get_data()['kept'] );
		$this->connect();
		$this->change( array( 'scenes' => array( 'desk' => array( 'id' => 0 ) ) ) );
		$this->transfer();
		$this->assertSame( 'kept', $this->states()['desk'] );
		$before = $this->entries;
		$this->assertSame( 200, $this->call( 'DELETE', '/sendungen/studios/{studio}' )->get_status() );
		$this->transfer();
		do_action( Maintenance::HOOK );
		$this->transfer();
		$this->assertSame( $before, $this->entries );
		$this->assertSame( 404, $this->call( 'GET', '/sendungen/studios/{studio}/ablage' )->get_status() );
	}

	public function test_a_studio_without_a_picture_stays_here(): void {
		$this->change( array( 'scenes' => array( 'desk' => array( 'id' => 0 ) ) ) );
		$this->keep();
		$this->assertSame( array( 'held', array(), array() ), array( $this->shelf()['state'], $this->shelf()['entries'], $this->calls ) );
	}

	public function test_only_who_may_change_the_studio_sees_or_decides(): void {
		$this->keep();
		self::login( 'anh_producer', $this->ids['general'] );
		$this->assertNull( $this->shelf() );
		$this->assertSame( array(), (array) $this->page()['kept'] );
		foreach ( array( 'GET', 'POST' ) as $method ) {
			$this->assertSame( 403, $this->call( $method, '/sendungen/studios/{studio}/ablage' )->get_status() );
		}
		$this->assertSame( 403, $this->call( 'POST', '/sendungen/studios/{studio}/ablage/desk', array( 'action' => 'new' ) )->get_status() );
	}
}
