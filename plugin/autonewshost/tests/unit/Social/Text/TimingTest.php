<?php
/**
 * Planned times of posts.
 *
 * @package Autonewshost
 */

use Autonewshost\Social\Text\Timing;
use PHPUnit\Framework\TestCase;

final class TimingTest extends TestCase {

	private function time_of( string $local ): int {
		return ( new DateTimeImmutable( $local, new DateTimeZone( 'Europe/Vienna' ) ) )->getTimestamp();
	}

	private function slot( string $release, array $settings, array $taken = array(), bool $breaking = false ): int {
		return Timing::slot( $this->time_of( $release ), $settings, array_map( array( $this, 'time_of' ), $taken ), new DateTimeZone( 'Europe/Vienna' ), $breaking );
	}

	public function test_delay_and_gap(): void {
		$this->assertSame( $this->time_of( '2026-12-27 12:05' ), $this->slot( '2026-12-27 12:00', array( 'delay' => 5 ) ) );
		$this->assertSame(
			$this->time_of( '2026-12-27 12:30' ),
			$this->slot( '2026-12-27 12:00', array(), array( '2026-12-27 12:15', '2026-12-27 11:50' ) )
		);
	}

	public function test_quiet_hours_over_midnight_and_breaking_news(): void {
		$quiet = array(
			'quiet_from' => '22:00',
			'quiet_to'   => '07:00',
		);
		$this->assertSame( $this->time_of( '2026-12-28 07:00' ), $this->slot( '2026-12-27 23:00', $quiet ) );
		$this->assertSame( $this->time_of( '2026-12-28 07:00' ), $this->slot( '2026-12-28 01:00', $quiet ) );
		$this->assertSame( $this->time_of( '2026-12-28 07:15' ), $this->slot( '2026-12-28 01:00', $quiet, array( '2026-12-28 07:00' ) ) );
		$this->assertSame( $this->time_of( '2026-12-27 21:59' ), $this->slot( '2026-12-27 21:59', $quiet ) );
		$this->assertSame( $this->time_of( '2026-12-27 23:00' ), $this->slot( '2026-12-27 23:00', $quiet, array( '2026-12-27 23:00' ), true ) );
	}
}
