<?php
/**
 * Tests for the suggestions and the wording of a model.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\OnThisDay\Event;
use Autonewshost\OnThisDay\Model;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class OnThisDayModelTest extends TestCase {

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

	public function test_the_model_chooses_from_the_list_and_words_one_event(): void {
			$ai     = new FakeAi(
				array(
					'picks' => array( 2, 1 ),
					'event' => 2,
					'text'  => self::wording(),
				)
			);
			$answer = ( new Model( $ai ) )->suggest( 7, self::events(), self::now() );

			$this->assertIsArray( $answer );
			$this->assertSame( array( 2, 1 ), $answer['picks'] );
			$this->assertSame( 2, $answer['event'] );
			$this->assertSame( self::wording(), $answer['text'] );
			$this->assertCount( 1, $ai->requests );
	}

	public function test_an_event_outside_the_list_is_refused(): void {
			$ai     = new FakeAi(
				array(
					'picks' => array( 99 ),
					'event' => 99,
					'text'  => self::wording(),
				)
			);
			$answer = ( new Model( $ai ) )->suggest( 7, self::events(), self::now() );

			$this->assertInstanceOf( \WP_Error::class, $answer );
			$this->assertSame( 'anh_otd_ai_pick', $answer->get_error_code() );
	}

	public function test_an_event_outside_the_list_is_dropped_from_the_suggestions(): void {
			$ai     = new FakeAi(
				array(
					'picks' => array( 99, 1 ),
					'event' => 1,
					'text'  => self::wording(),
				)
			);
			$answer = ( new Model( $ai ) )->suggest( 7, self::events(), self::now() );

			$this->assertIsArray( $answer );
			$this->assertSame( array( 1 ), $answer['picks'] );
	}

	public function test_a_wording_with_a_year_is_refused(): void {
			$ai     = new FakeAi(
				array(
					'picks' => array( 1 ),
					'event' => 1,
					'text'  => 'Im Jahr 1438 nahm ein Habsburger die Krone eines Nachbarlandes an, ohne dass das Reich geeint war.',
				)
			);
			$answer = ( new Model( $ai ) )->suggest( 7, self::events(), self::now() );

			$this->assertInstanceOf( \WP_Error::class, $answer );
			$this->assertSame( 'anh_otd_ai_text', $answer->get_error_code() );
	}

	public function test_the_reason_for_a_refused_wording_names_no_model(): void {
		// Eine Person schreibt ihren Text durch dieselbe Prüfung; der Grund darf niemanden beschuldigen.
		$year  = Model::fault( 'Im Jahr 1438 übernahm ein Habsburger die Herrschaft über ein Nachbarland, was die Fürsten im Reich nur zögernd hinnahmen.', self::events()[0] );
		$short = Model::fault( 'Zu kurz.', self::events()[0] );

		$this->assertNotSame( '', $year );
		$this->assertNotSame( '', $short );
		$this->assertStringNotContainsString( 'model', strtolower( $year ) );
		$this->assertStringNotContainsString( 'model', strtolower( $short ) );
	}

	public function test_a_copied_wording_is_refused(): void {
			$this->assertNotSame( '', Model::fault( 'Albrecht II. wird in Stuhlweißenburg zum König gewählt und regiert danach lange im Reich.', self::events()[0] ) );
	}

	public function test_a_wording_that_names_a_historical_person_is_taken(): void {
			// Der Tagesartikel liest nur Ereignisse, keine Geburtstage: Personen der Geschichte sind erlaubt.
			$this->assertSame( '', Model::fault( 'Albrecht II. nimmt die Krone eines Nachbarlandes an, doch die Entscheidung fällt fern der Reichspolitik und bleibt umstritten. Der Schritt bindet zwei Länder enger aneinander.', self::events()[0] ) );
	}

	public function test_a_wording_of_the_right_length_is_taken(): void {
			$this->assertSame( '', Model::fault( self::wording(), self::events()[0] ) );
	}

	private static function wording(): string {
			return 'Ein Habsburger nimmt die Krone eines Nachbarlandes an, doch die Entscheidung fällt fern der Reichspolitik und bleibt umstritten. Der Schritt bindet zwei Länder enger aneinander, als es die Fürsten des Reiches wollten.';
	}

		/**
		 * Two events of one day.
		 *
		 * @return Event[]
		 */
	private static function events(): array {
			return array(
				new Event( 1, '01-01', 1438, false, 'Albrecht II. wird in Stuhlweißenburg zum König gewählt und regiert danach lange im Reich.', 'Text', 'Albrecht II. (HRR)', 'https://de.wikipedia.org/wiki/Albrecht_II._%28HRR%29', 'Politik', false, true, false, 0, 'de', 'Tagesartikel', 'Wikipedia, CC BY-SA 4.0' ),
				new Event( 2, '01-01', 1990, false, 'Die Tschechoslowakei trennt sich in zwei Staaten.', 'Text', 'Geschichte der Tschechoslowakei', 'https://de.wikipedia.org/wiki/Tschechoslowakei', 'Politik', false, true, false, 0, 'de', 'Tagesartikel', 'Wikipedia, CC BY-SA 4.0' ),
			);
	}

	private static function now(): \DateTimeImmutable {
			return new \DateTimeImmutable( '2027-01-01 09:00:00', new \DateTimeZone( 'Europe/Vienna' ) );
	}
}
