<?php
/**
 * Tests for the weather report: reading the answer of the service, cutting it into days, and the
 * review of the spoken numbers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather\Tests;

use Autonewshost\Weather\Checks;
use Autonewshost\Weather\Fetcher;
use Autonewshost\Weather\Forecast;
use Autonewshost\Weather\MetNorway;
use Autonewshost\Weather\Places;
use Autonewshost\Weather\Speech;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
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
		Functions\when( 'sanitize_key' )->alias( static fn( string $key ): string => strtolower( preg_replace( '/[^a-z0-9_-]/', '', $key ) ) );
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
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A test reads a file of its own, not a remote address.
		return (string) file_get_contents( __DIR__ . '/met-no.json' );
	}

	private function forecast(): Forecast {
		$forecast = MetNorway::read( self::PLACE, $this->answer(), (int) strtotime( '2027-01-01T12:00:00Z' ) );
		$this->assertInstanceOf( Forecast::class, $forecast );
		return $forecast;
	}

	/**
	 * Two full local days from the midnight of 1 January 2027, built here and not from a service.
	 */
	private function sample(): Forecast {
		$hours = array();
		$start = (int) strtotime( '2027-01-01T00:00:00+01:00' );
		for ( $number = 0; $number < 48; $number++ ) {
			$hours[] = array(
				'time'   => $start + $number * HOUR_IN_SECONDS,
				'temp'   => 5.0 + $number / 10,
				'wind'   => 12.0,
				'gust'   => null,
				'rain'   => 0.0,
				'symbol' => 'cloudy',
			);
		}
		return new Forecast( self::PLACE, MetNorway::NAME, 'Test', $start, $hours );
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
		$now      = new \DateTimeImmutable( '2027-01-01T12:00:00+01:00' );
		$forecast = $this->sample();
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
		$forecast = $this->sample();
		$now      = new \DateTimeImmutable( '2027-01-01T12:00:00+01:00' );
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
		$spots = Places::spots(
			array(
				self::PLACE,
				array(
					'lat' => 47.0707,
					'lon' => 15.4395,
				),
			)
		);
		$this->assertCount( 2, $spots );
		// Graz lies south and east of Vienna.
		$this->assertLessThan( $spots[1]['y'], $spots[0]['y'] );
		$this->assertGreaterThan( $spots[1]['x'], $spots[0]['x'] );
	}

	public function test_an_answer_without_hours_is_refused(): void {
		$answer = MetNorway::read( self::PLACE, '{"properties":{"timeseries":[]}}', time() );
		$this->assertInstanceOf( \WP_Error::class, $answer );
	}

	/**
	 * A day with the change of the clocks has 23 or 25 hours and still counts as one day.
	 */
	public function test_a_day_with_the_change_of_the_clocks_is_one_day(): void {
		$hours = array();
		$start = (int) strtotime( '2027-03-25T23:00:00Z' );
		// Four local days from the midnight of 26 March: 24, 24, 23 and 24 hours.
		for ( $number = 0; $number < 95; $number++ ) {
			$hours[] = array(
				'time'   => $start + $number * HOUR_IN_SECONDS,
				'temp'   => 5.0,
				'wind'   => 10.0,
				'gust'   => null,
				'rain'   => 0.0,
				'symbol' => 'cloudy',
			);
		}
		$forecast = new Forecast( self::PLACE, 'Test', 'Test', $start, $hours );
		$days     = $forecast->days( new \DateTimeImmutable( '2027-03-26T12:00:00Z' ), 3 );
		$this->assertSame( array( '2027-03-27', '2027-03-28', '2027-03-29' ), array_column( $days, 'date' ) );
		$this->assertSame( array( 24, 23, 24 ), array_column( $days, 'hours' ) );
	}

	/**
	 * A place in Austria is asked at the Austrian service; if it does not answer, MET Norway speaks,
	 * and then without gusts.
	 */
	public function test_an_austrian_place_falls_back_without_gusts(): void {
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'set_transient' )->justReturn( true );
		$met      = new CountingService( $this->forecast() );
		$failing  = new FailingService();
		$fetcher  = new Fetcher( $met, $failing );
		$place    = array(
			'id'      => 'wien',
			'name'    => 'Wien',
			'lat'     => 48.2082,
			'lon'     => 16.3738,
			'country' => 'AT',
		);
		$forecast = $fetcher->forecast( $place, new \DateTimeImmutable( '2027-01-01T12:00:00Z' ) );
		$this->assertInstanceOf( Forecast::class, $forecast );
		$this->assertSame( 1, $failing->calls );
		$this->assertSame( 1, $met->calls );
		$this->assertSame( MetNorway::NAME, $forecast->service );
		$gusts = array_filter( array_column( $forecast->hours, 'gust' ), static fn( $gust ): bool => null !== $gust );
		$this->assertSame( array(), $gusts );
	}

	/**
	 * Within the validity of an answer the service is not asked again.
	 */
	public function test_an_answer_within_its_validity_is_not_asked_again(): void {
		$store = array();
		Functions\when( 'get_transient' )->alias(
			static function ( string $key ) use ( &$store ) {
				return $store[ $key ] ?? false;
			}
		);
		Functions\when( 'set_transient' )->alias(
			static function ( string $key, $value ) use ( &$store ): bool {
				$store[ $key ] = $value;
				return true;
			}
		);
		$service = new CountingService( $this->forecast() );
		$fetcher = new Fetcher( $service, $service );
		$place   = array(
			'id'      => 'wien',
			'name'    => 'Wien',
			'lat'     => 48.2082,
			'lon'     => 16.3738,
			'country' => 'AT',
		);
		$now     = new \DateTimeImmutable( '2027-01-01T12:00:00Z' );
		$this->assertInstanceOf( Forecast::class, $fetcher->forecast( $place, $now ) );
		$this->assertInstanceOf( Forecast::class, $fetcher->forecast( $place, $now ) );
		$this->assertSame( 1, $service->calls );
	}

	/**
	 * The Austrian service answers with a GeoJSON. Its shape follows the service as the Codeboss read
	 * it on 1 January 2027 (the metadata of nwp-v2-1h-1km and a real answer of a sister model): the
	 * times stand on the top level next to the features, the values under
	 * features[0].properties.parameters.<name>.data, and the rain of the last interval is tp in
	 * kg m-2, which is the same as millimetres. The values themselves are made up.
	 */
	public function test_the_austrian_answer_is_read_with_gusts(): void {
		$times = array( '2027-01-01T12:00:00+00:00', '2027-01-01T13:00:00+00:00', '2027-01-01T14:00:00+00:00', '2027-01-01T15:00:00+00:00', '2027-01-01T16:00:00+00:00', '2027-01-01T17:00:00+00:00' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Tests run without WordPress.
		$body = (string) json_encode(
			array(
				'reference_time' => '2027-01-01T10:00:00+00:00',
				'media_type'     => 'application/geo+json',
				'type'           => 'FeatureCollection',
				'version'        => '1.0',
				'timestamps'     => $times,
				'features'       => array(
					array(
						'type'       => 'Feature',
						'properties' => array(
							'parameters' => array(
								'2t'   => array(
									'name' => 't',
									'unit' => '°C',
									'data' => array( 5.4, 5.6, 6.0, 6.2, 5.9, 5.1 ),
								),
								'10u'  => array(
									'name' => 'u',
									'unit' => 'm/s',
									'data' => array( 3.0, 3.0, 3.0, 3.0, 3.0, 3.0 ),
								),
								'10v'  => array(
									'name' => 'v',
									'unit' => 'm/s',
									'data' => array( 4.0, 4.0, 4.0, 4.0, 4.0, 4.0 ),
								),
								'10fg' => array(
									'name' => 'fg',
									'unit' => 'm/s',
									'data' => array( 19.7, 19.7, 18.0, 18.0, 17.0, 16.0 ),
								),
								'tp'   => array(
									'name' => 'tp',
									'unit' => 'kg m-2',
									'data' => array( 0.0, 0.4, 0.0, 0.0, 0.0, 0.0 ),
								),
								'tcc'  => array(
									'name' => 'tcc',
									'unit' => '%',
									'data' => array( 90.0, 90.0, 40.0, 10.0, 10.0, 20.0 ),
								),
							),
						),
						'geometry'   => array(
							'type'        => 'Point',
							'coordinates' => array( 16.3738, 48.2082 ),
						),
					),
				),
				'datapoints'     => 6,
			)
		);

		$forecast = \Autonewshost\Weather\Geosphere::read( self::PLACE, $body, (int) strtotime( '2027-01-01T11:00:00Z' ) );
		$this->assertInstanceOf( Forecast::class, $forecast );
		$this->assertSame( \Autonewshost\Weather\Geosphere::NAME, $forecast->service );
		// Wind as the length of its two parts, gusts as the service gives them.
		$this->assertEqualsWithDelta( 18.0, $forecast->hours[0]['wind'], 0.1 );
		$this->assertEqualsWithDelta( 70.9, (float) $forecast->hours[0]['gust'], 0.2 );
		$this->assertSame( 'showers', $forecast->hours[1]['symbol'] );
		$this->assertSame( 'clear', $forecast->hours[3]['symbol'] );
	}
}

if ( ! class_exists( 'Autonewshost\\Weather\\Tests\\CountingService', false ) ) {
	/**
	 * A service that counts how often it is asked.
	 */
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
	final class CountingService {

		/**
		 * How often the service was asked.
		 */
		public int $calls = 0;

		/**
		 * What the service was asked for.
		 *
		 * @var array<int,mixed>
		 */
		public array $asked = array();

		/**
		 * Constructor.
		 *
		 * @param Forecast $forecast What the service answers.
		 */
		public function __construct( private readonly Forecast $forecast ) {}

		/**
		 * The answer.
		 *
		 * @param array<string,mixed> $place Place.
		 * @param \DateTimeImmutable  $now   Time.
		 * @return Forecast
		 */
		public function forecast( array $place, \DateTimeImmutable $now ): Forecast {
			++$this->calls;
			$this->asked[] = array( $place, $now );
			return $this->forecast;
		}
	}

	/**
	 * A service that does not answer.
	 */
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
	final class FailingService {

		/**
		 * How often the service was asked.
		 */
		public int $calls = 0;

		/**
		 * What the service was asked for.
		 *
		 * @var array<int,mixed>
		 */
		public array $asked = array();

		/**
		 * The answer: a failure.
		 *
		 * @param array<string,mixed> $place Place.
		 * @param \DateTimeImmutable  $now   Time.
		 * @return \WP_Error
		 */
		public function forecast( array $place, \DateTimeImmutable $now ) {
			++$this->calls;
			$this->asked[] = array( $place, $now );
			return new \WP_Error( 'anh_weather_unreachable', 'not reachable' );
		}
	}
}
