<?php
/**
 * Tests for the weather report: reading the answer of the service, cutting it into days, and the
 * review of the spoken numbers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather\Tests;

use Autonewshost\Weather\Checks;
use Autonewshost\Weather\Forecast;
use Autonewshost\Weather\MetNorway;
use Autonewshost\Weather\Places;
use Autonewshost\Weather\Speech;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! class_exists( 'WP_Error', false ) ) {
	/**
	 * What the code under test hands back on a wrong input; the unit tests run without WordPress.
	 */
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
	final class WeatherError {

		/**
		 * Constructor.
		 *
		 * @param string $code    Code.
		 * @param string $message Message.
		 */
		public function __construct( private readonly string $code = '', private readonly string $message = '' ) {}

		/**
		 * Code.
		 */
		public function get_error_code(): string {
			return $this->code;
		}

		/**
		 * Message.
		 */
		public function get_error_message(): string {
			return $this->message;
		}
	}

	class_alias( WeatherError::class, 'WP_Error' );
}

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class WeatherTest extends TestCase {

	/**
	 * The place of the tests.
	 *
	 * @var array{id:string,name:string,lat:float,lon:float}
	 */
	private const PLACE = array(
		'id'   => 'wien',
		'name' => 'Wien',
		'lat'  => 48.2082,
		'lon'  => 16.3738,
	);

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( '__' )->returnArg();
		Functions\when( 'wp_timezone' )->justReturn( new \DateTimeZone( 'Europe/Vienna' ) );
		Functions\when( 'wp_date' )->alias(
			static fn( string $format, int $timestamp, \DateTimeZone $zone ): string => ( new \DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $zone )->format( $format )
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * The answer of the service as it was recorded on 1 January 2027 for Vienna.
	 */
	private function answer(): string {
		return (string) file_get_contents( __DIR__ . '/met-no.json' );
	}

	private function forecast(): Forecast {
		$forecast = MetNorway::read( self::PLACE, $this->answer(), (int) strtotime( '2027-01-01T12:00:00Z' ) );
		$this->assertInstanceOf( Forecast::class, $forecast );
		return $forecast;
	}

	public function test_the_answer_is_read_into_hours(): void {
		$forecast = $this->forecast();
		$this->assertSame( 'Wien', $forecast->place['name'] );
		$this->assertSame( MetNorway::NAME, $forecast->service );
		$this->assertGreaterThanOrEqual( 24, count( $forecast->hours ) );
		foreach ( $forecast->hours as $hour ) {
			$this->assertGreaterThan( -80.0, $hour['temp'] );
			$this->assertLessThan( 60.0, $hour['temp'] );
			// The service gives metres per second, the report speaks kilometres per hour.
			$this->assertGreaterThanOrEqual( 0.0, $hour['wind'] );
			$this->assertContains( $hour['symbol'], \Autonewshost\Weather\Symbols::ALL );
		}
	}

	public function test_today_and_the_next_days_are_cut_from_the_hours(): void {
		$now      = new \DateTimeImmutable( '2027-01-01T12:00:00Z' );
		$forecast = $this->forecast();
		$today    = $forecast->today( $now );
		$this->assertNotNull( $today );
		$this->assertGreaterThanOrEqual( $today['tmin'], $today['tmax'] );
		$this->assertSame( '2027-01-01', $today['date'] );

		$days = $forecast->days( $now, 2 );
		$this->assertNotEmpty( $days );
		$this->assertSame( '2027-01-02', $days[0]['date'] );
		foreach ( $days as $day ) {
			$this->assertGreaterThanOrEqual( $day['tmin'], $day['tmax'] );
			// A day counts as complete only with all of its hours.
			$this->assertGreaterThanOrEqual( 23, $day['hours'] );
			$this->assertLessThanOrEqual( 25, $day['hours'] );
		}
	}

	public function test_a_late_evening_has_too_little_of_today(): void {
		$forecast = $this->forecast();
		$this->assertNull( $forecast->today( new \DateTimeImmutable( '2027-01-01T22:30:00Z' ) ) );
	}

	public function test_the_words_hold_only_the_numbers_of_the_data(): void {
		$forecast = $this->forecast();
		$now      = new \DateTimeImmutable( '2027-01-01T12:00:00Z' );
		$today    = $forecast->today( $now );
		$rows     = array(
			array(
				'name'   => 'Wien',
				'temp'   => $forecast->temp( $now ),
				'tmin'   => $today['tmin'],
				'tmax'   => $today['tmax'],
				'rain'   => $today['rain'],
				'wind'   => $today['wind'],
				'symbol' => $today['symbol'],
			),
		);
		$text     = Speech::map( $rows, 'de' ) . ' ' . Speech::source( $forecast->service, new \DateTimeImmutable( '@' . $forecast->updated ), 'de' );
		$blocks   = array(
			array(
				'kind'   => 'map',
				'places' => array(
					array(
						'name'   => 'Wien',
						'temp'   => $rows[0]['temp'],
						'tmin'   => $rows[0]['tmin'],
						'tmax'   => $rows[0]['tmax'],
						'wind'   => $rows[0]['wind'],
						'rain'   => $rows[0]['rain'],
						'symbol' => $rows[0]['symbol'],
					),
				),
				'days'   => array(),
			),
		);
		$allowed  = Checks::numbers( $blocks, $forecast->updated );
		$this->assertSame( array(), Checks::strangers( $text, $allowed ) );

		// One number changed by hand is enough to stop the episode.
		$changed = str_replace( (string) $rows[0]['temp'] . ' Grad', '999 Grad', $text );
		$this->assertNotSame( array(), Checks::strangers( $changed, $allowed ) );
	}

	public function test_a_number_is_spoken_as_it_is_written(): void {
		$this->assertSame( '6', Speech::number( 6.0 ) );
		$this->assertSame( '-2,4', Speech::number( -2.4 ) );
		$this->assertSame( '-2', Speech::number( -2.0 ) );
		$this->assertSame( '1,5', Speech::number( 1.5 ) );
		$this->assertSame( '13,2', Speech::number( 13.24 ) );
	}

	public function test_a_place_that_is_not_on_the_list_is_not_asked(): void {
		$this->assertNull( Places::get( 'nirgendwo' ) );
		$this->assertSame( 'Wien', Places::get( 'wien' )['name'] );
		$spots = Places::spots( array( self::PLACE, array( 'lat' => 47.0707, 'lon' => 15.4395 ) ) );
		$this->assertCount( 2, $spots );
		// Graz lies south and east of Vienna.
		$this->assertLessThan( $spots[1]['y'], $spots[0]['y'] );
		$this->assertGreaterThan( $spots[1]['x'], $spots[0]['x'] );
	}

	public function test_an_answer_without_hours_is_refused(): void {
		$answer = MetNorway::read( self::PLACE, '{"properties":{"timeseries":[]}}', time() );
		$this->assertInstanceOf( \WP_Error::class, $answer );
	}
}
