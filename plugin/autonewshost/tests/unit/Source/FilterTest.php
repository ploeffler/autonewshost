<?php
/**
 * Tests for the filter and the test double.
 *
 * @package Autonewshost
 */

use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\Filter;
use Autonewshost\Source\SourceRef;
use PHPUnit\Framework\TestCase;

final class FilterTest extends TestCase {

	private function source(): ArrayEventSource {
		return new ArrayEventSource(
			array(
				new Event( 1, rating: 'multiple', last_at: 100, post_id: 11, section_path: array( 'News', 'Politik' ), language: 'de' ),
				new Event( 2, rating: 'official', last_at: 200, breaking: true, breaking_at: 200, language: 'en' ),
				new Event( 3, rating: 'contradictory', last_at: 300, post_id: 13, language: 'de' ),
				new Event( 4, rating: 'single', last_at: 50, checked_at: 400, language: 'de' ),
			),
			array( 1 => array( new Claim( 5, 1 ) ) ),
			array( 1 => array( new SourceRef( 9 ) ) )
		);
	}

	/**
	 * Ids of the matching events.
	 */
	private function ids( array $filter, int $since = 0 ): array {
		return array_map( static fn( Event $event ): int => $event->id, $this->source()->events_since( $since, $filter ) );
	}

	public function test_newest_activity_first_and_since(): void {
		$this->assertSame( array( 3, 2, 1, 4 ), $this->ids( array() ) );
		$this->assertSame( array( 3, 4 ), $this->ids( array(), 201 ) );
	}

	public function test_each_filter(): void {
		$this->assertSame( array( 2, 1, 4 ), $this->ids( array( 'until' => 200 ) ) );
		$this->assertSame( array( 1 ), $this->ids( array( 'ressort' => 'Politik' ) ) );
		$this->assertSame( array( 2 ), $this->ids( array( 'language' => 'EN' ) ) );
		$this->assertSame( array( 2, 1 ), $this->ids( array( 'min_rating' => 'multiple' ) ) );
		$this->assertSame( array( 2, 1, 4 ), $this->ids( array( 'min_rating' => 'single' ) ) );
		$this->assertSame( array( 3 ), $this->ids( array( 'ratings' => array( 'contradictory' ) ) ) );
		$this->assertSame( array( 2 ), $this->ids( array( 'breaking' => true ) ) );
		$this->assertSame( array( 3, 1 ), $this->ids( array( 'with_post' => true ) ) );
		$this->assertSame(
			array( 2, 1 ),
			$this->ids(
				array(
					'limit'  => 2,
					'offset' => 1,
				)
			)
		);
	}

	public function test_newsroom_filter_lets_events_without_information_pass(): void {
		$source = new ArrayEventSource(
			array(
				new Event( 1, last_at: 100, newsrooms: array( 7, 8 ) ),
				new Event( 2, last_at: 90, newsrooms: array( 8 ) ),
				new Event( 3, last_at: 80, newsrooms: array() ),
				new Event( 4, last_at: 70 ),
			)
		);
		$ids    = static fn( array $filter ): array => array_map( static fn( Event $event ): int => $event->id, $source->events_since( 0, $filter ) );
		$this->assertSame( array( 1, 4 ), $ids( array( 'newsroom' => 7 ) ) );
		$this->assertSame( array( 1, 2, 4 ), $ids( array( 'newsroom' => '8' ) ) );
		$this->assertSame( array( 1, 2, 3, 4 ), $ids( array( 'newsroom' => 0 ) ) );
	}

	public function test_unknown_minimum_allows_nothing(): void {
		$this->assertSame( array(), $this->ids( array( 'min_rating' => 'typo' ) ) );
		$this->assertSame(
			array(),
			$this->ids(
				array(
					'ratings'    => array( 'contradictory' ),
					'min_rating' => 'single',
				)
			)
		);
	}

	public function test_limit_is_bounded(): void {
		$this->assertSame( Filter::MAX_LIMIT, Filter::from( array( 'limit' => 100000 ) )->limit );
		$this->assertSame( Filter::DEFAULT_LIMIT, Filter::from( array( 'limit' => -1 ) )->limit );
	}

	public function test_single_lookups(): void {
		$source = $this->source();
		$this->assertSame( 2, $source->event( 2 )->id );
		$this->assertNull( $source->event( 99 ) );
		$this->assertSame( 11, $source->post_for( 1 ) );
		$this->assertNull( $source->post_for( 2 ) );
		$this->assertNull( $source->post_for( 99 ) );
		$this->assertCount( 1, $source->claims( 1 ) );
		$this->assertCount( 1, $source->sources( 1 ) );
		$this->assertSame( array(), $source->claims( 2 ) );
	}
}
