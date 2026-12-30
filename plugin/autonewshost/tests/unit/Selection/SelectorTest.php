<?php
/**
 * Tests for the selection of stories.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsroom\Newsroom;
use Autonewshost\Selection\Item;
use Autonewshost\Selection\Selection;
use Autonewshost\Selection\Selector;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class SelectorTest extends TestCase {

	private const NOW = 1800000000;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubs(
			array(
				'__'                => static fn( $text ) => $text,
				'wp_strip_all_tags' => static fn( $text ) => preg_replace( '/<[^>]*>/', '', $text ),
				'sanitize_title'    => static fn( $text ) => strtolower( str_replace( ' ', '-', $text ) ),
				'wp_parse_url'      => static fn( $url ) => preg_match( '#^https?://([^/]+)#', $url, $m ) ? $m[1] : null,
			)
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * An event that passes the default rules; 25 words, so 16 seconds.
	 *
	 * @param int                 $id     Id.
	 * @param array<string,mixed> $fields Other constructor arguments.
	 */
	private static function event( int $id, array $fields = array() ): Event {
		return new Event(
			...array_merge(
				array(
					'id'              => $id,
					'title'           => "Meldung {$id} Titel hier",
					'summary'         => trim( str_repeat( 'Wort ', 21 ) ),
					'status'          => 'checked',
					'rating'          => 'multiple',
					'last_at'         => self::NOW - 1000 + $id,
					'post_id'         => 1000 + $id,
					'publisher_count' => 2,
					'section_path'    => array( 'Politik' ),
					'language'        => 'de',
				),
				$fields
			)
		);
	}

	/**
	 * 30 events: every rule is hit by at least one of them.
	 *
	 * @return Event[]
	 */
	private static function thirty(): array {
		$special = array(
			1  => array( 'post_id' => 0 ),
			2  => array( 'status' => 'held' ),
			3  => array( 'language' => 'en' ),
			4  => array( 'section_path' => array( 'Sport' ) ),
			5  => array( 'rating' => 'single' ),
			6  => array( 'rating' => 'contradictory' ),
			7  => array( 'rating' => 'unverifiable' ),
			8  => array( 'title' => 'Das Lottoziehung Ergebnis' ),
			9  => array( 'last_at' => self::NOW + 60 ),
			10 => array( 'last_at' => self::NOW - 3 * 86400 ),
			11 => array(
				'breaking'     => true,
				'breaking_at'  => self::NOW - 500,
				'section_path' => array( 'Wirtschaft' ),
			),
			12 => array( 'rating' => 'official' ),
		);
		$events  = array();
		for ( $id = 1; $id <= 30; $id++ ) {
			$fields        = $special[ $id ] ?? array();
			$fields       += array( 'section_path' => array( $id > 20 ? 'Wirtschaft' : 'Politik' ) );
			$events[ $id ] = self::event( $id, $fields );
		}
		return array_values( $events );
	}

	private static function show( array $fields = array() ): array {
		return array_merge(
			array(
				'id'            => 5,
				'newsroom_id'   => 0,
				'language'      => 'de_AT',
				'sections'      => array(
					array(
						'section' => 'wirtschaft',
						'weight'  => 1,
					),
					array(
						'section' => 'politik',
						'weight'  => 3,
					),
				),
				'blocked_terms' => array( 'lotto' ),
			),
			$fields
		);
	}

	private static function select( array $show, array $events, array $used = array(), array $claims = array(), array $sources = array(), ?Newsroom $newsroom = null, int $videos = 0 ): Selection {
		$selector = new Selector(
			new ArrayEventSource( $events, $claims, $sources ),
			static fn(): array => $used,
			static fn() => $newsroom
		);
		return $selector->select( $show, new DateTimeImmutable( '@' . self::NOW ), $videos );
	}

	/**
	 * @return int[]
	 */
	private static function ids( Selection $selection ): array {
		return array_map( static fn( Item $item ): int => $item->event->id, $selection->items );
	}

	/**
	 * @return array<int,string>
	 */
	private static function reasons( Selection $selection ): array {
		$reasons = array();
		foreach ( $selection->skipped as $reason ) {
			$reasons[ $reason->event_id ] = $reason->code;
		}
		return $reasons;
	}

	public function test_thirty_events_give_a_fixed_order(): void {
		$selection = self::select( self::show(), self::thirty() );
		// Breaking first, then six places Politik and one Wirtschaft (weights 3:1).
		$this->assertSame( array( 11, 12, 20, 19, 18, 17, 16, 30 ), self::ids( $selection ) );
		$events = self::thirty();
		shuffle( $events );
		$this->assertSame( self::ids( $selection ), self::ids( self::select( self::show(), $events ) ) );
	}

	/**
	 * A newsroom with an orientation.
	 *
	 * @param string $first    Topics first.
	 * @param string $excluded Topics never.
	 */
	private static function newsroom( string $first = '', string $excluded = '' ): Newsroom {
		return new Newsroom(
			3,
			'',
			'Lokal',
			'',
			array(),
			'de',
			array(
				'topics_first' => $first,
				'topics_never' => $excluded,
			)
		);
	}

	public function test_topics_first_come_right_after_breaking_news(): void {
		$show   = self::show( array( 'newsroom_id' => 3 ) );
		$events = self::thirty();
		$plain  = self::ids( self::select( $show, $events ) );
		$this->assertSame( $plain, self::ids( self::select( $show, $events, newsroom: self::newsroom() ) ) );

		$events[] = self::event( 31, array( 'title' => 'Neue Donaubrücke', 'last_at' => self::NOW - 5000 ) ); // phpcs:ignore WordPress.Arrays
		$events[] = self::event( 32, array( 'title' => 'Donau über die Ufer', 'rating' => 'single' ) ); // phpcs:ignore WordPress.Arrays
		$result   = self::select( $show, $events, newsroom: self::newsroom( "Kultur\ndonau" ) );
		$this->assertSame( array( 11, 31, 12 ), array_slice( self::ids( $result ), 0, 3 ) );
		$this->assertSame( 'rating', self::reasons( $result )[32], 'The minimum rating counts for them too.' );
		$this->assertNotContains( 31, self::ids( self::select( $show, $events ) ) );
	}

	public function test_topics_never_are_left_out_with_the_reason(): void {
		$show   = self::show( array( 'newsroom_id' => 3 ) );
		$events = array(
			self::event( 1, array( 'title' => 'Fußballspiel in Linz' ) ),
			self::event( 2, array( 'title' => 'Lotto am Abend' ) ),
			self::event( 3 ),
			self::event( 4 ),
		);
		$claims = array( 4 => array( new Claim( 1, 4, text: 'Der Fußball rollt.' ) ) );
		$result = self::select( $show, $events, array(), $claims, newsroom: self::newsroom( 'Fußball', "Oper\nFußball" ) );
		$this->assertSame( array( 3 ), self::ids( $result ) );
		$this->assertSame( array_fill_keys( array( 1, 2, 4 ), 'blocked_term' ), array_replace( array_flip( array( 1, 2, 4 ) ), self::reasons( $result ) ) );
		$this->assertContains( 'Fußball', array_column( $result->skipped, 'detail' ) );
	}

	public function test_every_omission_has_a_reason(): void {
		$selection = self::select( self::show(), self::thirty() );
		$reasons   = self::reasons( $selection );
		$this->assertSame(
			array( 'no_post', 'held', 'language', 'section', 'rating', 'rating', 'rating', 'blocked_term' ),
			array_map( static fn( int $id ): string => $reasons[ $id ] ?? '', range( 1, 8 ) )
		);
		// 9 is after the cut-off and 10 before the period; all others are chosen or explained.
		$seen = array_merge( self::ids( $selection ), array_keys( $reasons ) );
		sort( $seen );
		$this->assertSame( array_values( array_diff( range( 1, 30 ), array( 9, 10 ) ) ), $seen );
		$this->assertCount( 30 - 2 - 8 - 8, array_keys( $reasons, 'max_items', true ) );
	}

	public function test_contradictory_and_unverifiable_only_when_allowed(): void {
		$events = array( self::event( 6, array( 'rating' => 'contradictory' ) ), self::event( 7, array( 'rating' => 'unverifiable' ) ) );
		$this->assertSame( array(), self::ids( self::select( self::show(), $events ) ) );
		$show = self::show(
			array(
				'include_contradictory' => true,
				'include_unverifiable'  => true,
			)
		);
		$this->assertSame( array( 7, 6 ), self::ids( self::select( $show, $events ) ) );
	}

	public function test_sent_events_return_only_with_news(): void {
		$events    = array(
			self::event( 1, array( 'last_at' => self::NOW - 100 ) ),
			self::event( 2, array( 'last_at' => self::NOW - 100 ) ),
		);
		$selection = self::select(
			self::show(),
			$events,
			array(
				1 => self::NOW - 100,
				2 => self::NOW - 200,
			)
		);
		$this->assertSame( array( 2 ), self::ids( $selection ) );
		$this->assertTrue( $selection->items[0]->update );
		$this->assertSame( array( 1 => 'already_sent' ), self::reasons( $selection ) );
		$this->assertSame(
			array(
				array(
					'event_id'   => 2,
					'updated_at' => self::NOW - 100,
				),
			),
			$selection->episode_items()
		);
	}

	public function test_length_is_kept(): void {
		// Frame 28 s, stories 16 s; the ceiling is 1.1 * 120 = 132 s.
		$selection = self::select(
			self::show( array( 'length' => 120 ) ),
			array_map( static fn( int $id ) => self::event( $id ), range( 1, 20 ) )
		);
		$this->assertCount( 6, $selection->items );
		$this->assertSame( 28 + 6 * 16, $selection->seconds );
		$this->assertLessThanOrEqual( $selection->max_seconds, $selection->seconds );
		$this->assertTrue( $selection->is_enough() );
		$this->assertContains( 'too_long', self::reasons( $selection ) );
	}

	public function test_own_videos_leave_less_time_for_stories(): void {
		$events = array_map( static fn( int $id ) => self::event( $id ), range( 1, 40 ) );
		$select = static fn( int $videos ): Selection => self::select( self::show( array( 'length' => 150 ) ), $events, videos: $videos );
		$none   = $select( 0 );
		$some   = $select( 48 );
		$this->assertCount( count( $none->items ) - 3, $some->items );
		// However long the videos are, there are stories for the shortest length of the format.
		$much = $select( 3000 );
		$this->assertNotEmpty( $much->items );
		$this->assertSame( $much->min_seconds, $much->max_seconds );
	}

	public function test_too_little_material_is_reported(): void {
		$selection = self::select( self::show(), array( self::event( 1 ) ) );
		$this->assertCount( 1, $selection->items );
		$this->assertFalse( $selection->is_enough() );
		$this->assertFalse( self::select( self::show(), array() )->is_enough() );
	}

	public function test_breaking_edition_takes_only_the_latest_breaking_news(): void {
		$events    = array(
			self::event( 1 ),
			self::event(
				2,
				array(
					'breaking'    => true,
					'breaking_at' => self::NOW - 200,
				)
			),
			self::event(
				3,
				array(
					'breaking'    => true,
					'breaking_at' => self::NOW - 100,
				)
			),
		);
		$selection = self::select( self::show( array( 'format' => 'breaking' ) ), $events );
		$this->assertSame( array( 3 ), self::ids( $selection ) );
		$this->assertSame(
			array(
				1 => 'not_breaking',
				2 => 'max_items',
			),
			self::reasons( $selection )
		);
		$this->assertTrue( $selection->is_enough() );
	}

	public function test_blocked_sources_must_not_carry_the_rating(): void {
		$report    = static fn( int $id, string $name, string $url ) => new SourceRef( $id, $name, url: $url );
		$sources   = array(
			1 => array( $report( 1, 'A', 'https://www.boese.example/x' ), $report( 2, 'B', 'https://b.example/x' ) ),
			2 => array( $report( 3, 'A', 'https://news.boese.example/x' ), $report( 4, 'B', 'https://b.example/x' ), $report( 5, 'C', 'https://nichtboese.example/x' ) ),
		);
		$selection = self::select(
			self::show( array( 'blocked_sources' => array( 'boese.example' ) ) ),
			array( self::event( 1 ), self::event( 2 ) ),
			sources: $sources
		);
		$this->assertSame( array( 2 ), self::ids( $selection ) );
		$this->assertSame( array( 3 ), $selection->items[0]->blocked_source_ids );
		$this->assertSame( array( 1 => 'blocked_source' ), self::reasons( $selection ) );
	}

	public function test_blocked_terms_match_word_starts_and_claims(): void {
		$events    = array(
			self::event( 1, array( 'title' => 'Auswahl der Woche' ) ),
			self::event( 2, array( 'title' => 'Wahlkampf beginnt' ) ),
			self::event( 3 ),
		);
		$selection = self::select(
			self::show( array( 'blocked_terms' => array( 'wahl' ) ) ),
			$events,
			claims: array( 3 => array( new Claim( 1, 3, text: 'Die WAHL ist verschoben.' ) ) )
		);
		$this->assertSame( array( 1 ), self::ids( $selection ) );
	}

	public function test_events_with_a_claim_judged_false_are_left_out(): void {
		$selection = self::select(
			self::show(),
			array( self::event( 1 ), self::event( 2 ) ),
			claims: array(
				1 => array( new Claim( 0, 1, editorial_verdict: 'richtig' ), new Claim( 0, 1, 1, editorial_verdict: 'falsch' ) ),
				2 => array( new Claim( 0, 2, editorial_verdict: 'richtig' ) ),
			)
		);
		$this->assertSame( array( 2 ), self::ids( $selection ) );
		$this->assertSame( array( 1 => 'editorial_false' ), self::reasons( $selection ) );
	}

	public function test_an_edited_post_does_not_make_old_news_current(): void {
		$old       = self::NOW - 3 * 86400;
		$selection = self::select(
			self::show(),
			array(
				self::event(
					1,
					array(
						'last_at'     => $old,
						'modified_at' => self::NOW - 60,
					)
				),
			)
		);
		$this->assertSame( array( 1 => 'outdated' ), self::reasons( $selection ) );
	}

	public function test_newsroom_comes_before_the_section(): void {
		$events = array(
			self::event( 1, array( 'newsrooms' => array( 3 ) ) ),
			self::event( 2, array( 'newsrooms' => array( 3, 4 ) ) ),
			self::event( 3, array( 'newsrooms' => array( 4 ) ) ),
			self::event( 4 ), // Cross-Source Fact Check does not name newsrooms.
			self::event(
				5,
				array(
					'newsrooms'    => array( 3 ),
					'section_path' => array( 'Sport' ),
				)
			),
		);
		$result = self::select( self::show( array( 'newsroom_id' => 3 ) ), $events );
		$ids    = self::ids( $result );
		sort( $ids );
		$this->assertSame( array( 1, 2, 4 ), $ids );
		$this->assertSame( array( 5 => 'section' ), self::reasons( $result ) );
	}

	public function test_breaking_news_of_another_newsroom_is_refused(): void {
		$source   = new ArrayEventSource( array( self::event( 1, array( 'newsrooms' => array( 4 ) ) ) ) );
		$selector = new Selector( new Autonewshost\Approval\OneEvent( $source, 1 ), static fn(): array => array(), static fn() => null );
		$result   = $selector->select( self::show( array( 'newsroom_id' => 3 ) ), new DateTimeImmutable( '@' . self::NOW ) );
		$this->assertSame( array(), $result->items );
		$this->assertSame( array( 1 => 'newsroom' ), self::reasons( $result ) );
	}

	public function test_a_discussion_needs_two_positions_on_a_claim(): void {
		$claim   = static fn( int $event, string $stance, string $verdict = '', string $rating = 'contradictory' ): Claim => new Claim(
			0,
			$event,
			text: 'Eine Aussage.',
			rating: $rating,
			evidence: array(
				array(
					'source_id' => 10 * $event,
					'stance'    => 'stuetzt',
					'quote'     => 'Ja.',
				),
				array(
					'source_id' => 10 * $event + 1,
					'stance'    => $stance,
					'quote'     => 'Nein.',
				),
			),
			editorial_verdict: $verdict
		);
		$events  = array();
		$sources = array();
		foreach ( range( 1, 6 ) as $id ) {
			// Three days are not too old for a discussion.
			$events[]       = self::event(
				$id,
				array(
					'rating'  => 'contradictory',
					'last_at' => self::NOW - 3 * 86400 - $id,
				)
			);
			$sources[ $id ] = array( new SourceRef( 10 * $id, 'A', url: 'https://a.example/1' ), new SourceRef( 10 * $id + 1, 'B', url: 'https://b.example/1' ) );
		}
		$claims = array(
			1 => array( $claim( 1, 'stuetzt' ) ),
			2 => array( $claim( 2, 'widerspricht', 'falsch' ) ),
			3 => array( $claim( 3, 'widerspricht', '', 'official' ) ),
			4 => array( $claim( 4, 'widerspricht' ) ),
			5 => array( $claim( 5, 'teilweise' ) ),
		);
		$show   = self::show(
			array(
				'format'                => 'discussion',
				'include_contradictory' => true,
				'max_items'             => 5,
			)
		);
		$result = self::select( $show, $events, array(), $claims, $sources );
		$this->assertSame( array( 4 ), self::ids( $result ), 'One story, whatever another format allowed.' );
		$this->assertEquals(
			array(
				1 => 'no_positions',
				2 => 'editorial_false',
				3 => 'no_positions',
				5 => 'max_items',
				6 => 'no_positions',
			),
			self::reasons( $result )
		);

		$this->assertSame( array( 5 ), self::ids( self::select( array( 'blocked_sources' => array( 'nobody.example' ) ) + $show, array( $events[4] ), array(), $claims, $sources ) ) );
		$this->assertSame( array(), self::ids( self::select( array( 'blocked_sources' => array( 'b.example' ) ) + $show, $events, array(), $claims, $sources ) ), 'A blocked medium has no position.' );
		$this->assertSame( array(), self::ids( self::select( array( 'include_contradictory' => false ) + $show, $events, array(), $claims, $sources ) ) );
	}

	public function test_a_discussion_can_have_a_focus_topic(): void {
		$event  = self::event( 1 );
		$source = new ArrayEventSource( array( $event ) );
		$codes  = array();
		foreach ( array( '', 'verkehr' ) as $focus ) {
			$selector = new Selector( $source, static fn(): array => array(), static fn() => null, static fn(): bool => false );
			$codes[]  = self::reasons( $selector->select( self::show( array( 'format' => 'discussion', 'focus' => $focus ) ), new DateTimeImmutable( '@' . self::NOW ) ) )[1]; // phpcs:ignore WordPress.Arrays
		}
		$this->assertSame( array( 'no_positions', 'focus' ), $codes );
	}

	public function test_unknown_format_selects_nothing(): void {
		$selection = self::select( self::show( array( 'format' => 'nope' ) ), self::thirty() );
		$this->assertSame( array(), $selection->items );
	}
}
