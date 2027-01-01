<?php
/**
 * Tests for reading the events of a day article.
 *
 * @package Autonewshost
 */

use Autonewshost\OnThisDay\Wikitext;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class WikitextTest extends TestCase {

	protected function setUp(): void {
			parent::setUp();
			Monkey\setUp();
			Functions\when( '__' )->returnArg();
			Functions\when( 'wp_strip_all_tags' )->alias( static fn( string $text ): string => (string) preg_replace( '/<[^>]*>/', '', $text ) );
	}

	protected function tearDown(): void {
			Monkey\tearDown();
			parent::tearDown();
	}

	public function test_the_events_come_out_of_the_section_ereignisse(): void {
			$events = Wikitext::events( self::article(), '01-01' );

			$this->assertCount( 2, $events );
			$this->assertSame( 1438, $events[0]->year );
			$this->assertSame( '01-01', $events[0]->day );
			$this->assertSame( 'Albrecht II. (HRR)', $events[0]->article );
			$this->assertSame( 'https://de.wikipedia.org/wiki/Albrecht_II._%28HRR%29', $events[0]->url );
			$this->assertSame( 'Politik und Weltgeschehen', $events[0]->section );
			$this->assertStringContainsString( 'Albrecht II. wird in Stuhlweißenburg zum König gewählt', $events[0]->headline );
			$this->assertSame( 'de', $events[0]->language );
			$this->assertNotSame( '', $events[0]->rights );
	}

	public function test_the_filling_blocks_of_the_sorting_do_not_stay_in_the_text(): void {
			$events = Wikitext::events( self::article(), '01-01' );
			$this->assertStringNotContainsString( '{{0}}', $events[0]->headline );
			$this->assertStringNotContainsString( '[[', $events[0]->headline );
	}

	public function test_birthdays_and_deaths_are_not_read(): void {
			$events = Wikitext::events( self::article(), '01-01' );
		foreach ( $events as $event ) {
				$this->assertStringNotContainsString( 'geboren', $event->headline );
		}
	}

	public function test_a_line_without_a_year_is_skipped(): void {
			$events = Wikitext::events( self::article(), '01-01' );
		foreach ( $events as $event ) {
				$this->assertGreaterThan( 0, $event->year );
		}
	}

	public function test_a_year_before_christ_is_marked_and_kept(): void {
			$events = Wikitext::events( self::article(), '01-01' );
			$this->assertTrue( $events[1]->bc );
			$this->assertSame( 153, $events[1]->year );
	}

	public function test_war_and_disaster_are_marked(): void {
			$events = Wikitext::events( self::article(), '01-01' );
			$this->assertFalse( $events[0]->sensitive );
			$this->assertTrue( $events[1]->sensitive, 'Ein Krieg ist ein sensibles Ereignis.' );
	}

	public function test_the_day_article_has_a_title_and_an_address(): void {
			$this->assertSame( '1. Januar', Wikitext::day_title( '01-01' ) );
			$this->assertSame( '29. Februar', Wikitext::day_title( '02-29' ) );
			$this->assertSame( 'https://de.wikipedia.org/wiki/29._Februar', Wikitext::day_url( '02-29' ) );
	}

		/**
		 * A day article with the sections of Wikipedia.
		 */
	private static function article(): string {
			return implode(
				"\n",
				array(
					'Einleitung',
					'== Ereignisse ==',
					'=== Politik und Weltgeschehen ===',
					'* {{0}}1438: [[Albrecht II. (HRR)|Albrecht&nbsp;II.]] wird in [[Stuhlweißenburg]] zum König gewählt.',
					'* {{0}}153 v. Chr.: Die [[Consulat|Konsuln]] beginnen einen [[Krieg]] gegen die Nachbarn.',
					'* Ohne Jahr: Irgendetwas geschieht.',
					'=== Wissenschaft und Technik ===',
					'== Geboren ==',
					'* 1900: [[Erika Mustermann]] wird geboren.',
					'== Gestorben ==',
					'* 1950: [[Max Mustermann]] stirbt.',
				)
			);
	}
}
