<?php
/**
 * Tests for the number of years a block announces.
 *
 * @package Autonewshost
 */

use Autonewshost\OnThisDay\Event;
use Autonewshost\OnThisDay\Years;
use Brain\Monkey;
use PHPUnit\Framework\TestCase;

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class YearsTest extends TestCase {

	protected function setUp(): void {
			parent::setUp();
			Monkey\setUp();
	}

	protected function tearDown(): void {
			Monkey\tearDown();
			parent::tearDown();
	}

	public function test_the_years_are_the_difference_of_the_calendar_years(): void {
			$event = self::event( '01-01', 1438 );
			$this->assertSame( 589, Years::since( $event, self::at( '2027-01-01 00:00:30' ) ) );
	}

	public function test_the_anniversary_that_is_still_ahead_counts_one_year_less(): void {
			$event = self::event( '03-05', 1900 );
			$this->assertSame( 126, Years::since( $event, self::at( '2027-01-01 12:00:00' ) ) );
			$this->assertSame( 127, Years::since( $event, self::at( '2027-03-05 08:00:00' ) ) );
	}

	public function test_a_leap_day_counts_as_the_twenty_eighth_in_a_year_without_one(): void {
			$event = self::event( '02-29', 1988 );
			$this->assertSame( 39, Years::since( $event, self::at( '2027-02-28 23:59:30' ) ) );
			$this->assertSame( 39, Years::since( $event, self::at( '2027-03-01 00:00:30' ) ) );
			$this->assertSame( 4, Years::since( self::event( '02-29', 2024 ), self::at( '2028-02-29 00:00:10' ) ) );
	}

	public function test_the_day_after_midnight_is_the_new_day(): void {
			$event = self::event( '12-31', 1999 );
			$this->assertSame( 26, Years::since( $event, self::at( '2026-12-30 23:59:59' ) ) );
			$this->assertSame( 27, Years::since( $event, self::at( '2026-12-31 00:00:01' ) ) );
	}

	public function test_a_year_before_christ_is_counted_without_a_year_zero(): void {
			$event = new Event( 1, '01-01', 153, true );
			$this->assertSame( 2179, Years::since( $event, self::at( '2027-01-01 06:00:00' ) ) );
	}

	public function test_round_anniversaries(): void {
			$this->assertTrue( Years::round( 100 ) );
			$this->assertTrue( Years::round( 250 ) );
			$this->assertTrue( Years::round( 75 ) );
			$this->assertFalse( Years::round( 0 ) );
			$this->assertFalse( Years::round( 73 ) );
	}

	private static function event( string $day, int $year ): Event {
			return new Event( 1, $day, $year );
	}

	private static function at( string $time ): \DateTimeImmutable {
			return new \DateTimeImmutable( $time, new \DateTimeZone( 'Europe/Vienna' ) );
	}
}
