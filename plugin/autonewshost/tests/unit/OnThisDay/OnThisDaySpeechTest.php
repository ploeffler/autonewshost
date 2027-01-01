<?php
/**
 * Tests for the block of an event of the day.
 *
 * @package Autonewshost
 */

use Autonewshost\OnThisDay\Event;
use Autonewshost\OnThisDay\Speech;
use Brain\Monkey;
use PHPUnit\Framework\TestCase;

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class OnThisDaySpeechTest extends TestCase {

	protected function setUp(): void {
			parent::setUp();
			Monkey\setUp();
	}

	protected function tearDown(): void {
			Monkey\tearDown();
			parent::tearDown();
	}

	public function test_the_block_announces_the_years_names_the_event_and_its_source(): void {
			$event = self::event( 1438 );
			$block = Speech::block( $event, 589 );

			$this->assertStringStartsWith( 'Heute vor 589 Jahren:', $block );
			$this->assertStringContainsString( 'Albrecht II. nimmt die ungarische Krone an.', $block );
			$this->assertStringContainsString( 'Quelle: Wikipedia, Artikel „Albrecht II. (HRR)“.', $block );
	}

	public function test_one_year_and_a_year_before_christ_have_their_own_words(): void {
			$this->assertSame( 'Heute vor einem Jahr', Speech::announcement( 1 ) );
			$this->assertSame( 'Heute vor 2 Jahren', Speech::announcement( 2 ) );
			$this->assertSame( 'Vor mehr als 2100 Jahren', Speech::announcement( 2179, true ) );
	}

	public function test_the_years_of_a_block_are_read_back(): void {
			$this->assertSame( 589, Speech::years_of( Speech::block( self::event( 1438 ), 589 ) ) );
			$this->assertSame( 1, Speech::years_of( Speech::block( self::event( 2026 ), 1 ) ) );
			$this->assertSame( 0, Speech::years_of( 'Ein Block ohne Ankündigung.' ) );
	}

	private static function event( int $year ): Event {
			return new Event(
				1,
				'01-01',
				$year,
				false,
				'Albrecht II. wird in Stuhlweißenburg zum König gewählt.',
				'Albrecht II. nimmt die ungarische Krone an',
				'Albrecht II. (HRR)',
				'https://de.wikipedia.org/wiki/Albrecht_II._%28HRR%29',
				'Politik',
				false,
				true,
				false,
				0,
				'de',
				'Tagesartikel',
				'Wikipedia, CC BY-SA 4.0'
			);
	}
}
