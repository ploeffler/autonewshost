<?php
/**
 * The forecast of GeoSphere Austria.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Weather;

use Autonewshost\Newsdesk\Fetch\Url;

defined( 'ABSPATH' ) || exit;

/**
 * The national service for places in Austria, which is the only one of the two that gives gusts.
 * Its answer is a GeoJSON: the list of times on the top level, next to the features, and one row of
 * values per parameter under the first feature. Foreign input, read strictly.
 *
 * The service calls its forecast an advance version that may change (issue #594), so a place it does
 * not answer for falls back to MET Norway, without gusts.
 */
final class Geosphere {

	public const NAME = 'GeoSphere Austria';

	/**
	 * The licence line of the service, as its terms of use ask for it.
	 */
	public const ATTRIBUTION = 'Data source: GeoSphere Austria - https://data.hub.geosphere.at';

	public const ENDPOINT = 'https://dataset.api.hub.geosphere.at/v1/timeseries/forecast/nwp-v2-1h-1km';

	/**
	 * The values the report needs: temperature, wind, gusts, rain, clouds. The service names the
	 * rain of the last interval tp, in kg m-2, which is the same as millimetres.
	 */
	public const PARAMETERS = '2t,10u,10v,10fg,tp,tcc';

	/**
	 * How many hours of the answer are kept: three days are enough for the board.
	 */
	public const MAX_HOURS = 60;

	/**
	 * How many hours an answer must hold to be of use.
	 */
	public const MIN_HOURS = 6;

	/**
	 * Reads an address, for tests replaced by a callable( string $url ): array{code:int,body:string}|\WP_Error.
	 *
	 * @var callable
	 */
	private $http;

	/**
	 * Constructor.
	 *
	 * @param callable|null $http Replaces the request (tests).
	 */
	public function __construct( ?callable $http = null ) {
		$this->http = $http ?? array( self::class, 'get' );
	}

	/**
	 * The forecast of one place.
	 *
	 * @param array{id:string,name:string,lat:float,lon:float} $place Place.
	 * @param \DateTimeImmutable                               $now   Time of the broadcast.
	 * @return Forecast|\WP_Error
	 */
	public function forecast( array $place, \DateTimeImmutable $now ) {
		$url = self::url( $place );
		if ( ! Url::allowed( $url, true ) ) {
			return new \WP_Error( 'anh_weather_address', __( 'The address of this service is not allowed.', 'autonewshost' ) );
		}
		$answer = ( $this->http )( $url );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$code = (int) ( $answer['code'] ?? 0 );
		$body = (string) ( $answer['body'] ?? '' );
		if ( $code < 200 || $code > 299 || '' === trim( $body ) ) {
			return new \WP_Error( 'anh_weather_answer', __( 'The weather service did not answer.', 'autonewshost' ) );
		}
		return self::read( $place, $body, $now->getTimestamp() );
	}

	/**
	 * The address of one place.
	 *
	 * @param array{lat:float,lon:float} $place Place.
	 */
	public static function url( array $place ): string {
		return self::ENDPOINT . '?parameters=' . rawurlencode( self::PARAMETERS )
			. '&lat_lon=' . rawurlencode( number_format( (float) $place['lat'], 4, '.', '' ) . ',' . number_format( (float) $place['lon'], 4, '.', '' ) )
			. '&output_format=geojson';
	}

	/**
	 * Reads the answer of the service: hours with temperature, wind, gusts, rain and a symbol.
	 *
	 * @param array{id:string,name:string,lat:float,lon:float} $place Place.
	 * @param string                                           $body  Answer.
	 * @param int                                              $now   Time of the broadcast.
	 * @return Forecast|\WP_Error
	 */
	public static function read( array $place, string $body, int $now ) {
		$data    = json_decode( $body, true );
		$times   = is_array( $data ) ? ( $data['timestamps'] ?? null ) : null;
		$feature = is_array( $data ) ? ( $data['features'][0]['properties'] ?? null ) : null;
		$values  = is_array( $feature ) ? ( $feature['parameters'] ?? null ) : null;
		if ( ! is_array( $times ) || ! is_array( $values ) ) {
			return new \WP_Error( 'anh_weather_answer', __( 'The weather service did not answer with hours.', 'autonewshost' ) );
		}
		$temps = self::row( $values, '2t' );
		if ( ! $temps ) {
			return new \WP_Error( 'anh_weather_answer', __( 'The weather service did not answer with hours.', 'autonewshost' ) );
		}
		// The service gives Kelvin in its first version and Celsius now; the unit says which.
		$kelvin = 'K' === strtoupper( (string) ( $values['2t']['unit'] ?? '' ) );
		$gusts  = self::row( $values, '10fg' );
		$u      = self::row( $values, '10u' );
		$v      = self::row( $values, '10v' );
		$rain   = self::row( $values, 'tp' );
		$cloud  = self::row( $values, 'tcc' );
		$hours  = array();
		foreach ( $temps as $number => $temp ) {
			$time = strtotime( (string) ( $times[ $number ] ?? '' ) );
			if ( ! is_numeric( $temp ) || false === $time || $time < $now - DAY_IN_SECONDS ) {
				continue;
			}
			$degree  = (float) $temp - ( $kelvin ? 273.15 : 0.0 );
			$speed   = ( is_numeric( $u[ $number ] ?? null ) && is_numeric( $v[ $number ] ?? null ) )
				? sqrt( ( (float) $u[ $number ] ) ** 2 + ( (float) $v[ $number ] ) ** 2 )
				: 0.0;
			$wet     = is_numeric( $rain[ $number ] ?? null ) ? (float) $rain[ $number ] : 0.0;
			$sky     = is_numeric( $cloud[ $number ] ?? null ) ? (float) $cloud[ $number ] : null;
			$hours[] = array(
				'time'   => $time,
				'temp'   => $degree,
				// The service gives metres per second, the report speaks kilometres per hour.
				'wind'   => $speed * 3.6,
				'gust'   => is_numeric( $gusts[ $number ] ?? null ) ? (float) $gusts[ $number ] * 3.6 : null,
				'rain'   => $wet,
				'symbol' => Symbols::from_values( $wet, $sky, $degree ),
			);
			if ( count( $hours ) >= self::MAX_HOURS ) {
				break;
			}
		}
		if ( count( $hours ) < self::MIN_HOURS ) {
			return new \WP_Error( 'anh_weather_answer', __( 'The weather service did not answer with enough hours.', 'autonewshost' ) );
		}
		$created = strtotime( (string) ( $data['reference_time'] ?? $feature['reference_time'] ?? '' ) );
		return new Forecast(
			array(
				'id'   => (string) ( $place['id'] ?? '' ),
				'name' => (string) ( $place['name'] ?? '' ),
				'lat'  => (float) ( $place['lat'] ?? 0 ),
				'lon'  => (float) ( $place['lon'] ?? 0 ),
			),
			self::NAME,
			self::ATTRIBUTION,
			false === $created ? $now : $created,
			$hours
		);
	}

	/**
	 * One row of values of the answer, empty if the parameter is not in it.
	 *
	 * @param array<string,mixed> $values Parameters of the answer.
	 * @param string              $name   Name of the parameter.
	 * @return array<int,mixed>
	 */
	private static function row( array $values, string $name ): array {
		$row = $values[ $name ]['data'] ?? null;
		return is_array( $row ) ? array_values( $row ) : array();
	}

	/**
	 * One request, with a short time to answer, without cookies and with a name for the service.
	 *
	 * @param string $url Address.
	 * @return array{code:int,body:string}|\WP_Error
	 */
	public static function get( string $url ) {
		$answer = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 2,
				'headers'     => array( 'Accept' => 'application/geo+json, application/json' ),
				'user-agent'  => 'autonewshost/' . ( defined( 'ANH_VERSION' ) ? ANH_VERSION : '1' ) . ' ' . home_url( '/' ),
			)
		);
		if ( is_wp_error( $answer ) ) {
			return new \WP_Error( 'anh_weather_unreachable', __( 'The weather service cannot be reached now.', 'autonewshost' ) );
		}
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $answer ),
			'body' => (string) wp_remote_retrieve_body( $answer ),
		);
	}
}
