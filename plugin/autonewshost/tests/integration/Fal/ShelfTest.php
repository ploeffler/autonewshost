<?php
/**
 * People and newsrooms kept at fal.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\NewsroomActions;
use Autonewshost\Fal\Importer;
use Autonewshost\Fal\Shelf\Pictures;
use Autonewshost\Fal\Shelf\Queue;
use Autonewshost\Fal\Shelf\Shelf;
use Autonewshost\Fal\Takeover;
use Autonewshost\Maintenance\Module as Maintenance;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once __DIR__ . '/ShelfAnswers.php';

class ShelfTest extends RestCase {

	use ShelfAnswers;

	private int $picture;

	public function set_up(): void {
		parent::set_up();
		self::login( 'administrator' );
		$this->picture = self::image( 'red' );
		$this->save(
			array(
				'images'     => array( $this->picture ),
				'appearance' => 'Short grey hair, blue jacket',
			)
		);
	}

	/**
	 * Nothing is ever deleted, no model is started, and nothing secret is stored or shown.
	 */
	public function tear_down(): void {
		global $wpdb;
		foreach ( $this->sent as $request ) {
			$this->assertNotSame( 'DELETE', $request['method'] );
			$this->assertStringNotContainsString( 'fal.run', $request['url'] );
		}
		$stored = (string) wp_json_encode( $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE '\_anh\_fal\_shelf%' OR meta_key = '_anh_fal_address'" ) );
		$this->assertStringNotContainsString( 'fal.media', $stored );
		$this->assertStringNotContainsString( 'shelf-secret', $stored );
		parent::tear_down();
	}

	/**
	 * A picture of its own content.
	 */
	private static function image( string $seed ): int {
		$file  = get_temp_dir() . "shelf-$seed.png";
		$image = imagecreatetruecolor( 40, 30 );
		imagefill( $image, 0, 0, crc32( $seed ) & 0xffffff );
		imagepng( $image, $file );
		return self::factory()->attachment->create_upload_object( $file );
	}

	private function save( array $fields ): array {
		$response = $this->call( 'POST', '/redaktion/mitarbeiter/{member}', $fields );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	private function say( string $kind, bool $consent = false ): void {
		$response = $this->call( 'POST', '/redaktion/mitarbeiter/{member}/herkunft', compact( 'kind', 'consent' ) );
		$this->assertSame( 200, $response->get_status() );
	}

	private function decide( string $action, array $more = array(), int $status = 200 ): void {
		$shelf    = $this->shelf();
		$response = $this->call( 'POST', '/redaktion/mitarbeiter/{member}/ablage', $more + array( 'action' => $action, 'version' => $shelf['theirs']['version'] ?? '' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- short.
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
	}

	/**
	 * What the page of the person shows.
	 */
	private function shelf(): ?array {
		return $this->call( 'GET', '/redaktion/mitarbeiter/{member}' )->get_data()['shelf'];
	}

	private function collection(): array {
		return $this->call( 'GET', '/redaktion/{home}' )->get_data()['shelf']['collection'];
	}

	/**
	 * Switches the shelf on with an invented person and lets it run.
	 */
	private function keep(): void {
		$this->say( 'invented' );
		$this->connect_shelf();
		$this->transfer();
	}

	/**
	 * As if the last failed or unclear attempt was long ago.
	 */
	private function later( int $post = 0, int $seconds = DAY_IN_SECONDS ): void {
		foreach ( array_filter( array( $this->ids['member'], $this->ids['home'], $post ) ) as $id ) {
			$all = get_post_meta( $id, '_anh_fal_shelf', true );
			if ( is_array( $all ) ) {
				foreach ( $all as $connection => $row ) {
					$all[ $connection ]['open'] = $row['open'] ? $row['open'] - $seconds : 0;
				}
				update_post_meta( $id, '_anh_fal_shelf', $all );
			}
			if ( get_post_meta( $id, '_anh_fal_shelf_due', true ) ) {
				update_post_meta( $id, '_anh_fal_shelf_due', ( time() - 1 ) . '-later' );
			}
		}
		wp_clear_scheduled_hook( Queue::HOOK );
		wp_schedule_single_event( time() - 1, Queue::HOOK );
	}

	private function only_character(): array {
		$this->assertCount( 1, $this->people );
		return reset( $this->people );
	}

	/**
	 * Lets the MCP server answer as given; every other request goes to the account.
	 *
	 * @param callable $answer Gets the operation or method, returns false to leave the request alone.
	 */
	private function mcp( callable $answer ): callable {
		$filter = static function ( $response, $args, $url ) use ( $answer ) {
			if ( 'mcp.fal.ai' !== wp_parse_url( $url, PHP_URL_HOST ) ) {
				return $response;
			}
			$message = json_decode( $args['body'], true );
			$other   = $answer( $message['params']['arguments']['request']['operation'] ?? $message['method'], $message );
			return false === $other ? $response : $other;
		};
		add_filter( 'pre_http_request', $filter, 45, 3 );
		return $filter;
	}

	public function test_people_and_collections_are_read_and_written_over_mcp(): void {
		$this->keep();
		$this->save( array( 'name' => 'Geheim Renamed' ) );
		do_action( Maintenance::HOOK ); // The daily look reads the collections.
		$this->transfer();
		foreach ( array( 'library_create create_entity', 'library_search get_entity', 'library_update update_entity', 'library_search list_collections', 'library_create create_collection', 'library_create save_asset', 'library_create set_collection_asset' ) as $operation ) {
			$this->assertContains( $operation, $this->library_asked );
		}
		foreach ( $this->sent as $request ) {
			if ( ! $request['mcp'] && 'rest.fal.ai' !== wp_parse_url( $request['url'], PHP_URL_HOST ) && 'PUT' !== $request['method'] ) {
				$this->assertSame( 'GET', $request['method'], 'The public API only reads: ' . $request['url'] );
			}
		}
	}

	public function test_the_cover_is_found_where_fal_puts_it(): void {
		$url = 'https://v3.fal.media/files/cover.png';
		$this->assertSame(
			$url,
			\Autonewshost\Fal\Shelf\McpShelf::cover_of(
				array(
					'metadata'     => array( 'coverImageUrl' => $url ),
					'thumbnailUrl' => 'https://v3.fal.media/files/other.png',
				)
			)
		);
		$this->assertSame( $url, \Autonewshost\Fal\Shelf\McpShelf::cover_of( array( 'thumbnailUrl' => $url ) ) );
		$this->assertSame( $url, \Autonewshost\Fal\Shelf\McpShelf::cover_of( array( 'coverImageUrl' => $url ) ) );
		$this->assertSame( '', \Autonewshost\Fal\Shelf\McpShelf::cover_of( array( 'metadata' => 'x' ) ) );
	}

	public function test_what_was_kept_over_the_public_api_stays_the_only_entry(): void {
		$gone = $this->mcp( static fn(): array => self::shelf_answer( 404, '' ) );
		$this->keep();
		$this->assertSame( array(), $this->library_asked );
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$character = $this->only_character()['id'];
		$rooms     = array_keys( $this->rooms );

		remove_filter( 'pre_http_request', $gone, 45 );
		Shelf::reset();
		$this->save( array( 'name' => 'Geheim Renamed' ) );
		do_action( Maintenance::HOOK );
		$this->transfer();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertSame( 'Geheim Renamed', $this->only_character()['name'] );
		$this->assertSame( $character, $this->only_character()['id'] );
		$this->assertSame( $rooms, array_keys( $this->rooms ) );
		$this->assertContains( 'library_update update_entity', $this->library_asked );
		$this->assertNotContains( 'library_create create_entity', $this->library_asked );
		$this->assertNotContains( 'library_create create_collection', $this->library_asked );
	}

	public function test_an_answer_in_an_unknown_form_makes_nothing_twice(): void {
		$this->keep();
		$this->mcp(
			static fn( string $operation, array $message ) => in_array( $operation, array( 'get_entity', 'list_collections' ), true )
				? self::shelf_answer(
					200,
					array(
						'jsonrpc' => '2.0',
						'id'      => $message['id'],
						'result'  => self::shelf_said( array( 'something' => 'else' ) ),
					)
				)
				: false
		);
		do_action( Maintenance::HOOK );
		$this->transfer();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertSame( 'stored', $this->collection()['state'] );
		$this->assertCount( 1, $this->people );
		$this->assertCount( 3, $this->rooms );
	}

	public function test_fal_out_of_reach_is_said_and_saving_still_works(): void {
		$this->keep();
		$this->mcp( static fn(): WP_Error => new WP_Error( 'http_request_failed', 'cURL error 28: timed out with shelf-secret-123:abcdef' ) );
		$this->trouble = array(
			'GET assets/'  => 'never',
			'POST assets/' => 'never',
		);
		Shelf::reset();
		$this->assertSame( 'Geheim Renamed', $this->save( array( 'name' => 'Geheim Renamed' ) )['name'] );
		$this->transfer();
		$shelf = $this->shelf();
		$this->assertSame( 'failed', $shelf['state'] );
		$this->assertNotSame( '', $shelf['reason'] );
		$this->assertStringNotContainsString( 'shelf-secret', (string) wp_json_encode( $shelf ) );
	}

	public function test_nothing_leaves_the_site_while_the_switch_is_off(): void {
		$this->say( 'invented' );
		$this->connect_shelf( 'off' );
		$this->save( array( 'name' => 'Geheim Other' ) );
		$this->transfer();
		do_action( Maintenance::HOOK );
		do_action( Queue::HOOK );
		$this->assertSame( array(), $this->sent );
		$this->assertNull( $this->shelf() );
		$this->assertNull( $this->call( 'GET', '/redaktion/{home}' )->get_data()['shelf'] );
		$this->assertFalse( wp_next_scheduled( Queue::HOOK ) );
	}

	public function test_switching_on_keeps_every_person_and_newsroom_once(): void {
		$this->keep();
		$character = $this->only_character();
		$this->assertSame( 'Geheim Presenter', $character['name'] );
		$this->assertSame( 'Short grey hair, blue jacket', $character['description'] );
		$this->assertCount( 1, $character['reference_images'] );
		$this->assertMatchesRegularExpression( '/^geheim-presenter-[0-9a-f]{12}$/', $character['identifier'] );
		$this->assertCount( 3, $this->rooms );
		$room = $this->collection();
		$this->assertSame( array( 'stored', 'Geheim Newsroom' ), array( $room['state'], $room['name'] ) );
		$this->assertSame( $character['reference_images'], $this->placed[ $room['id'] ] );
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertSame( 'https://fal.ai/assets', $this->shelf()['link'] );
		foreach ( $this->sent as $request ) {
			if ( ! $request['mcp'] && 'POST' === $request['method'] && str_contains( $request['url'], 'api.fal.ai' ) ) {
				$this->assertNotEmpty( $request['headers']['Idempotency-Key'] );
			}
		}
	}

	public function test_saving_never_waits_for_fal_and_transfers_only_what_changed(): void {
		$this->keep();
		$this->sent = array();
		$this->save( array( 'biography' => 'Something else' ) );
		$this->assertSame( array(), $this->sent );
		$this->assertSame( 'pending', $this->shelf()['state'] );
		$this->transfer();
		$this->assertSame( array(), $this->sent(), 'The biography is not kept at fal.' );
		$this->save( array( 'name' => 'Geheim Renamed' ) );
		$this->transfer();
		$this->assertSame( array( 'PATCH /v1/assets/characters/char-new-1' ), $this->sent() );
		$this->assertSame( 'Geheim Renamed', $this->only_character()['name'] );
		$this->assertSame( array( 'name' => 'Geheim Renamed' ), end( $this->sent )['body'] );
		$this->assertSame( 'stored', $this->shelf()['state'] );
	}

	public function test_a_picture_is_uploaded_once_and_replaced_pictures_leave_the_character(): void {
		$this->keep();
		$first = $this->only_character()['reference_images'][0];
		$other = self::image( 'green' );
		// Somebody adds a picture at fal, and it is accepted.
		$this->people['char-new-1']['reference_images'][] = 'https://v3.fal.media/files/own.png';
		$this->save( array( 'images' => array( $other, $this->picture ) ) );
		$this->transfer();
		$this->assertSame( 'changed', $this->shelf()['state'] );
		$this->sent = array();
		$this->decide( 'anh' );
		$this->transfer();
		$images = $this->only_character()['reference_images'];
		$this->assertCount( 3, $images );
		$this->assertContains( $first, $images );
		$this->assertContains( 'https://v3.fal.media/files/own.png', $images );
		$this->assertCount( 1, preg_grep( '#^POST /storage/upload#', $this->sent() ) );
		$this->sent = array();
		$this->save( array( 'images' => array( $other ) ) );
		$this->transfer();
		$images = $this->only_character()['reference_images'];
		$this->assertCount( 2, $images );
		$this->assertNotContains( $first, $images );
		$this->assertContains( 'https://v3.fal.media/files/own.png', $images );
		$this->assertCount( 0, preg_grep( '#^POST /storage/upload#', $this->sent() ) );
		$this->assertSame( 'stored', $this->shelf()['state'] );
	}

	public function test_the_address_is_uploaded_again_only_for_another_connection_or_file(): void {
		$c     = $this->connect_shelf( 'off' );
		$url   = Pictures::address( $this->picture, $c );
		$count = count( $this->sent );
		$this->assertSame( $url, Pictures::address( $this->picture, $c ) );
		$this->assertCount( $count, $this->sent );
		$second = Connections::save( new Connection( '', 'fal', 'other', true, array(), array( 'key' => 'other:key' ) ) );
		$this->assertNotSame( $url, Pictures::address( $this->picture, $second ) );
		file_put_contents( get_attached_file( $this->picture ), file_get_contents( get_attached_file( self::image( 'blue' ) ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertNotSame( $url, Pictures::address( $this->picture, $c ) );
	}

	public function test_a_lost_answer_makes_neither_a_second_character_nor_a_second_collection(): void {
		$this->say( 'invented' );
		$this->trouble = array(
			'POST assets/characters'  => 'lost',
			'POST assets/collections' => 'lost',
		);
		$this->connect_shelf();
		$this->transfer();
		$this->assertCount( 1, $this->people );
		$rooms = count( $this->rooms );
		$this->assertSame( 'failed', $this->shelf()['state'] );
		$this->assertGreaterThan( time(), $this->shelf()['again'] );
		$this->trouble = array();
		$this->save( array( 'name' => 'Geheim Renamed' ) );
		$this->transfer();
		$this->later();
		$this->transfer();
		$this->assertSame( 'Geheim Renamed', $this->only_character()['name'] );
		$this->assertCount( $rooms, $this->rooms );
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertSame( 'stored', $this->collection()['state'] );
	}

	public function test_a_request_that_never_arrived_is_repeated_later_only(): void {
		$this->say( 'invented' );
		$this->trouble = array( 'POST assets/characters' => 'never' );
		$this->connect_shelf();
		$this->transfer();
		$this->trouble = array();
		$this->decide( 'check' );
		$this->transfer();
		$this->assertSame( array(), $this->people, 'The first request could still arrive.' );
		$this->assertSame( 'failed', $this->shelf()['state'] );
		$this->later();
		$this->transfer();
		$this->assertCount( 1, $this->people );
		$this->assertSame( 'stored', $this->shelf()['state'] );
	}

	public function test_fal_out_of_reach(): void {
		$this->say( 'invented' );
		$this->trouble = array(
			'GET api.fal.ai'   => 'never',
			'POST rest.fal.ai' => 503,
			'POST api.fal.ai'  => 'never',
		);
		$this->connect_shelf();
		$this->transfer();
		$data = $this->save( array( 'name' => 'Geheim Renamed' ) );
		$this->assertSame( 'Geheim Renamed', $data['name'] );
		$this->transfer();
		$shelf = $this->shelf();
		$this->assertSame( 'failed', $shelf['state'] );
		$this->assertNotSame( '', $shelf['reason'] );
		$this->assertStringNotContainsString( 'secret', (string) wp_json_encode( $this->collection() ) );
		$this->assertStringNotContainsString( 'https:', $this->collection()['reason'] );
		$this->assertGreaterThan( time(), wp_next_scheduled( Queue::HOOK ) );
		// After some attempts it stops by itself.
		for ( $i = 0; $i < 8; $i++ ) {
			$this->later();
			$this->transfer();
		}
		$this->assertSame( 0, $this->shelf()['again'] );
		$this->trouble = array();
		$this->decide( 'check' );
		$this->transfer();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertSame( 'Geheim Renamed', $this->only_character()['name'] );
	}

	public function test_a_wrong_key_is_not_tried_again(): void {
		$this->say( 'invented' );
		$this->trouble = array( 'POST assets/characters' => 403 );
		$this->connect_shelf();
		$this->transfer();
		$this->assertSame( array( 'failed', 0 ), array( $this->shelf()['state'], $this->shelf()['again'] ) );
		$this->assertStringContainsString( 'Assets', $this->shelf()['reason'] );
	}

	public function test_a_save_during_the_transfer_is_not_lost(): void {
		$this->keep();
		$this->save( array( 'name' => 'Geheim Second' ) );
		$this->meanwhile = fn() => $this->save( array( 'name' => 'Geheim Third' ) );
		$this->transfer();
		$this->assertSame( 'Geheim Third', $this->only_character()['name'] );
	}

	public function test_foreign_entries_of_the_same_name_stay_untouched(): void {
		$foreign      = array(
			'id'                   => 'char-foreign',
			'name'                 => 'Geheim Presenter',
			'description'          => 'Of another project',
			'character_identifier' => 'geheim-presenter',
			'reference_images'     => array( 'https://v3.fal.media/files/z.png' ),
		);
		$room         = array(
			'id'          => 'room-foreign',
			'type'        => 'manual',
			'name'        => 'Geheim Newsroom',
			'description' => '',
		);
		$this->people = array( 'char-foreign' => $foreign );
		$this->rooms  = array( 'room-foreign' => $room );
		$this->keep();
		$this->save( array( 'name' => 'Geheim Renamed' ) );
		$this->transfer();
		$this->assertSame( $foreign, $this->people['char-foreign'] );
		$this->assertSame( $room, $this->rooms['room-foreign'] );
		$this->assertCount( 2, $this->people );
		$this->assertNotSame( 'room-foreign', $this->collection()['id'] );
	}

	public function test_a_change_at_fal_is_never_overwritten_unasked(): void {
		$this->keep();
		$this->people['char-new-1']['description'] = 'Red hair';
		do_action( Maintenance::HOOK );
		$this->transfer();
		$shelf = $this->shelf();
		$this->assertSame( array( 'changed', 'Red hair' ), array( $shelf['state'], $shelf['theirs']['description'] ) );
		$this->sent = array();
		$this->save( array( 'name' => 'Geheim Renamed' ) );
		$this->transfer();
		$this->assertSame( array(), $this->sent() );
		// It changes once more after the person has looked at it.
		$old                                       = $this->shelf()['theirs']['version'];
		$this->people['char-new-1']['description'] = 'Green hair';
		$this->decide( 'anh', array( 'version' => $old ) );
		$this->transfer();
		$this->assertSame( 'Green hair', $this->only_character()['description'] );
		$this->assertSame( array( 'changed', 'Green hair' ), array( $this->shelf()['state'], $this->shelf()['theirs']['description'] ) );
		$this->decide( 'anh' );
		$this->transfer();
		$this->assertSame( 'Short grey hair, blue jacket', $this->only_character()['description'] );
		$this->assertSame( 'Geheim Renamed', $this->only_character()['name'] );
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->decide( 'anh', array(), 400 );
	}

	public function test_the_version_of_fal_can_be_taken_over(): void {
		$this->keep();
		$this->people['char-new-1'] = array(
			'name'             => 'Geheim From Fal',
			'description'      => 'Red hair',
			'reference_images' => array( 'https://v3.fal.media/files/new.png' ),
		) + $this->people['char-new-1'];
		$this->decide( 'check' );
		$this->transfer();
		$this->decide( 'fal', array(), 400 );
		$this->sent = array();
		$this->decide( 'fal', array( 'confirmed' => true ) );
		$this->transfer();
		$this->assertSame( array(), preg_grep( '/PATCH/', $this->sent() ) );
		$member = $this->call( 'GET', '/redaktion/mitarbeiter/{member}' )->get_data();
		$this->assertSame( array( 'Geheim From Fal', 'Red hair', 'stored' ), array( $member['name'], $member['appearance'], $member['shelf']['state'] ) );
		$this->assertCount( 1, $member['images'] );
		$this->assertNotContains( $this->picture, $member['images'] );
		$this->assertSame( 'https://v3.fal.media/files/new.png', get_post_meta( $member['images'][0], Importer::META, true )['url'] );
	}

	public function test_a_save_right_after_taking_over_is_transferred_too(): void {
		$this->keep();
		$this->people['char-new-1']['description'] = 'Red hair';
		$this->decide( 'check' );
		$this->transfer();
		$this->decide( 'fal', array( 'confirmed' => true ) );
		$this->save( array( 'name' => 'Geheim Renamed' ) );
		$this->transfer();
		$this->assertSame( array( 'Geheim Renamed', 'Red hair' ), array( $this->only_character()['name'], $this->only_character()['description'] ) );
	}

	public function test_a_taken_over_picture_removed_here_before_stays_at_fal(): void {
		$this->connect_shelf( 'off' );
		$this->ids['member'] = $this->take_over( 'home' );
		$this->save( array( 'images' => array( self::image( 'green' ) ) ) );
		$this->say( 'invented' );
		$this->connect_shelf();
		$this->transfer();
		$this->assertCount( 3, $this->people['char-1']['reference_images'] );
		$this->assertSame( 'stored', $this->shelf()['state'] );
	}

	public function test_a_character_deleted_at_fal_comes_back_only_on_request(): void {
		$this->keep();
		$this->people = array();
		$this->save( array( 'name' => 'Geheim Renamed' ) );
		$this->transfer();
		$this->assertSame( 'gone', $this->shelf()['state'] );
		$this->assertSame( array(), $this->people );
		$this->decide( 'new' );
		$this->transfer();
		$this->assertSame( 'Geheim Renamed', $this->only_character()['name'] );
		$this->assertSame( 'stored', $this->shelf()['state'] );
	}

	/**
	 * A person taken over from a character.
	 */
	private function take_over( string $newsroom, string $name = 'Mira Beispiel' ): int {
		$character              = array(
			'id'          => 'char-1',
			'name'        => 'Mira Beispiel',
			'description' => 'Grey hair',
		);
		$this->people['char-1'] = $character + array( 'reference_images' => array( 'https://v3.fal.media/files/a.png', 'https://v3.fal.media/files/b.png' ) );
		$id                     = Takeover::person(
			Actor::real( get_current_user_id() ),
			$character + array( 'images' => $this->people['char-1']['reference_images'] ),
			array(
				'confirmed'   => true,
				'newsroom_id' => $this->ids[ $newsroom ],
				'name'        => $name,
				'appearance'  => 'Grey hair',
				'images'      => array( 'https://v3.fal.media/files/a.png' ),
			)
		);
		$this->assertIsInt( $id );
		return $id;
	}

	public function test_a_character_taken_over_is_linked_also_in_two_newsrooms(): void {
		$this->connect_shelf( 'off' );
		$ids = array( $this->take_over( 'home' ), $this->take_over( 'general' ) );
		$this->connect_shelf();
		$this->sent = array();
		$this->transfer();
		$this->assertCount( 1, $this->people );
		$this->assertSame( array(), preg_grep( '/PATCH|storage/', $this->sent() ), 'The pictures are there already.' );
		foreach ( array( 'home', 'general' ) as $i => $newsroom ) {
			$this->ids['member'] = $ids[ $i ];
			$this->ids['home']   = $this->ids[ $newsroom ];
			$this->assertSame( 'stored', $this->shelf()['state'] );
			$this->assertCount( 1, $this->placed[ $this->collection()['id'] ] );
		}
		// What one of them changes is no change at fal for the other.
		$this->save( array( 'appearance' => 'Long grey hair' ) );
		$this->transfer();
		$this->assertSame( 'Long grey hair', $this->people['char-1']['description'] );
		$this->assertCount( 2, $this->people['char-1']['reference_images'] );
		do_action( Maintenance::HOOK );
		$this->transfer();
		$this->ids['member'] = $ids[0];
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertSame( 'Long grey hair', $this->people['char-1']['description'] );
	}

	public function test_a_taken_over_character_that_differs_asks_first(): void {
		$this->connect_shelf( 'off' );
		$this->ids['member'] = $this->take_over( 'home', 'Geheim Alias' );
		$this->connect_shelf();
		$this->transfer();
		$this->assertSame( 'changed', $this->shelf()['state'] );
		$this->assertSame( 'Mira Beispiel', $this->people['char-1']['name'] );
	}

	public function test_a_real_person_goes_to_fal_only_with_consent(): void {
		$this->connect_shelf();
		$this->transfer();
		$this->assertSame( 'held', $this->shelf()['state'] );
		$this->assertStringContainsString( 'invented or real', $this->shelf()['reason'] );
		// A picture made by a model may go back to a photo.
		update_post_meta( $this->picture, Importer::META, array( 'kind' => 'generated' ) );
		$this->decide( 'check' );
		$this->transfer();
		$this->assertSame( 'held', $this->shelf()['state'] );
		$this->say( 'real' );
		$this->transfer();
		$this->assertStringContainsString( 'consent', $this->shelf()['reason'] );
		$this->assertSame( array(), $this->people );
		$this->assertSame( array(), preg_grep( '/upload/', $this->sent() ) );
		$this->say( 'real', true );
		$this->transfer();
		$this->assertCount( 1, $this->people );
		$this->sent = array();
		$this->say( 'real' );
		$this->save( array( 'images' => array( $this->picture, self::image( 'green' ) ) ) );
		$this->transfer();
		$this->assertSame( array(), $this->sent() );
		$this->assertSame( 'held', $this->shelf()['state'] );
	}

	public function test_renaming_a_newsroom_keeps_its_collection_and_another_can_be_assigned(): void {
		$this->keep();
		$own        = $this->collection()['id'];
		$this->sent = array();
		$this->call( 'POST', '/redaktion/{home}', array( 'name' => 'Geheim Other name' ) );
		$this->transfer();
		$this->assertSame( array(), $this->sent() );
		$this->assertSame( $own, $this->collection()['id'] );
		$this->rooms['room-x'] = array(
			'id'   => 'room-x',
			'type' => 'manual',
			'name' => 'Chosen',
		);
		$this->rooms['room-s'] = array(
			'id'   => 'room-s',
			'type' => 'smart',
			'name' => 'Fills itself',
		);
		$choices               = $this->call( 'GET', '/redaktion/{home}/ablage' )->get_data();
		$this->assertContains( 'room-x', array_column( $choices, 'id' ) );
		$this->assertNotContains( 'room-s', array_column( $choices, 'id' ) );
		$this->call( 'POST', '/redaktion/{home}/ablage', array( 'collection' => 'room-x' ) );
		$this->transfer();
		$this->assertSame( array( 'stored', 'room-x', 'Chosen' ), array_values( array_intersect_key( $this->collection(), array_flip( array( 'state', 'id', 'name' ) ) ) ) );
		$this->assertCount( 1, $this->placed['room-x'] );
		$count = count( $this->rooms );
		$this->call( 'POST', '/redaktion/{home}/ablage', array( 'collection' => '' ) );
		$this->transfer();
		$this->assertSame( $own, $this->collection()['id'] );
		$this->assertCount( $count, $this->rooms );
		$this->call( 'POST', '/redaktion/{home}/ablage', array( 'collection' => 'room-s' ) );
		$this->transfer();
		$this->assertSame( array( 'failed', $own ), array( $this->collection()['state'], $this->collection()['id'] ) );
		unset( $this->rooms[ $own ] );
		$this->call( 'POST', '/redaktion/{home}', array( 'name' => 'Geheim Third name' ) );
		$this->transfer();
		$this->assertSame( 'gone', $this->collection()['state'] );
		$this->save( array( 'images' => array( $this->picture, self::image( 'green' ) ) ) );
		$this->transfer();
		$this->assertSame( 'stored', $this->shelf()['state'] );
	}

	public function test_only_administrators_see_the_collections_of_the_account(): void {
		$this->keep();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertSame( 403, $this->call( 'GET', '/redaktion/{home}/ablage' )->get_status() );
		$this->assertSame( 403, $this->call( 'POST', '/redaktion/{home}/ablage', array( 'collection' => 'room-x' ) )->get_status() );
		$this->assertFalse( $this->call( 'GET', '/redaktion/{home}' )->get_data()['shelf']['can_assign'] );
	}

	public function test_switching_off_and_deleting_leave_the_entries_at_fal(): void {
		$this->keep();
		$this->save( array( 'name' => 'Geheim Renamed' ) );
		$this->connect_shelf( 'off' );
		$this->sent = array();
		do_action( Queue::HOOK );
		$this->assertSame( array(), $this->sent );
		$this->assertSame( 'Geheim Presenter', $this->only_character()['name'] );
		$this->assertSame( 1, $this->call( 'GET', '/redaktion/{home}' )->get_data()['shelf']['kept'] );
		wp_delete_post( $this->ids['show'], true );
		$response = $this->call( 'DELETE', '/redaktion/{home}', array( 'confirmed' => true ) );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( array( 'Geheim Renamed' ), $response->get_data()['fal']['names'] );
		$this->assertSame( array(), $this->sent );
		$this->assertCount( 1, $this->people );
	}

	public function test_switching_on_again_brings_everything_up_to_date(): void {
		$this->keep();
		$this->connect_shelf( 'off' );
		$this->save( array( 'name' => 'Geheim Renamed' ) );
		$this->connect_shelf();
		$this->transfer();
		$this->assertSame( 'Geheim Renamed', $this->only_character()['name'] );
		$this->assertCount( 3, $this->rooms );
	}

	public function test_deactivated_people_without_an_entry_stay_here(): void {
		$this->say( 'invented' );
		NewsroomActions::set_staff_active( Actor::real( get_current_user_id() ), $this->ids['member'], false );
		$this->connect_shelf();
		$this->transfer();
		$this->assertSame( array(), $this->people );
		$this->assertSame( 'held', $this->shelf()['state'] );
		$this->assertFalse( Repository::member( $this->ids['member'] )->active );
	}
}
