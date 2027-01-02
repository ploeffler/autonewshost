<?php

/**
 * Tests for the format catalogue.
 *
 * @package Autonewshost
 */

use Autonewshost\Selection\Sources;
use Autonewshost\Show\Formats;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class FormatsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( '__' )->returnArg();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_all_shipped_formats_are_valid(): void {
		// A shipped format of a show type without news names the source its component brings.
		$this->source( array() );
		$read = Formats::read();
		$this->assertGreaterThanOrEqual( 3, count( $read ) );
		$this->assertSame( array(), Formats::validate( $read ) );
		$this->assertCount( count( $read ), Formats::load() );
	}

	public function test_there_is_a_breaking_format(): void {
		$this->assertSame( 'breaking', Formats::load()['breaking']['kind'] );
	}

	public function test_fields_of_a_discussion_are_checked(): void {
		$format = Formats::load()['discussion'];
		foreach ( array(
			array( 'focus' => 'maybe' ),
			array( 'positions' => '2' ),
			array( 'defaults' => array( 'unknown' => 1 ) ),
			array( 'segments' => array_merge( array( array( 'type' => 'intro', 'insert' => 'desk' ) ), $format['segments'] ) ), // phpcs:ignore WordPress.Arrays
		) as $wrong ) {
			$this->assertCount( 1, Formats::validate_format( $wrong + $format ) );
		}
		$this->assertFalse( Formats::has_focus( $format, '' ) );
		$this->assertTrue( Formats::has_focus( $format, 'verkehr' ) );
		$this->assertTrue( Formats::has_focus( Formats::load()['theme'], '' ) );
		$this->assertFalse( Formats::has_focus( Formats::load()['main'], 'verkehr' ) );
	}

	public function test_number_of_presenters(): void {
		$formats = Formats::load();
		$this->assertSame(
			array(
				'analysis'   => 2,
				'breaking'   => 1,
				'discussion' => 4,
				'main'       => 2,
				'press'      => 2,
				'short'      => 1,
				'talk'       => 2,
				'theme'      => 2,
				'weekly'     => 2,
			),
			array_map( static fn( array $format ): int => Formats::presenters( $format )['max'], $formats )
		);
		$main = $formats['main'];
		unset( $main['presenters'] );
		$this->assertSame( array(), Formats::validate_format( $main ) );
		$this->assertSame( 1, Formats::presenters( $main )['max'] );
		foreach ( array( 2, array( 'max' => 2 ), array( 'min' => 3, 'max' => 2 ) ) as $wrong ) { // phpcs:ignore WordPress.Arrays
			$this->assertCount( 1, Formats::validate_format( array( 'presenters' => $wrong ) + $main ) );
		}
	}

	public function test_duplicate_id_is_reported(): void {
		$main   = Formats::load()['main'];
		$errors = Formats::validate(
			array(
				'a.json' => $main,
				'b.json' => $main,
			)
		);
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'b.json: Duplicate format id', $errors[0] );
	}

	public function test_unknown_segment_type_is_reported(): void {
		$format                        = Formats::load()['main'];
		$format['segments'][0]['type'] = 'weather';
		$this->assertSame( array( 'Unknown segment type "weather".' ), Formats::validate_format( $format ) );
	}

	public function test_broken_format_lists_every_problem(): void {
		$this->assertCount( 6, Formats::validate_format( array() ) );
	}

	public function test_wrong_duration_order_is_reported(): void {
		$format                    = Formats::load()['main'];
		$format['duration']['min'] = 1000;
		$this->assertCount( 1, Formats::validate_format( $format ) );
	}
	public function test_shipped_formats_all_tell_stories_of_the_newsdesk(): void {
		foreach ( Formats::load() as $id => $format ) {
			$this->assertSame( Sources::STORIES, Formats::source( $format ), $id );
			$this->assertSame( 'stories', Formats::section( $format ), $id );
			$this->assertTrue( Formats::uses_stories( $format ), $id );
			$this->assertSame( array(), Formats::hidden( $format ), $id );
		}
	}

	public function test_an_unknown_source_is_reported(): void {
		$format           = Formats::load()['main'];
		$format['source'] = 'gibtsnicht';
		$this->assertSame( array( 'Unknown source of the material.' ), Formats::validate_format( $format ) );
		$this->assertSame( Sources::STORIES, Formats::source( $format ), 'Without a known source the newsdesk counts.' );
	}

	public function test_a_format_with_its_own_source_needs_the_block_of_that_source(): void {
		$format = $this->saying();
		$this->assertSame( array(), Formats::validate_format( $format ) );
		$this->assertSame( 'saying', Formats::source( $format ) );
		$this->assertSame( 'saying', Formats::section( $format ) );
		$this->assertFalse( Formats::uses_stories( $format ) );
		$this->assertContains( 'saying', Formats::segment_types() );

		unset( $format['segments'][1] );
		$this->assertSame( array( 'The format has no segment of type "saying" for its source.' ), Formats::validate_format( $format ) );
	}

	public function test_the_partner_format_tells_what_a_partner_delivered(): void {
		$this->source( array() );
		$format = Formats::load()['partner'];

		$this->assertSame( array(), Formats::validate( array( 'partner' => $format ) ) );
		$this->assertSame( 'partner', Formats::source( $format ) );
		$this->assertSame( 'partner', Formats::section( $format ) );
		$this->assertFalse( Formats::uses_stories( $format ) );
		$this->assertContains( 'partner', Formats::segment_types() );
		$this->assertSame( 'Partner newsroom', Formats::label( $format ) );
		$this->assertSame( 1, Formats::presenters( $format )['max'] );
	}

	public function test_a_source_needs_a_block_of_its_own(): void {
		$this->source( array( 'section' => 'intro' ) );

		$format           = Formats::load()['main'];
		$format['source'] = 'saying';

		$this->assertSame( array( 'Unknown source of the material.' ), Formats::validate_format( $format ) );
	}

	public function test_a_source_the_newsdesk_already_fills_is_left_out(): void {
		$this->source( array( 'section' => 'stories' ) );
		$this->assertNull( Sources::get( 'saying' ) );
	}

	public function test_fields_of_a_show_can_be_switched_off(): void {
		$format           = Formats::load()['main'];
		$format['fields'] = array(
			'min_rating' => false,
			'sections'   => false,
		);

		$this->assertSame( array(), Formats::validate_format( $format ) );
		$this->assertSame( array( 'min_rating', 'sections' ), Formats::hidden( $format ) );
		$this->assertFalse( Formats::shows( $format, 'min_rating' ) );
		$this->assertTrue( Formats::shows( $format, 'focus' ) );
	}

	public function test_fields_may_only_name_fields_of_a_show(): void {
		$format           = Formats::load()['main'];
		$format['fields'] = array( 'gibtsnicht' => false );

		$this->assertCount( 1, Formats::validate_format( $format ) );
	}

	public function test_fields_are_switched_off_with_false_only(): void {
		$format           = Formats::load()['main'];
		$format['fields'] = array( 'min_rating' => 'nein' );

		$this->assertCount( 1, Formats::validate_format( $format ) );
	}

	public function test_a_format_can_come_from_a_component(): void {
		Functions\when( 'apply_filters' )->alias(
			static function ( string $tag, $value ) {
				return 'anh_show_formats' === $tag ? array( 'saying' => array( 'id' => 'saying' ) ) + (array) $value : $value;
			}
		);

		$this->assertArrayHasKey( 'saying', Formats::load() );
	}

	/**
	 * A format of a show type without news, with a block for its own source.
	 *
	 * @return array<string,mixed>
	 */
	private function saying(): array {
		$this->source( array() );
		return array(
			'id'        => 'saying',
			'title'     => 'Spruch des Tages',
			'kind'      => 'regular',
			'duration'  => array(
				'target' => 30,
				'min'    => 15,
				'max'    => 45,
			),
			'max_items' => 1,
			'source'    => 'saying',
			'segments'  => array(
				array( 'type' => 'intro' ),
				array( 'type' => 'saying' ),
				array( 'type' => 'outro' ),
			),
		);
	}

	/**
	 * Registers a source with the filter.
	 *
	 * @param array<string,mixed> $extra Fields of the source besides the material.
	 */
	private function source( array $extra ): void {
		Functions\when( 'apply_filters' )->alias(
			static function ( string $tag, $value ) use ( $extra ) {
				if ( 'anh_show_sources' !== $tag ) {
					return $value;
				}
				return array(
					'saying'      => $extra + array(
						'section'  => 'saying',
						'label'    => 'Spruch des Tages',
						'material' => static fn(): array => array(),
					),
					'weather'     => $extra + array(
						'section'  => 'weather',
						'label'    => 'Wetterbericht',
						'material' => static fn(): array => array(),
					),
					'on_this_day' => $extra + array(
						'section'  => 'on_this_day',
						'label'    => 'Heute vor … Jahren',
						'material' => static fn(): array => array(),
					),
					'partner'     => $extra + array(
						'section'  => 'partner',
						'label'    => 'Partnerredaktion',
						'material' => static fn(): array => array(),
					),
				);
			}
		);
	}
}
