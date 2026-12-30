<?php
/**
 * Tests for the facts about the AI providers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Ai;

use Autonewshost\Ai\Providers;
use Autonewshost\Newsdesk\AI\Anthropic;
use Autonewshost\Newsdesk\AI\OpenAI;
use Autonewshost\Newsdesk\AI\OpenHands;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class ProvidersTest extends TestCase {

	private const ROOT = __DIR__ . '/../../../../..';

	/**
	 * Temporary files.
	 *
	 * @var string[]
	 */
	private array $files = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
	}

	protected function tearDown(): void {
		array_map( 'unlink', $this->files );
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * The file as delivered.
	 *
	 * @return array<string,mixed>
	 */
	private static function data(): array {
		return json_decode( (string) file_get_contents( Providers::file() ), true, 32, JSON_THROW_ON_ERROR );
	}

	public function test_the_file_holds_the_five_providers_without_errors(): void {
		foreach ( self::data()['providers'] as $provider ) {
			$this->assertSame( array(), Providers::errors( $provider ), $provider['id'] );
		}
		$this->assertSame( Providers::IDS, array_keys( Providers::all() ) );
		$this->assertCount( count( Providers::IDS ), self::data()['providers'] );
	}

	public function test_every_fact_has_a_source_and_a_day(): void {
		foreach ( Providers::all() as $id => $provider ) {
			$this->assertSame( Providers::FACTS, array_keys( $provider['facts'] ), $id );
			foreach ( $provider['facts'] as $key => $fact ) {
				$this->assertStringStartsWith( 'https://', $fact['source'], "$id $key" );
				$this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\d$/', $fact['checked'], "$id $key" );
			}
		}
	}

	public function test_one_provider_and_an_unknown_one(): void {
		$this->assertSame( 'OpenAI', Providers::get( 'openai' )['name'] );
		$this->assertNull( Providers::get( 'mistral' ) );
		$this->assertNull( Providers::get( '' ) );
	}

	public function test_the_models_and_addresses_are_those_of_the_connections(): void {
		$this->assertSame( Anthropic::fields()['model'][2], Providers::get( 'anthropic' )['facts']['model']['value']['id'] );
		$this->assertSame( OpenAI::fields()['model'][2], Providers::get( 'openai' )['facts']['model']['value']['id'] );
		$this->assertSame( OpenHands::fields()['base_url'][2], Providers::get( 'openhands' )['facts']['base_url']['value'] );
	}

	public function test_the_free_model_of_openhands_is_preselected(): void {
		$facts = Providers::get( 'openhands' )['facts'];
		$this->assertContains( $facts['model']['value']['id'], $facts['free']['value']['models'] );
		$this->assertSame( array( 'texts', 'videos' ), $facts['coverage']['value'] );
	}

	public function test_missing_parts_are_refused(): void {
		$good = self::data()['providers'][0];
		foreach ( Providers::FACTS as $key ) {
			$bad = $good;
			unset( $bad['facts'][ $key ] );
			$this->assertSame( array( $key . ': missing' ), Providers::errors( $bad ) );
			foreach ( array( 'value', 'text', 'source', 'checked', 'status' ) as $part ) {
				$bad = $good;
				unset( $bad['facts'][ $key ][ $part ] );
				$this->assertCount( 1, Providers::errors( $bad ), "$key $part" );
			}
		}
		$bad = $good;
		unset( $bad['name'] );
		$this->assertSame( array( 'name' ), Providers::errors( $bad ) );
	}

	/**
	 * Values that must not get through.
	 *
	 * @return array<string,array{string,string,mixed}>
	 */
	public static function bad_values(): array {
		return array(
			'http address'           => array( 'key_url', 'value', 'http://example.org/' ),
			'script address'         => array( 'key_url', 'value', 'javascript:alert(1)' ),
			'address with a user'    => array( 'base_url', 'value', 'https://api.openai.com@example.org/' ),
			'address with a port'    => array( 'base_url', 'value', 'https://example.org:8443/' ),
			'address with a quote'   => array( 'credit_url', 'value', 'https://example.org/"onclick' ),
			'address with a newline' => array( 'credit_url', 'value', "https://example.org/\n" ),
			'address without a host' => array( 'base_url', 'value', 'https://localhost/' ),
			'http source'            => array( 'free', 'source', 'http://example.org/' ),
			'day that is none'       => array( 'eu', 'checked', '2026-02-30' ),
			'other status'           => array( 'eu', 'status', 'vielleicht' ),
			'text with markup'       => array( 'eu', 'text', 'Ja <script>' ),
			'unknown coverage'       => array( 'coverage', 'value', array( 'pictures' ) ),
			'no coverage'            => array( 'coverage', 'value', array() ),
			'negative amount'        => array( 'minimum', 'value', array( 'usd' => -1 ) ),
			'amount as text'         => array( 'minimum', 'value', array( 'usd' => '5' ) ),
			'free without a model'   => array(
				'free',
				'value',
				array(
					'kind'   => 'models',
					'models' => array(),
				),
			),
			'model with a space'     => array(
				'model',
				'value',
				array(
					'id'         => 'a b',
					'input_usd'  => 1,
					'output_usd' => 1,
				),
			),
			'credit without a plan'  => array(
				'subscription',
				'value',
				array(
					'included' => true,
					'plans'    => array(),
				),
			),
			'unknown rule'           => array( 'eu', 'value', array( 'rule' => 'all' ) ),
		);
	}

	public function test_bad_values_are_refused(): void {
		foreach ( self::bad_values() as $name => list( $key, $part, $value ) ) {
			$bad                           = self::data()['providers'][0];
			$bad['facts'][ $key ][ $part ] = $value;
			$this->assertSame( array( $key . ': ' . $part ), Providers::errors( $bad ), $name );
		}
	}

	public function test_only_valid_providers_get_through(): void {
		$data                       = self::data();
		$data['providers'][0]['id'] = 'mistral';
		unset( $data['providers'][1]['facts']['model'] );
		$data['providers'][] = 'text';
		$data['providers'][] = $data['providers'][2];
		$this->assertSame( array( 'openai', 'gemini', 'openrouter' ), array_keys( Providers::parse( $data ) ) );

		$bad                       = self::data()['providers'][0];
		$bad['facts']['affiliate'] = $bad['facts']['key_url'];
		$this->assertSame( array( 'affiliate: unknown fact' ), Providers::errors( $bad ) );
	}

	public function test_another_schema_or_a_broken_file_gives_nothing(): void {
		$data = self::data();
		$this->assertSame( array(), Providers::parse( array( 'schema' => 2 ) + $data ) );
		$this->assertSame( array(), Providers::parse( array( 'schema' => 1 ) ) );
		$this->assertSame( array(), Providers::parse( null ) );
	}

	public function test_the_page_fits_the_file(): void {
		list( $code, $output ) = $this->script( '--check' );
		$this->assertSame( 0, $code, $output );
	}

	public function test_the_check_notices_a_change_and_writing_repairs_it(): void {
		$data                                     = self::data();
		$data['providers'][1]['facts']['minimum'] = array(
			'value' => array( 'usd' => 7.5 ),
			'text'  => 'Zeile | mit [Link](https://example.org) und *Stern*',
		) + $data['providers'][1]['facts']['minimum'];
		$file                                     = $this->temporary( json_encode( $data, JSON_THROW_ON_ERROR ) );
		$page                                     = $this->temporary( (string) file_get_contents( self::ROOT . '/docs/ki-anbieter.md' ) );
		$options                                  = '--data ' . escapeshellarg( $file ) . ' --page ' . escapeshellarg( $page );

		$before = file_get_contents( $page );
		$this->assertSame( 1, $this->script( "--check $options" )[0] );
		$this->assertSame( $before, file_get_contents( $page ), 'The check must not write.' );

		$this->assertSame( 0, $this->script( $options )[0] );
		$this->assertSame( 0, $this->script( "--check $options" )[0] );
		$after = (string) file_get_contents( $page );
		$this->assertStringContainsString( '7,50 USD', $after );
		$this->assertStringContainsString( 'Zeile \| mit \[Link\](https://example.org) und \*Stern\*', $after );
		$this->assertStringContainsString( '## Angaben ändern', $after );
	}

	public function test_a_page_without_marks_stays_as_it_is(): void {
		$page                  = $this->temporary( "# Seite\n" );
		list( $code, $output ) = $this->script( '--page ' . escapeshellarg( $page ) );
		$this->assertSame( 1, $code );
		$this->assertStringContainsString( 'Markierungen', $output );
		$this->assertSame( "# Seite\n", file_get_contents( $page ) );
	}

	/**
	 * Runs bin/ki-anbieter.py.
	 *
	 * @param string $options Options, already escaped.
	 * @return array{int,string} Exit code and output.
	 */
	private function script( string $options ): array {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Runs the script of this repository.
		exec( 'python3 ' . escapeshellarg( self::ROOT . '/bin/ki-anbieter.py' ) . " $options 2>&1", $lines, $code );
		return array( $code, implode( "\n", $lines ) );
	}

	/**
	 * A temporary file with this content.
	 *
	 * @param string $content Content.
	 */
	private function temporary( string $content ): string {
		$file          = (string) tempnam( sys_get_temp_dir(), 'anh' );
		$this->files[] = $file;
		file_put_contents( $file, $content );
		return $file;
	}
}
