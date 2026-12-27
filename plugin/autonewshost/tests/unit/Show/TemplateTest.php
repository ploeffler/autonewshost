<?php
/**
 * Tests for show templates and the import of old configurations.
 *
 * @package Autonewshost
 */

use Autonewshost\Show\Importer;
use Autonewshost\Show\Template;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class TemplateTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( '__' )->returnArg();
		Functions\when( 'sanitize_text_field' )->alias( static fn( $v ) => trim( (string) preg_replace( '/<[^>]*>/', '', $v ) ) );
		Functions\when( 'sanitize_key' )->alias( static fn( $v ) => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $v ) ) );
		Functions\when( 'sanitize_title' )->alias( static fn( $v ) => trim( (string) preg_replace( '/[^a-z0-9_]+/', '-', strtolower( $v ) ), '-' ) );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function valid( array $override = array() ): array {
		return Template::sanitize(
			array_merge(
				array(
					'title'       => 'News',
					'newsroom_id' => 7,
				),
				$override
			)
		);
	}

	public function test_minimal_template_is_valid(): void {
		$data = $this->valid();
		$this->assertSame( array(), Template::validate( $data ) );
		$this->assertSame( 'auto_rules', $data['approval'] );
		$this->assertSame( 'multiple', $data['min_rating'] );
	}

	public function test_template_without_newsroom_is_rejected(): void {
		$this->assertSame( array( 'The show needs a newsroom.' ), Template::validate( $this->valid( array( 'newsroom_id' => 0 ) ) ) );
	}

	public function test_wrong_values_are_reported(): void {
		$data = $this->valid(
			array(
				'format'     => 'nope',
				'min_rating' => 'held',
				'approval'   => 'never',
				'language'   => 'German',
				'channels'   => array( 'fax' ),
			)
		);
		$this->assertCount( 5, Template::validate( $data ) );
	}

	public function test_length_must_fit_the_format(): void {
		$this->assertCount(
			1,
			Template::validate(
				$this->valid(
					array(
						'format' => 'short',
						'length' => 600,
					)
				)
			)
		);
		$this->assertSame(
			array(),
			Template::validate(
				$this->valid(
					array(
						'format' => 'short',
						'length' => 60,
					)
				)
			)
		);
	}

	public function test_sanitize_cleans_lists(): void {
		$data = $this->valid(
			array(
				'blocked_sources' => array( 'https://www.Example.com/news?x=1', 'example.com', 'no domain', array( 'x' ) ),
				'blocked_terms'   => array( ' <b>Lotto</b> ', 'Lotto', '' ),
				'sections'        => array(
					array(
						'section' => 'Wirtschaft',
						'weight'  => 500,
					),
					array( 'section' => '' ),
					'junk',
				),
				'unknown'         => 'x',
			)
		);
		$this->assertSame( array( 'example.com' ), $data['blocked_sources'] );
		$this->assertSame( array( 'Lotto' ), $data['blocked_terms'] );
		$this->assertSame(
			array(
				array(
					'section' => 'wirtschaft',
					'weight'  => 100,
				),
			),
			$data['sections']
		);
		$this->assertArrayNotHasKey( 'unknown', $data );
	}

	public function test_import_without_show_list(): void {
		$result = Importer::from_config(
			array(
				'title'     => 'PersonalNewsHost',
				'language'  => 'de',
				'max_items' => 5,
				'feeds'     => array( 'https://example.com/rss' ),
				'telegram'  => array( 'enabled' => true ),
			),
			3
		);
		$show   = $result['shows']['main'];
		$this->assertSame( array(), Template::validate( $show ) );
		$this->assertSame( array( 'website', 'telegram' ), $show['channels'] );
		$this->assertSame( array( 'main: "feeds" was not imported.' ), $result['notes'] );
	}

	public function test_import_with_show_list(): void {
		$result = Importer::from_config(
			array(
				'title'         => 'Base',
				'max_items'     => 5,
				'source_policy' => array(
					'blocked_domains'   => array( 'bad.example' ),
					'excluded_keywords' => array(),
				),
				'shows'         => array(
					array(
						'id'    => 'main',
						'title' => 'Newsshow',
					),
					array(
						'id'                      => 'technology',
						'max_items'               => 3,
						'target_duration_seconds' => 10,
						'source_policy'           => array( 'excluded_keywords' => array( 'Lotto' ) ),
					),
					array( 'id' => 'main' ),
				),
			),
			3
		);
		$tech   = $result['shows']['technology'];
		$this->assertSame( array( 'main', 'technology' ), array_keys( $result['shows'] ) );
		$this->assertSame( 'Base', $tech['title'] );
		$this->assertSame( 'short', $tech['format'] );
		$this->assertSame( 30, $tech['length'] );
		$this->assertSame( array( 'bad.example' ), $tech['blocked_sources'] );
		$this->assertSame( array( 'Lotto' ), $tech['blocked_terms'] );
		$this->assertCount( 2, $result['notes'] );
	}
}
