<?php
/**
 * Characters of fal go into the team, pictures of a collection into a studio.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\Importer;
use Autonewshost\Fal\Takeover;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Redaktion\Areas;
use Autonewshost\Staff\Presenters;
use Autonewshost\Studio\Repository as Studios;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once __DIR__ . '/FalAnswers.php';

class FalTakeoverTest extends RestCase {

	use FalAnswers;

	private const PICTURE = 'https://v3.fal.media/files/%s.png';

	public function set_up(): void {
		parent::set_up();
		self::login( 'administrator' );
		$this->connect_fal();
	}

	private static function urls( string ...$names ): array {
		return array_map( static fn( string $name ): string => sprintf( self::PICTURE, $name ), $names );
	}

	private function take( array $input = array() ): WP_REST_Response {
		return $this->call(
			'POST',
			'/fal/figuren/char-1',
			$input + array(
				'newsroom_id' => '{home}',
				'name'        => 'Mira',
				'appearance'  => 'Graue Haare',
				'images'      => self::urls( 'a', 'b' ),
				'first'       => self::urls( 'b' )[0],
				'confirmed'   => true,
			)
		);
	}

	private function take_from_collection( array $input = array() ): WP_REST_Response {
		return $this->call(
			'POST',
			'/fal/sammlungen/col-1',
			$input + array(
				'member'    => $this->ids['member'],
				'pictures'  => array(
					array(
						'id'     => 'as-1',
						'cursor' => '',
					),
				),
				'confirmed' => true,
			)
		);
	}

	private function use_in_studio( array $input = array() ): WP_REST_Response {
		return $this->call(
			'POST',
			'/fal/studios/{studio}',
			$input + array(
				'slot'       => 'background',
				'source'     => 'fal.ai',
				'rights'     => 'Eigenes Konto',
				'collection' => 'col-1',
				'picture'    => 'as-1',
				'confirmed'  => true,
			)
		);
	}

	private static function pictures(): int {
		return count( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => -1, 'meta_key' => Importer::META ) ) ); // phpcs:ignore
	}

	private function assert_error( int $status, string $text, WP_REST_Response $response ): void {
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertStringContainsString( $text, $response->get_data()['message'] );
	}

	public function test_a_character_with_several_pictures_becomes_a_presenter_and_stays_without_fal(): void {
		$response = $this->take();
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$member = Repository::member( $response->get_data()['member'] );
		$this->assertSame( array( 'Mira', 'presenter', $this->ids['home'] ), array( $member->name, $member->role, $member->newsroom_id ) );
		$this->assertSame( 'Graue Haare', Presenters::appearance( $member->id ) );
		$this->assertCount( 2, $member->images );
		$origin = get_post_meta( $member->images[0], Importer::META, true );
		$this->assertSame( array( 'character', 'char-1', self::urls( 'b' )[0] ), array( $origin['kind'], $origin['id'], $origin['url'] ), 'the chosen first picture' );
		$this->assertEqualsWithDelta( time(), $origin['at'], 10 );

		// Fal is gone: connection deleted, every request fails.
		$this->answers = array( 'fal' => array( 404, '' ) );
		foreach ( Connections::all() as $connection ) {
			Connections::delete( $connection->id );
		}
		$this->assertCount( 2, Repository::member( $member->id )->images );
		foreach ( $member->images as $image ) {
			$this->assertFileExists( get_attached_file( $image ) );
			$this->assertStringStartsWith( home_url(), wp_get_attachment_url( $image ) );
		}
		$this->assertSame( array(), $this->orders, 'an import starts no model' );
		$this->assertSame( array(), preg_grep( '#^(GET |POST https://mcp\.fal\.ai/)#', $this->requests, PREG_GREP_INVERT ), 'an import only reads' );
	}

	public function test_getting_a_character_again_shows_changes_and_overwrites_nothing(): void {
		$id     = $this->take()->get_data()['member'];
		$before = Repository::member( $id );

		$this->characters = array( array( 'description' => 'Rote Jacke' ) + self::figure( 'char-1', 'Mira Neu', array( 'b', 'c' ) ) );
		$this->assertSame( 'Mira Beispiel', $this->call( 'GET', '/fal/figuren/char-1' )->get_data()['name'], 'kept for a short time' );
		$data = $this->call( 'GET', '/fal/figuren/char-1?fresh=1' )->get_data();
		$this->assertSame( $id, $data['members'][0]['id'] );
		$this->assertSame(
			array(
				'name'        => array( 'Mira Beispiel', 'Mira Neu' ),
				'description' => array( 'Kurze graue Haare, blaue Jacke', 'Rote Jacke' ),
				'new'         => self::urls( 'c' ),
				'gone'        => 1,
			),
			$data['members'][0]['changes']
		);
		$this->assertEquals( $before, Repository::member( $id ) );

		// Only what is chosen is added; b is there already and is not loaded again.
		$response = $this->call(
			'POST',
			'/fal/figuren/char-1',
			array(
				'member'    => $id,
				'images'    => self::urls( 'b', 'c' ),
				'confirmed' => true,
			)
		);
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$after = Repository::member( $id );
		$this->assertSame( array( 'Mira', $before->newsroom_id ), array( $after->name, $after->newsroom_id ) );
		$this->assertSame( 'Graue Haare', Presenters::appearance( $id ) );
		$this->assertSame( $before->images, array_slice( $after->images, 0, 2 ) );
		$this->assertCount( 3, $after->images );
		$this->assertSame( 3, self::pictures() );
	}

	public function test_an_existing_member_keeps_voice_and_days(): void {
		$id     = (int) $this->ids['member'];
		$before = Repository::member( $id );
		Presenters::save( $id, 'Alt', array( 1, 2 ) );
		$response = $this->call(
			'POST',
			'/fal/figuren/char-1',
			array(
				'member'     => $id,
				'name'       => 'Neuer Name',
				'appearance' => 'Neu',
				'images'     => self::urls( 'a' ),
				'confirmed'  => true,
			)
		);
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$after = Repository::member( $id );
		$this->assertSame( array( 'Neuer Name', $before->voice, $before->role, $before->biography, $before->duties ), array( $after->name, $after->voice, $after->role, $after->biography, $after->duties ) );
		if ( 'presenter' === $before->role ) {
			$this->assertSame( array( 'Neu', array( 1, 2 ) ), array( Presenters::appearance( $id ), Presenters::weekdays( $id ) ) );
		}
	}

	public function test_a_picture_of_a_collection_becomes_the_background_and_stays_without_fal(): void {
		$list = $this->call( 'GET', '/fal/sammlungen' )->get_data();
		$this->assertSame( array( 'col-1' ), array_column( $list['items'], 'id' ), 'those of characters are left out' );
		$page = $this->call( 'GET', '/fal/sammlungen/col-1' )->get_data();
		$this->assertSame( array( 'as-1' ), array_column( $page['items'], 'id' ), 'no videos, no other servers' );
		$this->assertSame( 'page-2', $page['cursor'] );
		$this->assertSame( '', $this->call( 'GET', '/fal/sammlungen/col-1?cursor=page-2' )->get_data()['cursor'] );

		$shows    = array_keys( Studios::shows_of( $this->ids['studio'] ) );
		$response = $this->use_in_studio( array( 'cursor' => 'page-2' ) );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$studio = Studios::get( $this->ids['studio'] );
		$this->assertSame( array( 'fal.ai', 'Eigenes Konto' ), array( $studio['media']['background']['source'], $studio['media']['background']['rights'] ) );
		$this->assertNotEmpty( $shows );
		$this->assertSame( $shows, array_keys( Studios::shows_of( $this->ids['studio'] ) ), 'the shows keep the studio' );

		$this->answers = array( 'fal' => array( 404, '' ) );
		$this->assertFileExists( get_attached_file( $studio['media']['background']['id'] ) );
	}

	public function test_pictures_of_a_collection_are_added_to_a_person_and_nothing_else_changes(): void {
		$id     = (int) $this->ids['member'];
		$before = Repository::member( $id );
		$look   = Presenters::appearance( $id );
		// On the second page there is another picture.
		$this->answers = array(
			'cursor=page-2' => array( 200, array( 'assets' => array( self::asset( 'as-9', 'image', self::urls( 's9' )[0] ) ) ) ),
		);
		$response      = $this->take_from_collection(
			array(
				'name'       => 'Neuer Name',
				'appearance' => 'Neu',
				'first'      => 'as-9',
				'pictures'   => array(
					array( 'id' => 'as-1' ),
					array(
						'id'     => 'as-9',
						'cursor' => 'page-2',
					),
				),
			)
		);
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( $id, $response->get_data()['member'] );
		$after = Repository::member( $id );
		$this->assertCount( count( $before->images ) + 2, $after->images );
		$this->assertSame( array( $before->name, $before->voice, $before->role, $before->biography, $before->duties, $look ), array( $after->name, $after->voice, $after->role, $after->biography, $after->duties, Presenters::appearance( $id ) ) );

		// The origin stays with the pictures and the person.
		$origin = get_post_meta( $after->images[0], Importer::META, true );
		$this->assertSame( array( 'collection', 'as-9', 'col-1', self::urls( 's9' )[0] ), array( $origin['kind'], $origin['id'], $origin['collection'], $origin['url'] ), 'the chosen first picture' );
		$pictures = get_post_meta( $id, Takeover::META, true )['pictures'];
		$this->assertSame( $after->images[0], $pictures['as-9'] );
		$this->assertContains( $pictures['as-1'], $after->images );

		// Fal is gone.
		$this->answers = array( 'fal' => array( 404, '' ) );
		foreach ( Connections::all() as $connection ) {
			Connections::delete( $connection->id );
		}
		foreach ( Repository::member( $id )->images as $image ) {
			$this->assertFileExists( get_attached_file( $image ) );
		}
		$this->assertSame( array(), $this->orders, 'starts no model' );
	}

	public function test_the_same_picture_is_not_stored_twice(): void {
		$this->take_from_collection();
		$images = Repository::member( $this->ids['member'] )->images;
		$this->assertSame( 200, $this->take_from_collection()->get_status() );
		$this->assertSame( $images, Repository::member( $this->ids['member'] )->images );
		$this->assertSame( 1, self::pictures() );

		$this->use_in_studio();
		$this->assertSame( 200, $this->use_in_studio( array( 'slot' => 'logo' ) )->get_status() );
		$media = Studios::get( $this->ids['studio'] )['media'];
		$this->assertSame( $media['background']['id'], $media['logo']['id'] );
		$this->assertSame( 2, self::pictures(), 'one for the person, one for the studio' );
	}

	public function test_character_and_collection_of_one_person_do_not_overwrite_each_other(): void {
		$id = $this->take()->get_data()['member'];
		$this->assertSame( 200, $this->take_from_collection( array( 'member' => $id ) )->get_status() );
		$member = $this->call( 'GET', '/fal/figuren/char-1' )->get_data()['members'][0];
		$this->assertSame( array( $id, self::urls( 'c' ), 0 ), array( $member['id'], $member['changes']['new'], $member['changes']['gone'] ) );
		$this->call(
			'POST',
			'/fal/figuren/char-1',
			array(
				'member'    => $id,
				'images'    => self::urls( 'c' ),
				'confirmed' => true,
			)
		);
		$this->assertSame( array( 'as-1' ), array_keys( get_post_meta( $id, Takeover::META, true )['pictures'] ) );
		$this->assertCount( 4, Repository::member( $id )->images );
	}

	public function test_a_picture_of_a_collection_becomes_a_new_presenter(): void {
		$response = $this->take_from_collection(
			array(
				'member'      => 0,
				'newsroom_id' => $this->ids['home'],
				'name'        => 'Lio',
				'appearance'  => 'Locken',
			)
		);
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$member = Repository::member( $response->get_data()['member'] );
		$this->assertSame( array( 'Lio', 'presenter', 'Locken', 1 ), array( $member->name, $member->role, Presenters::appearance( $member->id ), count( $member->images ) ) );
	}

	public function test_wrong_choices_from_a_collection_load_nothing(): void {
		$before = Repository::member( $this->ids['member'] )->images;
		$many   = array_map( static fn( int $n ): array => array( 'id' => "as-$n" ), range( 1, 9 ) );
		$this->assert_error( 400, 'Confirm', $this->take_from_collection( array( 'confirmed' => false ) ) );
		$this->assert_error( 400, 'at least one', $this->take_from_collection( array( 'pictures' => array() ) ) );
		$this->assert_error( 400, 'at most 8', $this->take_from_collection( array( 'pictures' => $many ) ) );
		$this->assert_error(
			400,
			'needs a name',
			$this->take_from_collection(
				array(
					'member'      => 0,
					'newsroom_id' => $this->ids['home'],
				)
			)
		);
		$this->assert_error( 400, 'does not exist', $this->take_from_collection( array( 'member' => 999999 ) ) );
		$this->assertSame( array(), $this->requests, 'fal is not even asked' );
		// A video, a picture of another server, an unknown one: all or nothing.
		foreach ( array( 'as-2', 'as-3', 'as-7' ) as $id ) {
			$this->assertSame( 404, $this->take_from_collection( array( 'pictures' => array( array( 'id' => 'as-1' ), array( 'id' => $id ) ) ) )->get_status() );
		}
		$this->answers = array( 'files/s1.png' => array( 404, '' ) );
		$this->assert_error( 400, 'HTTP 404', $this->take_from_collection() );
		$this->assertSame( 0, self::pictures() );
		$this->assertSame( $before, Repository::member( $this->ids['member'] )->images );
	}

	public function test_a_logo_from_fal_is_switched_on(): void {
		$this->assertSame( 200, $this->use_in_studio( array( 'slot' => 'logo' ) )->get_status() );
		$this->assertSame( 'own', Studios::get( $this->ids['studio'] )['logo_mode'] );
	}

	public function test_nothing_is_loaded_without_consent_rights_or_a_known_target(): void {
		$this->assert_error( 400, 'Confirm', $this->take( array( 'confirmed' => false ) ) );
		$this->assert_error(
			400,
			'newsroom',
			$this->call(
				'POST',
				'/fal/figuren/char-1',
				array(
					'newsroom_id' => 999999,
					'name'        => 'X',
					'confirmed'   => true,
				)
			)
		);
		$this->assert_error( 400, 'Confirm', $this->use_in_studio( array( 'confirmed' => false ) ) );
		$this->assert_error( 400, 'Source and rights', $this->use_in_studio( array( 'rights' => ' ' ) ) );
		$this->assert_error( 400, 'Choose where', $this->use_in_studio( array( 'slot' => 'jingle' ) ) );
		$this->assertSame( 404, $this->use_in_studio( array( 'picture' => 'as-2' ) )->get_status() );
		$this->assertSame( 404, $this->call( 'POST', '/fal/studios/{show}', array() )->get_status() );
		$this->assertSame( 404, $this->call( 'GET', '/fal/figuren/unknown' )->get_status() );
		$this->assertSame( array(), preg_grep( '/fal\.media/', $this->requests ) );
	}

	public function test_other_pictures_of_the_media_library_are_not_accepted_as_pictures_from_fal(): void {
		$other = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->assertSame( 404, $this->use_in_studio( array( 'attachment' => $other ) )->get_status() );
	}

	public function test_a_foreign_address_is_refused(): void {
		$this->assert_error( 400, 'no longer belongs', $this->take( array( 'images' => array( 'https://evil.example.org/a.png' ) ) ) );
		foreach ( array( 'http://v3.fal.media/a.png', 'https://fal.media.example.org/a.png', 'https://evilfal.media/a.png', 'https://user@fal.media/a.png', 'https://fal.media:8443/a.png', 'https://example.org/fal.media/a.png', 'fal.media/a.png', 'https://queue.fal.run/a.png' ) as $url ) {
			$this->assertFalse( Importer::allowed( $url ), $url );
			$this->assertWPError( Importer::add( $url, array(), 'x', 0 ) );
		}
		$this->assertTrue( Importer::allowed( 'https://fal.media/a.png' ) );
		$this->assertTrue( Importer::allowed( 'https://v3b.fal.media/files/a.png' ) );
		$this->assertSame( array(), preg_grep( '/example|media/', $this->requests ) );
	}

	public function test_a_redirect_is_followed_inside_fal_only(): void {
		$this->answers = array( 'files/a.png' => array( 302, '', array( 'location' => 'https://evil.example.org/a.png' ) ) );
		$this->assert_error( 400, 'only loaded from fal.media', $this->take() );
		$this->assertSame( array(), preg_grep( '/evil/', $this->requests ) );
		$this->assertSame( 0, self::pictures() );

		$this->answers = array( 'files/a.png' => array( 302, '', array( 'location' => '/files/moved.png' ) ) );
		$this->assertSame( 200, $this->take()->get_status() );
		$this->assertContains( 'GET https://v3.fal.media/files/moved.png', $this->requests );

		$this->answers = array( 'files/loop.png' => array( 302, '', array( 'location' => '/files/loop.png' ) ) );
		$this->assertStringContainsString( 'redirects', Importer::add( sprintf( self::PICTURE, 'loop' ), array(), 'x', 0 )->get_error_message() );
	}

	/**
	 * @dataProvider bad_pictures
	 */
	public function test_a_bad_picture_leaves_nothing_behind( $answer, string $text ): void {
		$this->answers = array( 'files/b.png' => is_callable( $answer ) ? $answer() : $answer );
		$count         = count( Repository::staff( $this->ids['home'], null, false ) );
		$this->assert_error( 400, $text, $this->take() );
		$this->assertSame( 0, self::pictures(), 'the first picture was fine and is deleted again' );
		$this->assertCount( $count, Repository::staff( $this->ids['home'], null, false ) );
	}

	private static function gif(): string {
		ob_start();
		imagegif( imagecreatetruecolor( 20, 20 ) );
		return (string) ob_get_clean();
	}

	public static function bad_pictures(): array {
		return array(
			'type by content' => array( array( 200, '<svg xmlns="http://www.w3.org/2000/svg"/>', array( 'content-type' => 'image/png' ) ), 'JPEG, PNG or WebP' ),
			'gif'             => array( static fn(): array => array( 200, self::gif() ), 'JPEG, PNG or WebP' ),
			'empty'           => array( array( 200, '' ), 'JPEG, PNG or WebP' ),
			'too large'       => array( static fn(): array => array( 200, str_repeat( 'x', Importer::MAX_BYTES + 1 ) ), 'larger than 20 MB' ),
			'timeout'         => array( static fn(): WP_Error => new WP_Error( 'http_request_failed', 'Operation timed out' ), 'Operation timed out' ),
			'gone'            => array( array( 404, '' ), 'HTTP 404' ),
		);
	}

	public function test_a_large_picture_is_scaled_down(): void {
		$this->answers = array( 'files/big.png' => array( 200, self::png( 3000, 1500 ) ) );
		$id            = Importer::add( sprintf( self::PICTURE, 'big' ), array( 'kind' => 'collection' ), 'Groß', 0 );
		$this->assertIsInt( $id );
		$size = getimagesize( get_attached_file( $id ) );
		$this->assertSame( array( 2048, 1024 ), array( $size[0], $size[1] ) );
	}

	public function test_lists_have_pages_and_a_short_cache(): void {
		$this->characters = array_map( static fn( int $n ): array => self::figure( "char-$n", "Figur $n", array( "p$n" ) ), range( 1, 30 ) );
		// Without MCP, which is asked again each time, the public API is asked no more than before.
		$api   = fn(): array => preg_grep( '#https://api\.fal\.ai/#', $this->requests );
		$first = $this->call( 'GET', '/fal/figuren' )->get_data();
		$this->assertCount( 24, $first['items'] );
		$this->assertTrue( $first['more'] );
		$second = $this->call( 'GET', '/fal/figuren?page=2' )->get_data();
		$this->assertCount( 6, $second['items'] );
		$this->assertFalse( $second['more'] );
		$this->assertCount( 2, $api() );
		$this->assertSame( 'Figur 30', $this->call( 'GET', '/fal/figuren/char-30' )->get_data()['name'] );
		$this->assertCount( 2, $api(), 'answered from the cache' );
		$this->call( 'GET', '/fal/figuren?fresh=1' );
		$this->assertCount( 3, $api() );
	}

	public function test_errors_of_fal_are_explained_and_the_key_is_never_shown(): void {
		$this->answers = array( 'assets' => array( 403, array( 'error' => array( 'message' => 'Key fal-secret-123:abcdef refused' ) ) ) );
		$this->assert_error( 503, '"Assets"', $this->call( 'GET', '/fal/figuren' ) );
		$this->answers = array( 'assets' => array( 500, array( 'error' => array( 'message' => 'Key fal-secret-123:abcdef broken' ) ) ) );
		$response      = $this->call( 'GET', '/fal/sammlungen' );
		$this->assert_error( 503, 'broken', $response );
		$this->answers = array( 'assets' => new WP_Error( 'http_request_failed', 'timed out' ) );
		$this->assert_error( 503, 'timed out', $this->call( 'GET', '/fal/figuren' ) );
		$this->assertStringNotContainsString( 'fal-secret', wp_json_encode( array( $response->get_data(), $this->call( 'GET', '/fal' )->get_data() ) ) );
	}

	public function test_only_administrators_may_look_and_take_over(): void {
		$this->assertArrayHasKey( 'fal', Areas::of_user( get_current_user_id() ) );
		self::login( 'anh_operator', $this->ids['home'] );
		$this->assertArrayNotHasKey( 'fal', Areas::of_user( get_current_user_id() ) );
		$this->assertSame( 403, $this->call( 'GET', '/fal/figuren' )->get_status() );
		$this->assertSame( 403, $this->take()->get_status() );
		$this->assertSame( 403, $this->take_from_collection()->get_status() );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertSame( 403, $this->take()->get_status() );
		$this->assertSame( 403, $this->take_from_collection()->get_status() );
		$this->assertSame( 403, $this->use_in_studio()->get_status() );
		$this->assertSame( array(), $this->requests );
	}

	public function test_without_a_connection_there_is_no_way_in_and_every_route_refuses(): void {
		foreach ( Connections::all() as $connection ) {
			Connections::delete( $connection->id );
		}
		$this->assertFalse( $this->call( 'GET', '/fal' )->get_data()['connected'] );
		$this->assertArrayNotHasKey( 'fal', Areas::of_user( get_current_user_id() ) );
		$this->assert_error( 503, 'no fal connection', $this->call( 'GET', '/fal/figuren' ) );
		$this->assert_error( 503, 'no fal connection', $this->take_from_collection() );
		$this->assert_error( 503, 'no fal connection', $this->use_in_studio() );
	}
}
