<?php
/**
 * The places of an import and what an archive may bring.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Unit\Import;

use Autonewshost\Import\Targets;
use Autonewshost\Import\Upload;
use Autonewshost\Import\Zip;
use Autonewshost\Roles\Capabilities;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class TargetsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_the_groups_are_a_studio_and_a_person(): void {
		$this->assertTrue( Targets::exists( Targets::STUDIO ) );
		$this->assertTrue( Targets::exists( Targets::PERSON ) );
		$this->assertFalse( Targets::exists( 'outfit' ) );
		$this->assertSame( '', Targets::capability( 'outfit' ) );
		$this->assertSame( array(), Targets::of( 'outfit' ) );
	}

	public function test_each_group_has_its_right(): void {
		$this->assertSame( Capabilities::MANAGE_STUDIO, Targets::capability( Targets::STUDIO ) );
		$this->assertSame( Capabilities::MANAGE_STAFF, Targets::capability( Targets::PERSON ) );
	}

	public function test_the_scenes_of_a_studio_are_the_fixed_names(): void {
		$this->assertSame( array( 'total', 'desk', 'screen', 'pair', 'talk', 'round', 'close', 'breaking' ), Targets::keys( Targets::STUDIO ) );
		$this->assertSame( array( 'front', 'side', 'full' ), Targets::keys( Targets::PERSON ) );
	}

	public function test_the_catalogue_names_the_right_of_each_group(): void {
		$all = Targets::catalogue();
		$this->assertSame( Capabilities::MANAGE_STUDIO, $all[ Targets::STUDIO ]['capability'] );
		$this->assertSame( 'desk', array_keys( $all[ Targets::STUDIO ]['targets'] )[1] );
		$this->assertNotSame( '', $all[ Targets::PERSON ]['targets']['front'] );
	}

	public function test_a_missing_place_is_refused_by_the_import(): void {
		$this->assertSame( '', Targets::describe( Targets::STUDIO, 'outfit' ) );
	}

	public function test_every_text_of_a_place_stands_in_the_source_as_its_own_call(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 3 ) . '/src/Import/Targets.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of the test.
		foreach ( array_keys( Targets::catalogue() ) as $group ) {
			foreach ( Targets::of( $group ) as $target => $text ) {
				$this->assertNotSame( '', $text, $group . '/' . $target );
				$this->assertStringContainsString( "'" . $text . "'", $source, $group . '/' . $target );
			}
		}
	}

	public function test_a_place_is_taken_once_and_the_rest_stays(): void {
		$items   = array(
			array( 'name' => 'desk.png' ),
			array( 'name' => 'desk-2.png' ),
			array( 'name' => 'urlaub.png' ),
		);
		$matched = Upload::match( $items, Targets::STUDIO );
		$this->assertSame( 'desk', $matched[0]['target'] );
		$this->assertSame( '', $matched[1]['target'] );
		$this->assertSame( 'Another picture already takes this place.', $matched[1]['note'] );
		$this->assertSame( '', $matched[2]['target'] );
		$this->assertSame( '', $matched[2]['note'] );
	}

	public function test_many_files_of_a_request_are_read_one_by_one(): void {
		$files = array(
			'name'     => array( 'desk.png', 'talk.png' ),
			'tmp_name' => array( '/tmp/a', '/tmp/b' ),
			'size'     => array( 10, 20 ),
			'error'    => array( UPLOAD_ERR_OK, UPLOAD_ERR_OK ),
		);
		$this->assertCount( 2, Upload::sent( $files ) );
		$this->assertSame( 'talk.png', Upload::sent( $files )[1]['name'] );
		$this->assertSame(
			array(),
			Upload::sent(
				array(
					'name'  => 'desk.png',
					'error' => UPLOAD_ERR_NO_FILE,
				)
			)
		);
	}

	public function test_an_entry_that_leads_out_of_the_folder_is_refused(): void {
		$this->assertSame( Zip::PATH, Zip::refusal( '../../evil.png' ) );
		$this->assertSame( Zip::PATH, Zip::refusal( '/etc/passwd.png' ) );
		$this->assertSame( Zip::PATH, Zip::refusal( 'c:\\bilder\\desk.png' ) );
		$this->assertSame( Zip::PATH, Zip::refusal( "desk\0.png" ) );
		$this->assertSame( '', Zip::refusal( 'bilder/desk.png' ) );
	}

	public function test_an_archive_inside_the_archive_is_refused(): void {
		$this->assertSame( Zip::ARCHIVE, Zip::refusal( 'bilder.zip' ) );
		$this->assertSame( Zip::ARCHIVE, Zip::refusal( 'bilder.TAR.GZ' ) );
		$this->assertSame( Zip::ARCHIVE, Zip::refusal( 'texte.odt' ) );
	}

	public function test_something_that_is_not_a_picture_is_refused(): void {
		$this->assertSame( Zip::NOT_PICTURE, Zip::refusal( 'liesmich.txt' ) );
		$this->assertSame( Zip::NOT_PICTURE, Zip::refusal( 'ohne-ende' ) );
	}

	public function test_the_noise_of_an_archive_is_ignored(): void {
		$this->assertTrue( Zip::noise( 'bilder/' ) );
		$this->assertTrue( Zip::noise( '__MACOSX/' ) );
		$this->assertTrue( Zip::noise( '__MACOSX/desk.png' ) );
		$this->assertTrue( Zip::noise( 'bilder/.DS_Store' ) );
		$this->assertFalse( Zip::noise( 'bilder/desk.png' ) );
	}
}
