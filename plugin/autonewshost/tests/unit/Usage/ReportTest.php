<?php
/**
 * Numbers Cross-Source Fact Check reports.
 *
 * @package Autonewshost
 */

use Autonewshost\Usage\Report;
use PHPUnit\Framework\TestCase;

/**
 * Only the own part of the figures is read, and missing figures are no error.
 */
class UsageReportTest extends TestCase {

	public function test_own_figures(): void {
		$days = array();
		$call = static function ( int $asked ) use ( &$days ): array {
			$days[] = $asked;
			return array(
				'autonewshost' => array(
					'calls'  => 3,
					'usd'    => 0.25,
					'tokens' => 900,
				),
				'other'        => array( 'calls' => 50 ),
			);
		};
		$this->assertSame(
			array(
				'calls'  => 3,
				'usd'    => 0.25,
				'tokens' => 900,
			),
			Report::factchecker( 30, $call )
		);
		$this->assertSame( array( 30 ), $days );
	}

	public function test_nothing_counted_and_no_interface(): void {
		$this->assertSame( 0, Report::factchecker( 1, static fn(): array => array() )['calls'] );
		$this->assertNull( Report::factchecker( 1, static fn() => null ) );
		$this->assertNull( Report::factchecker( 1 ) );
	}
}
