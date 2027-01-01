<?php
/**
 * Tests for reading an import and for the answer of a public source.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying\Tests;

use Autonewshost\Saying\Endpoints;
use Autonewshost\Saying\Import;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

if ( ! class_exists( 'WP_Error', false ) ) {
	/**
	 * What the code under test hands back on a wrong input; the unit tests run without WordPress.
	 */
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
	final class WpError {

		/**
		 * Constructor.
		 *
		 * @param string $code    Code.
		 * @param string $message Message.
		 * @param mixed  $data    Data.
		 */
		public function __construct( private readonly string $code = '', private readonly string $message = '', private readonly mixed $data = null ) {}

		public function get_error_code(): string {
			return $this->code;
		}

		public function get_error_message(): string {
			return $this->message;
		}
	}

	class_alias( WpError::class, 'WP_Error' );
}

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class ImportTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( '__' )->returnArg();
		Functions\when( 'wp_strip_all_tags' )->returnArg();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_one_saying_per_line(): void {
		$read = Import::parse( "# meine Sammlung\nDer frühe Vogel fängt den Wurm.\n\nMorgenstund hat Gold im Mund.\n", 'text' );
		$this->assertIsArray( $read );
		$this->assertCount( 2, $read['items'] );
		$this->assertSame( 'Morgenstund hat Gold im Mund.', $read['items'][1]['text'] );
		$this->assertSame( 0, $read['skipped'] );
	}

	public function test_a_line_that_is_no_saying_is_skipped(): void {
		$read = Import::parse( "Ok\nDer frühe Vogel fängt den Wurm.\n", 'text' );
		$this->assertIsArray( $read );
		$this->assertCount( 1, $read['items'] );
		$this->assertSame( 1, $read['skipped'] );
	}

	public function test_a_csv_file_carries_date_and_explanation(): void {
		$read = Import::parse( "text;datum;erklaerung\nRegnet es im März, wird es nass.;01.03.;Alte Wetterregel.\n", 'csv' );
		$this->assertIsArray( $read );
		$this->assertSame( '03-01', $read['items'][0]['day'] );
		$this->assertSame( 'Alte Wetterregel.', $read['items'][0]['note'] );
	}

	public function test_a_csv_file_with_commas(): void {
		$read = Import::parse( "Der frühe Vogel fängt den Wurm.,12-24,Weihnachten\n", 'csv' );
		$this->assertIsArray( $read );
		$this->assertSame( '12-24', $read['items'][0]['day'] );
	}

	public function test_a_fortune_file_splits_at_the_percent_line_and_leaves_out_authors(): void {
		$body = "Der frühe Vogel fängt den Wurm.\n-- Konfuzius\n%\nMorgenstund hat Gold im Mund.\n%\n";
		$read = Import::parse( $body, 'fortune' );
		$this->assertIsArray( $read );
		$this->assertCount( 2, $read['items'] );
		$this->assertSame( 'Der frühe Vogel fängt den Wurm.', $read['items'][0]['text'] );
	}

	public function test_a_file_of_another_kind_is_refused(): void {
		$this->assertInstanceOf( \WP_Error::class, Import::parse( 'egal', 'pdf' ) );
		$this->assertInstanceOf( \WP_Error::class, Import::parse( "  \n ", 'text' ) );
	}

	public function test_a_json_answer_of_a_source_is_read(): void {
		$this->assertSame( array( 'Regnet es im März, wird es nass.' ), Endpoints::read( Endpoints::BAUERNREGELN, '{"text":"Regnet es im März, wird es nass."}' ) );
		$this->assertSame( array( 'Eins.', 'Zwei.' ), Endpoints::read( Endpoints::INSULT, '["Eins.","Zwei."]' ) );
		$this->assertSame( array( 'Aus einer Liste.' ), Endpoints::read( Endpoints::INSULT, '{"data":[{"text":"Aus einer Liste."}]}' ) );
	}

	public function test_a_plain_text_answer_of_a_source_is_read(): void {
		$this->assertSame( array( 'Eins.', 'Zwei.' ), Endpoints::read( Endpoints::BAUERNREGELN, "Eins.\nZwei.\n" ) );
		$this->assertSame( array(), Endpoints::read( Endpoints::BAUERNREGELN, '<html><body>Fehler</body></html>' ) );
	}

	public function test_the_address_of_a_source_is_built_from_its_settings(): void {
		$endpoints = new Endpoints();
		$this->assertSame( 'https://bauernregeln-api.de/heute?format=json', $endpoints->url( Endpoints::BAUERNREGELN, array() ) );
		$this->assertSame(
			'https://beleidigungs-api.de/ch/humorvoll/all?format=json',
			$endpoints->url(
				Endpoints::INSULT,
				array(
					'dialect' => 'ch',
					'style'   => 'humorvoll',
				)
			)
		);
	}
}
