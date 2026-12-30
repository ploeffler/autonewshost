<?php
/**
 * Judges what was measured at a clip.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

defined( 'ABSPATH' ) || exit;

/**
 * Limits and modes are part of the settings of the avatar service. Where the defaults come from
 * is in docs/avatare.md: a feature that does not surely tell good from bad clips there is only
 * shown.
 *
 * This replaces no approval and checks no facts.
 */
final class Quality {

	/**
	 * What a feature does if a clip is beyond its limit.
	 */
	public const REPLACE = 'replace';
	public const SHOW    = 'show';

	public const PASSED      = 'passed';
	public const CONSPICUOUS = 'conspicuous';
	public const FAILED      = 'failed';
	public const UNCHECKED   = 'unchecked';

	/**
	 * Features by name: mode and limit at the start, highest limit, and whether a clip has to
	 * reach the limit (shares from 0 to 1) or must not exceed it. The values are those of
	 * Measure::clip().
	 */
	public const FEATURES = array(
		'black'   => array( self::REPLACE, 0.5, 60.0, false ),
		'frozen'  => array( self::REPLACE, 1.5, 60.0, false ),
		'flicker' => array( self::REPLACE, 5.0, 25.0, false ),
		'missing' => array( self::REPLACE, 0.3, 60.0, false ),
		'sound'   => array( self::REPLACE, 0.7, 1.0, true ),
		'offset'  => array( self::REPLACE, 0.3, 0.7, false ),
		'lips'    => array( self::SHOW, 0.35, 1.0, true ),
		'face'    => array( self::SHOW, 0.5, 1.0, true ),
	);

	/**
	 * Settings of all features.
	 *
	 * @return array<string,array{mode:string,limit:float}>
	 */
	public static function settings(): array {
		$saved = Config::all()['quality'];
		$found = array();
		foreach ( self::FEATURES as $name => list( $mode, $limit ) ) {
			$found[ $name ] = array(
				'mode'  => (string) ( $saved[ $name ]['mode'] ?? $mode ),
				'limit' => (float) ( $saved[ $name ]['limit'] ?? $limit ),
			);
		}
		return $found;
	}

	/**
	 * Settings from a form.
	 *
	 * @param array<mixed> $input Name => mode and limit; shares are given in percent.
	 * @return array<string,array{mode:string,limit:float}>|null Null if a limit is not usable.
	 */
	public static function read( array $input ): ?array {
		$found = array();
		foreach ( self::FEATURES as $name => list( , , $most, $share ) ) {
			$field = is_array( $input[ $name ] ?? null ) ? $input[ $name ] : array();
			$limit = str_replace( ',', '.', trim( is_scalar( $field['limit'] ?? null ) ? (string) $field['limit'] : '' ) );
			if ( ! is_numeric( $limit ) ) {
				return null;
			}
			$limit = (float) $limit / ( $share ? 100 : 1 );
			if ( $limit <= 0 || $limit > $most ) {
				return null;
			}
			$found[ $name ] = array(
				'mode'  => self::REPLACE === ( $field['mode'] ?? '' ) ? self::REPLACE : self::SHOW,
				'limit' => $limit,
			);
		}
		return $found;
	}

	/**
	 * Judges a clip.
	 *
	 * @param array<string,float|null> $values Result of Measure::clip(); empty if it could not be measured.
	 * @return array<string,array{result:string,value:float|null,limit:float}> By feature.
	 */
	public static function judge( array $values ): array {
		$found = array();
		foreach ( self::settings() as $name => $setting ) {
			$value          = $values[ $name ] ?? null;
			$found[ $name ] = array(
				'result' => self::result( $name, $value, $setting ),
				'value'  => $value,
				'limit'  => $setting['limit'],
			);
		}
		return $found;
	}

	/**
	 * Features a clip has failed.
	 *
	 * @param array<string,array<string,mixed>> $verdict Result of judge().
	 * @return string[]
	 */
	public static function failed( array $verdict ): array {
		return array_keys( array_filter( $verdict, static fn( array $feature ): bool => self::FAILED === $feature['result'] ) );
	}

	/**
	 * Result of one feature. Close to the limit a clip is conspicuous.
	 *
	 * @param string                          $name    Feature.
	 * @param float|null                      $value   Value.
	 * @param array{mode:string,limit:float}  $setting Setting.
	 */
	private static function result( string $name, ?float $value, array $setting ): string {
		if ( null === $value ) {
			return self::UNCHECKED;
		}
		// Without a sound track the picture may still be right, and the cut uses the ordered sound.
		if ( 'sound' === $name && $value < 0 ) {
			return self::CONSPICUOUS;
		}
		$value = abs( $value );
		$limit = $setting['limit'];
		$least = self::FEATURES[ $name ][3];
		if ( $least ? $value < $limit : $value > $limit ) {
			return self::REPLACE === $setting['mode'] ? self::FAILED : self::CONSPICUOUS;
		}
		return ( $least ? $value < $limit + 0.2 * ( 1 - $limit ) : $value > 0.6 * $limit ) ? self::CONSPICUOUS : self::PASSED;
	}
}
