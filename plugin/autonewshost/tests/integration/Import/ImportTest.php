<?php
/**
 * Several pictures or one ZIP at once: checked, matched and taken over.
 *
 * @package Autonewshost
 */

use Autonewshost\Import\Stash;
use Autonewshost\Import\Store;
use Autonewshost\Import\Upload;
use Autonewshost\Import\Zip;
use Autonewshost\Studio\Repository as Studios;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';

/**
 * Only pictures reach the media library, and only those a person placed. A name that asks for a
 * place gets it, everything else stays, and a ZIP cannot do anything a single upload cannot.
 */
class ImportTest extends RestCase {

	private const PATH = '/bilder/import';

	public function tear_down(): void {
		foreach ( (array) glob( Stash::root() . '*', GLOB_ONLYDIR ) as $folder ) {
			if ( is_string( $folder ) ) {
				Stash::remove( basename( $folder ) );
			}
		}
		parent::tear_down();
	}

	private function chief(): int {
		return self::login( 'anh_editor_in_chief', $this->ids['home'], $this->ids['general'] );
	}

	/**
	 * 200 or the status that came instead, with the answer read out.
	 *
	 * @param string              $path   Address under the namespace.
	 * @param array<string,mixed> $body   Fields.
	 * @param array<string,mixed> $files  Files as in $_FILES.
	 * @return array{0:int,1:mixed}
	 */
	private function post( string $path, array $body = array(), array $files = array() ): array {
		$response = $this->call( 'POST', $path, $body, $files );
		return array( $response->get_status(), $response->get_data() );
	}

	/**
	 * Uploaded pictures under the field "files".
	 *
	 * @param array<string,string|null> $pictures Name => content, null for a small picture.
	 * @return array<string,mixed>
	 */
	private function files( array $pictures ): array {
		$files = array(
			'name'     => array(),
			'tmp_name' => array(),
			'size'     => array(),
			'error'    => array(),
			'type'     => array(),
		);
		foreach ( $pictures as $name => $content ) {
			$one                 = self::picture( $name, $content )['file'];
			$files['name'][]     = $one['name'];
			$files['tmp_name'][] = $one['tmp_name'];
			$files['size'][]     = $one['size'];
			$files['error'][]    = $one['error'];
			$files['type'][]     = $one['type'];
		}
		return array( 'files' => $files );
	}

	/**
	 * A ZIP with the given entries.
	 *
	 * @param array<string,string|null> $entries Name => content, null for a small picture.
	 * @return array<string,mixed>
	 */
	private function archive( array $entries ): array {
		$path = wp_tempnam( 'bilder.zip' );
		$zip  = new ZipArchive();
		$zip->open( $path, ZipArchive::OVERWRITE );
		foreach ( $entries as $name => $content ) {
			if ( null === $content ) {
				$picture = self::picture( 'bild.png' )['file'];
				$content = (string) file_get_contents( $picture['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of the test.
			}
			$zip->addFromString( $name, $content );
		}
		$zip->close();
		return array(
			'archive' => array(
				'name'     => 'bilder.zip',
				'tmp_name' => $path,
				'type'     => 'application/zip',
				'size'     => (int) filesize( $path ),
				'error'    => UPLOAD_ERR_OK,
			),
		);
	}

	/**
	 * The fields of an import into a studio, with one source and one set of rights for all.
	 *
	 * @return array<string,string>
	 */
	private function fields(): array {
		return array(
			'group'  => 'studio',
			'source' => 'Own photographs',
			'rights' => 'All rights with the newsroom',
		);
	}

	/**
	 * The places of the pictures of an answer, by their names.
	 *
	 * @param array<string,mixed> $answer Answer.
	 * @return array<string,string>
	 */
	private function places( array $answer ): array {
		$places = array();
		foreach ( (array) ( $answer['files'] ?? array() ) as $file ) {
			$places[ $file['name'] ] = $file['target'];
		}
		return $places;
	}

	/**
	 * The reasons of the refused entries of an answer.
	 *
	 * @param array<string,mixed> $answer Answer.
	 * @return string[]
	 */
	private function reasons( array $answer ): array {
		return array_map( static fn( array $error ): string => (string) $error['reason'], (array) ( $answer['errors'] ?? array() ) );
	}

	public function test_a_picture_with_the_name_of_a_place_is_matched_and_taken_over(): void {
		$this->chief();
		list( $status, $answer ) = $this->post(
			self::PATH,
			array(
				'group'  => 'studio',
				'source' => 'Own photographs',
				'rights' => 'All rights with the newsroom',
			),
			$this->files(
				array(
					'desk.png'   => null,
					'urlaub.png' => null,
				)
			)
		);
		$this->assertSame( 200, $status, (string) wp_json_encode( $answer ) );
		$this->assertSame(
			array(
				'desk.png'   => 'desk',
				'urlaub.png' => '',
			),
			$this->places( $answer )
		);
		$this->assertSame( array(), $answer['errors'] );
		$this->assertArrayHasKey( 'breaking', $answer['targets'] );

		$token              = (string) $answer['token'];
		list( $at, $taken ) = $this->post( self::PATH . '/' . $token . '/uebernehmen' );
		$this->assertSame( 200, $at, (string) wp_json_encode( $taken ) );
		$this->assertCount( 1, $taken['files'] );
		$this->assertSame( 'desk', $taken['files'][0]['target'] );
		$this->assertSame( 'desk.png', $taken['files'][0]['name'] );
		$this->assertSame( 'Own photographs', get_post_meta( (int) $taken['files'][0]['id'], Store::META . '_source', true ) );
		$this->assertSame( 'All rights with the newsroom', get_post_meta( (int) $taken['files'][0]['id'], Store::META . '_rights', true ) );

		// The picture without a name stays, and the import stays open.
		$this->assertCount( 1, $taken['left'] );
		$this->assertSame( 'urlaub.png', $taken['left'][0]['name'] );
		$this->assertNotSame( array(), Stash::read( $token ) );
	}

	public function test_a_picture_without_a_place_can_be_placed_afterwards(): void {
		$this->chief();
		list( , $answer )   = $this->post( self::PATH, array( 'group' => 'studio' ), $this->files( array( 'urlaub.png' => null ) ) );
		$token              = (string) $answer['token'];
		$key                = (string) $answer['files'][0]['key'];
		list( , $assigned ) = $this->post(
			self::PATH . '/' . $token . '/zuordnen',
			array(
				'files' => array( $key => array( 'target' => 'talk' ) ),
			)
		);
		$this->assertSame( 'talk', $assigned['files'][0]['target'] );

		list( , $taken ) = $this->post( self::PATH . '/' . $token . '/uebernehmen' );
		$this->assertSame( 'talk', $taken['files'][0]['target'] );
		$this->assertSame( array(), $taken['left'] );
		// Nothing is left, so the import is gone with its token.
		$this->assertSame( array(), Stash::read( $token ) );
	}

	public function test_two_pictures_cannot_ask_for_the_same_place(): void {
		$this->chief();
		list( , $answer ) = $this->post(
			self::PATH,
			array( 'group' => 'studio' ),
			$this->files(
				array(
					'a.png' => null,
					'b.png' => null,
				)
			)
		);
		$token            = (string) $answer['token'];
		$keys             = array_column( $answer['files'], 'key' );
		list( $status )   = $this->post(
			self::PATH . '/' . $token . '/zuordnen',
			array(
				'files' => array(
					$keys[0] => array( 'target' => 'desk' ),
					$keys[1] => array( 'target' => 'desk' ),
				),
			)
		);
		$this->assertSame( 400, $status );
	}

	public function test_an_unknown_place_is_refused(): void {
		$this->chief();
		list( , $answer ) = $this->post( self::PATH, array( 'group' => 'person' ), $this->files( array( 'a.png' => null ) ) );
		$key              = (string) $answer['files'][0]['key'];
		list( $status )   = $this->post(
			self::PATH . '/' . $answer['token'] . '/zuordnen',
			array(
				'files' => array( $key => array( 'target' => 'desk' ) ),
			)
		);
		// The desk belongs to a studio, not to a person.
		$this->assertSame( 400, $status );
	}

	public function test_a_zip_is_matched_by_the_names_it_holds(): void {
		$this->chief();
		list( $status, $answer ) = $this->post(
			self::PATH,
			array( 'group' => 'studio' ),
			$this->archive(
				array(
					'total.png'        => null,
					'screen-1.png'     => null,
					'Notizen.txt'      => 'Not a picture.',
					'__MACOSX/._x.png' => 'noise',
				)
			)
		);
		$this->assertSame( 200, $status, (string) wp_json_encode( $answer ) );
		$this->assertSame(
			array(
				'total.png'    => 'total',
				'screen-1.png' => 'screen',
			),
			$this->places( $answer )
		);
		$this->assertSame( array( 'not_picture' ), $this->reasons( $answer ) );
	}

	public function test_an_entry_that_leads_out_of_the_folder_does_no_harm(): void {
		$this->chief();
		list( $status, $answer ) = $this->post(
			self::PATH,
			array( 'group' => 'studio' ),
			$this->archive(
				array(
					'../../evil.png' => null,
					'desk.png'       => null,
				)
			)
		);
		$this->assertSame( 200, $status, (string) wp_json_encode( $answer ) );
		$this->assertSame( array( 'desk.png' => 'desk' ), $this->places( $answer ) );
		$this->assertSame( array( 'path' ), $this->reasons( $answer ) );
		$this->assertNotEmpty( $answer['errors'][0]['message'] );
		// Nothing was written next to the folder of the import.
		$this->assertFileDoesNotExist( dirname( Stash::root() ) . '/evil.png' );
	}

	public function test_an_archive_inside_the_archive_is_refused(): void {
		$this->chief();
		list( , $answer ) = $this->post(
			self::PATH,
			array( 'group' => 'studio' ),
			$this->archive(
				array(
					'mehr.zip' => 'PK',
					'desk.png' => null,
				)
			)
		);
		$this->assertSame( array( 'desk.png' => 'desk' ), $this->places( $answer ) );
		$this->assertSame( array( 'archive' ), $this->reasons( $answer ) );
	}

	public function test_an_archive_with_too_many_entries_is_refused(): void {
		$this->chief();
		$entries = array();
		for ( $index = 1; $index <= 41; $index++ ) {
			$entries[ 'bild-' . $index . '.png' ] = null;
		}
		list( $status, $answer ) = $this->post( self::PATH, array( 'group' => 'studio' ), $this->archive( $entries ) );
		$this->assertSame( 400, $status );
		$this->assertStringContainsString( '40', (string) ( $answer['message'] ?? '' ) );
	}

	public function test_noise_in_an_archive_does_not_count_against_the_limit(): void {
		$this->chief();
		$entries = array( 'bilder/' => '' );
		for ( $index = 1; $index <= 40; $index++ ) {
			$entries[ 'bild-' . $index . '.png' ] = null;
		}
		for ( $index = 1; $index <= 5; $index++ ) {
			$entries[ '__MACOSX/bild-' . $index . '.png' ] = 'Begleitdatei';
		}
		list( $status, $answer ) = $this->post( self::PATH, array( 'group' => 'studio' ), $this->archive( $entries ) );
		$this->assertSame( 200, $status, (string) wp_json_encode( $answer ) );
		$this->assertCount( 40, (array) ( $answer['files'] ?? array() ) );
	}

	public function test_an_archive_with_more_entries_than_any_import_needs_is_refused(): void {
		$this->chief();
		$entries = array();
		for ( $index = 1; $index <= 201; $index++ ) {
			$entries[ '__MACOSX/begleit-' . $index . '.txt' ] = 'Begleitdatei';
		}
		$entries['desk.png']     = null;
		list( $status, $answer ) = $this->post( self::PATH, array( 'group' => 'studio' ), $this->archive( $entries ) );
		$this->assertSame( 400, $status );
		$this->assertStringContainsString( '200', (string) ( $answer['message'] ?? '' ) );
	}

	public function test_something_that_is_not_a_picture_is_refused(): void {
		$this->chief();
		list( $status, $answer ) = $this->post(
			self::PATH,
			array( 'group' => 'studio' ),
			$this->files(
				array(
					'desk.png'   => '<?php echo "no picture";',
					'urlaub.png' => 'auch kein Bild',
				)
			)
		);
		$this->assertSame( 400, $status );
		$this->assertStringContainsString( 'JPEG, PNG or WebP', (string) ( $answer['message'] ?? '' ) );
	}

	public function test_a_picture_of_a_person_is_matched_in_its_own_group(): void {
		$this->chief();
		list( , $answer ) = $this->post(
			self::PATH,
			array( 'group' => 'person' ),
			$this->files(
				array(
					'front.png' => null,
					'desk.png'  => null,
				)
			)
		);
		$this->assertSame(
			array(
				'front.png' => 'front',
				'desk.png'  => '',
			),
			$this->places( $answer )
		);
		$this->assertSame( array( 'front', 'side', 'full' ), array_keys( $answer['targets'] ) );
	}

	public function test_the_right_of_the_group_decides(): void {
		self::login( 'anh_editor', $this->ids['home'] );
		list( $status, $answer ) = $this->post( self::PATH, array( 'group' => 'studio' ), $this->files( array( 'desk.png' => null ) ) );
		// The editor may manage the media, but not the studios.
		$this->assertSame( 403, $status, (string) wp_json_encode( $answer ) );
	}

	public function test_a_group_that_does_not_exist_is_refused(): void {
		$this->chief();
		list( $status ) = $this->post( self::PATH, array( 'group' => 'outfit' ), $this->files( array( 'desk.png' => null ) ) );
		$this->assertSame( 400, $status );
	}

	public function test_without_a_group_nothing_is_taken(): void {
		$this->chief();
		list( $status ) = $this->post( self::PATH, array(), $this->files( array( 'desk.png' => null ) ) );
		$this->assertSame( 400, $status );
	}

	public function test_the_token_of_another_person_is_unknown(): void {
		$this->chief();
		list( , $answer ) = $this->post( self::PATH, array( 'group' => 'studio' ), $this->files( array( 'desk.png' => null ) ) );
		$token            = (string) $answer['token'];

		self::login( 'anh_editor_in_chief', $this->ids['home'], $this->ids['general'] );
		list( $status ) = $this->post( self::PATH . '/' . $token . '/uebernehmen' );
		$this->assertSame( 404, $status );
		// The import stays with its owner and is still there.
		$this->assertSame( array(), Stash::read( $token ) );
		$this->assertDirectoryExists( Stash::root() . $token );
	}

	public function test_a_dropped_import_leaves_nothing_behind(): void {
		$this->chief();
		list( , $answer )         = $this->post( self::PATH, array( 'group' => 'studio' ), $this->files( array( 'desk.png' => null ) ) );
		$token                    = (string) $answer['token'];
		list( $status, $dropped ) = $this->post( self::PATH . '/' . $token . '/verwerfen' );
		$this->assertSame( 200, $status );
		$this->assertTrue( $dropped['dropped'] );
		$this->assertSame( array(), Stash::read( $token ) );
		$this->assertDirectoryDoesNotExist( Stash::root() . $token );
	}

	public function test_without_a_login_nothing_is_taken(): void {
		wp_set_current_user( 0 );
		list( $status ) = $this->post( self::PATH, array( 'group' => 'studio' ), $this->files( array( 'desk.png' => null ) ) );
		$this->assertContains( $status, array( 401, 403 ) );
	}

	public function test_the_cleanup_leaves_an_import_that_is_still_running_alone(): void {
		$token  = Stash::token();
		$folder = Stash::make( $token );
		$this->assertNotSame( '', $folder );
		file_put_contents( $folder . '/a1b2c3d4e5f6.png', 'ein Bild' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a file of the test.
		Stash::cleanup();
		$this->assertDirectoryExists( $folder );
	}

	public function test_the_cleanup_removes_a_folder_that_nobody_finished(): void {
		$token  = Stash::token();
		$folder = Stash::make( $token );
		$this->assertNotSame( '', $folder );
		file_put_contents( $folder . '/a1b2c3d4e5f6.png', 'ein Bild' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a file of the test.
		touch( $folder, time() - Stash::TTL - 60 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- a folder of the test.
		Stash::cleanup();
		$this->assertDirectoryDoesNotExist( $folder );
	}

	public function test_a_lie_about_the_size_of_an_entry_does_not_beat_the_total_limit(): void {
		$folder = trailingslashit( get_temp_dir() ) . 'anh-import-luege-' . wp_generate_password( 8, false );
		wp_mkdir_p( $folder );
		$archive = (string) wp_tempnam( 'luege.zip' );
		$zip     = new ZipArchive();
		$zip->open( $archive, ZipArchive::CREATE | ZipArchive::OVERWRITE );
		$zip->addFromString( 'desk.png', str_repeat( 'A', 5000 ) );
		$zip->close();
		// The archive says the entry holds 10 bytes while it holds 5000.
		$raw = (string) file_get_contents( $archive ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of the test.
		foreach ( array( strpos( $raw, "PK\x03\x04" ) + 22, strpos( $raw, "PK\x01\x02" ) + 24 ) as $at ) {
			$raw = substr_replace( $raw, pack( 'V', 10 ), (int) $at, 4 );
		}
		file_put_contents( $archive, $raw ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a file of the test.

		$answer = Zip::unpack( $archive, $folder, 40, Upload::MAX_FILE_BYTES, 100 );

		$this->assertIsArray( $answer );
		$this->assertSame( array(), $answer['files'] );
		$this->assertSame( 'size', $answer['refused'][0]['reason'] ?? '' );
		$this->assertSame( array(), (array) glob( $folder . '/*' ) );
	}

	public function test_the_place_of_the_request_replaces_the_one_the_name_asks_for(): void {
		$this->chief();
		list( , $answer ) = $this->post(
			self::PATH,
			$this->fields(),
			$this->files(
				array(
					'desk.png'  => null,
					'foto1.png' => null,
				)
			)
		);
		$keys             = array_column( $answer['files'], 'key' );
		$token            = (string) $answer['token'];

		list( $status, $taken ) = $this->post(
			self::PATH . '/' . $token . '/uebernehmen',
			array(
				'files' => array(
					$keys[0] => array(
						'target' => 'talk',
						'source' => 'Own photograph of Anna',
					),
					$keys[1] => array( 'target' => 'desk' ),
				),
			)
		);
		$this->assertSame( 200, $status, (string) wp_json_encode( $taken ) );
		$this->assertSame( array( 'talk', 'desk' ), array_column( $taken['files'], 'target' ) );
		$this->assertSame( array(), $taken['left'] );

		$by_place = array_column( $taken['files'], null, 'target' );
		$this->assertSame( 'Own photograph of Anna', get_post_meta( (int) $by_place['talk']['id'], Store::META . '_source', true ) );
		$this->assertSame( 'All rights with the newsroom', get_post_meta( (int) $by_place['talk']['id'], Store::META . '_rights', true ) );
		// The picture without an own source keeps the one of the whole import.
		$this->assertSame( 'Own photographs', get_post_meta( (int) $by_place['desk']['id'], Store::META . '_source', true ) );
	}

	public function test_two_pictures_for_the_same_place_in_the_request_are_refused(): void {
		$this->chief();
		list( , $answer ) = $this->post(
			self::PATH,
			$this->fields(),
			$this->files(
				array(
					'foto1.png' => null,
					'foto2.png' => null,
				)
			)
		);
		$keys             = array_column( $answer['files'], 'key' );
		$token            = (string) $answer['token'];

		list( $status, $refused ) = $this->post(
			self::PATH . '/' . $token . '/uebernehmen',
			array(
				'files' => array(
					$keys[0] => array( 'target' => 'desk' ),
					$keys[1] => array( 'target' => 'desk' ),
				),
			)
		);
		$this->assertSame( 400, $status, (string) wp_json_encode( $refused ) );
		$this->assertStringContainsString( 'place "desk"', (string) ( $refused['message'] ?? '' ) );
		// Nothing was taken, and the pictures stay for a second try.
		$this->assertCount( 2, (array) ( Stash::read( $token )['items'] ?? array() ) );
	}

	public function test_a_place_of_another_group_in_the_request_is_refused(): void {
		$this->chief();
		list( , $answer ) = $this->post( self::PATH, array( 'group' => 'person' ), $this->files( array( 'foto1.png' => null ) ) );
		$key              = (string) $answer['files'][0]['key'];
		$token            = (string) $answer['token'];

		list( $status, $refused ) = $this->post(
			self::PATH . '/' . $token . '/uebernehmen',
			array(
				'files' => array(
					$key => array( 'target' => 'desk' ),
				),
			)
		);
		// The desk belongs to a studio, not to a person.
		$this->assertSame( 400, $status, (string) wp_json_encode( $refused ) );
		$this->assertStringContainsString( 'place "desk"', (string) ( $refused['message'] ?? '' ) );
	}

	/**
	* From the ZIP to the scene of the studio, the way the assistant goes: the pictures may only be
	* taken over with a source and the rights, and the answer says which ones each picture got.
	*/
	public function test_a_zip_of_five_pictures_fills_the_scenes_after_source_and_rights_arrive(): void {
		$this->chief();
		// As the assistant sent it: the two fields beside the scenes were left empty.
		list( , $answer ) = $this->post(
			self::PATH,
			array( 'group' => 'studio' ),
			$this->archive(
				array(
					'total.png'  => null,
					'desk.png'   => null,
					'screen.png' => null,
					'pair.png'   => null,
					'talk.png'   => null,
				)
			)
		);
		$token            = (string) $answer['token'];
		$pictures         = count( $this->attachments() );

		list( $status, $refused ) = $this->post( self::PATH . '/' . $token . '/uebernehmen' );
		$this->assertSame( 400, $status, (string) wp_json_encode( $refused ) );
		$this->assertStringContainsString( 'source', (string) ( $refused['message'] ?? '' ) );
		$this->assertStringContainsString( 'rights', (string) ( $refused['message'] ?? '' ) );
		// Nothing came into the media library, and nothing has to be uploaded again.
		$this->assertCount( $pictures, $this->attachments() );
		$this->assertCount( 5, (array) ( Stash::read( $token )['items'] ?? array() ) );

		list( $at, $taken ) = $this->post(
			self::PATH . '/' . $token . '/uebernehmen',
			array(
				'source' => 'Own photographs',
				'rights' => 'All rights with the newsroom',
			)
		);
		$this->assertSame( 200, $at, (string) wp_json_encode( $taken ) );
		$this->assertCount( 5, $taken['files'] );
		$this->assertSame(
			array( 'total', 'desk', 'screen', 'pair', 'talk' ),
			array_column( $taken['files'], 'target' )
		);

		$scenes = array();
		foreach ( $taken['files'] as $file ) {
			$this->assertSame( 'Own photographs', $file['source'] );
			$this->assertSame( 'All rights with the newsroom', $file['rights'] );
			$scenes[ $file['target'] ] = array(
				'id'     => (int) $file['id'],
				'source' => (string) $file['source'],
				'rights' => (string) $file['rights'],
			);
		}

		// The assistant stores the pictures with what the import answered for them.
		$saved = $this->call( 'POST', '/sendungen/studios/{studio}', array( 'scenes' => $scenes ) );
		$this->assertSame( 200, $saved->get_status(), (string) wp_json_encode( $saved->get_data() ) );
		$studio = Studios::get( (int) $this->ids['studio'] );
		foreach ( $scenes as $scene => $entry ) {
			$this->assertSame( $entry['id'], (int) $studio['scenes'][ $scene ]['id'], $scene );
			$this->assertSame( $entry['source'], (string) $studio['scenes'][ $scene ]['source'], $scene );
			$this->assertSame( $entry['rights'], (string) $studio['scenes'][ $scene ]['rights'], $scene );
		}
	}

	/**
	* The pictures in the media library.
	*
	* @return int[]
	*/
	private function attachments(): array {
		return get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
	}
}
