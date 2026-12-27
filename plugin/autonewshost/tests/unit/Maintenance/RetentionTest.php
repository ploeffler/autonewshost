<?php
/**
 * Tests for the retention settings.
 *
 * @package Autonewshost
 */

use Autonewshost\Maintenance\Retention;
use PHPUnit\Framework\TestCase;

final class RetentionTest extends TestCase {

	public function test_missing_and_unreadable_values_are_the_defaults(): void {
		$this->assertSame( Retention::DEFAULTS, Retention::sanitize( array() ) );
		$this->assertSame( Retention::DEFAULTS, Retention::sanitize( array( 'jobs_days' => '', 'log_days' => -1, 'other' => 5 ) ) ); // phpcs:ignore WordPress.Arrays
	}

	public function test_zero_keeps_for_ever_and_short_periods_are_raised(): void {
		$result = Retention::sanitize(
			array(
				'jobs_days'         => '0',
				'log_days'          => '1',
				'usage_days'        => 5,
				'unused_media_days' => '90',
			)
		);
		$this->assertSame( array( 'jobs_days' => 0, 'log_days' => 8, 'usage_days' => 62, 'unused_media_days' => 90, 'delete_archived_media' => 0 ), $result ); // phpcs:ignore WordPress.Arrays
	}
}
