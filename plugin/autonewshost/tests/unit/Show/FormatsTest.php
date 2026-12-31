<?php
/**
 * Tests for the format catalogue.
 *
 * @package Autonewshost
 */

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
}
