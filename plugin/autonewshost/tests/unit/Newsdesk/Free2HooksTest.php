<?php
namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\Display\Limits;
use Autonewshost\Newsdesk\Publish\Publisher;
use PHPUnit\Framework\TestCase;

/**
 * Free 2.0 filter hooks: the defaults must not change behaviour.
 */
final class Free2HooksTest extends TestCase {
	protected function setUp(): void {
		anh_nd_test_reset();
	}

	public function test_source_weight_defaults_to_one(): void {
		$this->assertSame( 1.0, Limits::source_weight( 5 ) );
	}

	public function test_source_weight_can_be_filtered(): void {
		$GLOBALS['anh_nd_test_filters']['anh_nd_source_weight'][] = static fn( $w, $id ) => 2.5;
		$this->assertSame( 2.5, Limits::source_weight( 5 ) );
	}

	public function test_minimum_media_default_skips_a_single_outlet(): void {
		$event = array( 'publisher_count' => 1, 'rating' => 'single', 'breaking' => false );
		$this->assertSame( 'skip', Publisher::decide( $event, array(), 'publish', 2, 'h', 1 ) );
	}

	public function test_source_counts_filter_can_raise_the_count(): void {
		$GLOBALS['anh_nd_test_filters']['anh_nd_source_counts_in_section'][] = static fn( $count, $event ) => 3;
		$event = array( 'publisher_count' => 1, 'rating' => 'single', 'breaking' => false );
		$this->assertNotSame( 'skip', Publisher::decide( $event, array(), 'publish', 2, 'h', 1 ) );
	}
}
