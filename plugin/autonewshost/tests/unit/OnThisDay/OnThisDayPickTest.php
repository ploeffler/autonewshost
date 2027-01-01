<?php
/**
 * Tests for the choice among the events of a day.
 *
 * @package Autonewshost
 */

use Autonewshost\OnThisDay\Event;
use Autonewshost\OnThisDay\Pick;
use Brain\Monkey;
use PHPUnit\Framework\TestCase;

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class OnThisDayPickTest extends TestCase {

	protected function setUp(): void {
			parent::setUp();
			Monkey\setUp();
	}

	protected function tearDown(): void {
			Monkey\tearDown();
			parent::tearDown();
	}

	public function test_the_order_of_the_model_comes_first(): void {
			$events = array( self::event( 1, 1900 ), self::event( 2, 1800 ), self::event( 3, 2000 ) );
			$order  = Pick::order( $events, array( 3, 1 ), self::now() );
			$this->assertSame( array( 3, 1 ), array( $order[0]->id, $order[1]->id ) );
			$this->assertCount( 3, $order );
	}

	public function test_an_event_the_day_does_not_list_is_never_chosen(): void {
			$events = array( self::event( 1, 1900 ) );
			$order  = Pick::order( $events, array( 99 ), self::now() );
			$this->assertSame( array( 1 ), array( $order[0]->id ) );
	}

	public function test_only_a_released_event_goes_on_air(): void {
			$events = array( self::event( 1, 1900, false ), self::event( 2, 1800, true ) );
			$chosen = Pick::choose( $events, array(), self::settings(), self::now(), 'de' );
			$this->assertNotNull( $chosen );
			$this->assertSame( 2, $chosen->id );
	}

	public function test_an_event_does_not_come_twice_within_the_years_of_the_show(): void {
			$used   = self::event( 1, 1900, true, strtotime( '2020-01-01 12:00:00' ) );
			$events = array( $used );
			$this->assertFalse( Pick::free( $used, 10, self::now() ) );
			$this->assertTrue( Pick::free( $used, 5, self::now() ) );
			$this->assertNull( Pick::choose( $events, array(), self::settings(), self::now(), 'de' ) );
	}

	public function test_the_same_event_never_runs_twice_on_one_day(): void {
			$used = self::event( 1, 1900, true, self::now()->getTimestamp() );
			$this->assertFalse( Pick::free( $used, 1, self::now() ) );
	}

	public function test_war_is_left_out_when_the_show_says_so(): void {
			$events = array( self::event( 1, 1900, true, 0, true ) );
			$this->assertNull( Pick::choose( $events, array(), array( 'tone' => Event::TONE_SKIP ) + self::settings(), self::now(), 'de' ) );
			$this->assertNotNull( Pick::choose( $events, array(), array( 'tone' => Event::TONE_SOBER ) + self::settings(), self::now(), 'de' ) );
	}

	public function test_an_event_its_article_does_not_confirm_is_skipped(): void {
			$events = array( self::event( 1, 1900 ), self::event( 2, 1800 ) );
			$chosen = Pick::choose( $events, array(), self::settings(), self::now(), 'de', static fn( Event $event ): bool => 2 === $event->id );
			$this->assertNotNull( $chosen );
			$this->assertSame( 2, $chosen->id );
	}

	public function test_a_round_anniversary_comes_before_an_older_event(): void {
			$events = array( self::event( 1, 1900 ), self::event( 2, 1927 ) );
			$order  = Pick::order( $events, array(), self::now() );
			$this->assertSame( 2, $order[0]->id, 'Einhundert Jahre ist ein runder Jahrestag.' );
	}

	private static function event( int $id, int $year, bool $approved = true, int $used_at = 0, bool $sensitive = false ): Event {
			return new Event(
				$id,
				'01-01',
				$year,
				false,
				'Ein Ereignis',
				'Ein eigener Text zu diesem Ereignis.',
				'Artikel',
				'https://de.wikipedia.org/wiki/Artikel',
				'Politik',
				$sensitive,
				$approved,
				false,
				$used_at,
				'de',
				'Tagesartikel',
				'Wikipedia, CC BY-SA 4.0'
			);
	}

	private static function settings(): array {
			return array(
				'tone'         => Event::TONE_SOBER,
				'repeat_years' => 10,
				'ai'           => true,
			);
	}

	private static function now(): \DateTimeImmutable {
			return new \DateTimeImmutable( '2027-01-01 09:00:00', new \DateTimeZone( 'Europe/Vienna' ) );
	}
}
