<?php
/**
 * When an edition is due.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsletter\Week;
use PHPUnit\Framework\TestCase;

final class WeekTest extends TestCase {

	public function test_slot_is_the_last_time_of_the_schedule_that_has_passed(): void {
		$zone = new DateTimeZone( 'Europe/Vienna' );
		$at   = static fn( string $time ): DateTimeImmutable => new DateTimeImmutable( $time, $zone );
		// 2 January 2026 was a Friday.
		$this->assertEquals( $at( '2026-01-02 16:00' ), Week::slot( $at( '2026-01-02 16:00' ), 5, '16:00' ) );
		$this->assertEquals( $at( '2025-12-26 16:00' ), Week::slot( $at( '2026-01-02 15:59' ), 5, '16:00' ) );
		$this->assertEquals( $at( '2026-01-02 16:00' ), Week::slot( $at( '2026-01-05 09:00' ), 5, '16:00' ) );
		$this->assertSame( '2026-W01', Week::key( $at( '2026-01-02 16:00' ) ) );
		$this->assertSame( '2026-W01', Week::key( $at( '2025-12-29 08:00' ) ) );
	}
}
