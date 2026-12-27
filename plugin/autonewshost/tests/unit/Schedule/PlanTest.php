<?php
/**
 * Unit tests of the schedule times.
 *
 * @package Autonewshost
 */

use Autonewshost\Schedule\Plan;
use Brain\Monkey;
use PHPUnit\Framework\TestCase;

// phpcs:disable Squiz.Commenting.FunctionComment.Missing

class PlanTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Monkey\Functions\stubTranslationFunctions();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function slots( array $data, string $from, string $to ): array {
		$zone = new DateTimeZone( 'Europe/Vienna' );
		return array_map(
			static fn( int $slot ): string => ( new DateTimeImmutable( '@' . $slot ) )->setTimezone( $zone )->format( 'm-d H:i T' ),
			Plan::slots( Plan::sanitize( $data ), $zone, ( new DateTimeImmutable( $from, $zone ) )->getTimestamp(), ( new DateTimeImmutable( $to, $zone ) )->getTimestamp() )
		);
	}

	public function test_fixed_times_weekdays_and_exceptions(): void {
		// 2027-01-04 is a Monday.
		$plan = array(
			'times'      => array( '18:00', '07:00' ),
			'weekdays'   => array( 1, 2, 3 ),
			'exceptions' => array( '2027-01-05' ),
		);
		$this->assertSame(
			array( '01-04 07:00 CET', '01-04 18:00 CET', '01-06 07:00 CET' ),
			$this->slots( $plan, '2027-01-04 00:00', '2027-01-06 17:59' )
		);
	}

	public function test_fixed_time_keeps_its_wall_clock_across_the_time_change(): void {
		$this->assertSame(
			array( '03-27 07:00 CET', '03-28 07:00 CEST' ),
			$this->slots( array( 'times' => array( '07:00' ) ), '2027-03-27 00:00', '2027-03-28 23:00' )
		);
	}

	public function test_time_skipped_or_doubled_by_the_time_change_counts_once(): void {
		$plan = array( 'times' => array( '02:30' ) );
		$this->assertSame( array( '03-28 03:30 CEST' ), $this->slots( $plan, '2027-03-28 00:00', '2027-03-28 23:00' ) );
		$this->assertCount( 1, $this->slots( $plan, '2027-10-31 00:00', '2027-10-31 23:00' ) );
	}

	public function test_interval_within_a_window_covers_the_doubled_hour(): void {
		$plan = array(
			'interval' => 60,
			'from'     => '01:00',
			'to'       => '03:00',
		);
		$this->assertSame(
			array( '10-31 01:00 CEST', '10-31 02:00 CEST', '10-31 02:00 CET', '10-31 03:00 CET' ),
			$this->slots( $plan, '2027-10-31 00:00', '2027-10-31 23:00' )
		);
	}

	public function test_disabled_schedule_has_no_slots(): void {
		$plan = array(
			'enabled' => false,
			'times'   => array( '07:00' ),
		);
		$this->assertSame( array(), $this->slots( $plan, '2027-01-04 00:00', '2027-01-05 00:00' ) );
	}

	public function test_validation(): void {
		$good = array(
			'title' => 'Daily',
			'times' => array( '07:00' ),
		);
		$this->assertSame( array(), Plan::validate( Plan::sanitize( $good ) ) );
		$bad = array(
			'title'      => '',
			'times'      => array( '24:00' ),
			'interval'   => 1,
			'weekdays'   => array( 8 ),
			'exceptions' => array( '2027-02-30' ),
		);
		$this->assertCount( 5, Plan::validate( Plan::sanitize( $bad ) ) );
	}
}
