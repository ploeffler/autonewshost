<?php
/**
 * The logics a specialist editor can have.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Special;

use Autonewshost\OnThisDay\Settings as OnThisDay;
use Autonewshost\Saying\Settings as Saying;
use Autonewshost\Weather\Settings as Weather;

defined( 'ABSPATH' ) || exit;

/**
 * Where a specialist editor gets its work from. A logic names the source of the material in
 * Selection\Sources and the settings class that holds its fields; a show that names a specialist
 * editor takes the settings of that logic from the editor instead of from itself.
 *
 * A further logic adds itself with the filter `anh_specialist_logics`, an array id => array(
 * 'label' => its name for people, 'source' => its id in Selection\Sources, 'settings' => a class
 * with the constant META and the public methods defaults() and clean() ). The partner newsroom
 * adds itself that way, without a change here.
 */
final class Logics {

	/**
	 * Shape of the id of a logic: it is stored with the specialist editor and never changes.
	 */
	public const PATTERN = '/^[a-z][a-z0-9_-]{0,31}$/';

	/**
	 * All logics, the three of this version first. Entries of the filter that do not fit are left
	 * out, so that a broken entry never reaches a show.
	 *
	 * @return array<string,array{label:string,source:string,settings:string}>
	 */
	public static function all(): array {
		$logics = self::core();
		$added  = apply_filters( 'anh_specialist_logics', array() );
		foreach ( is_array( $added ) ? $added : array() as $id => $logic ) {
			$id = is_string( $id ) ? $id : '';
			if ( ! preg_match( self::PATTERN, $id ) || isset( $logics[ $id ] ) || ! is_array( $logic ) ) {
				continue;
			}
			$label    = is_string( $logic['label'] ?? null ) && '' !== trim( $logic['label'] ) ? $logic['label'] : '';
			$source   = is_string( $logic['source'] ?? null ) ? $logic['source'] : '';
			$settings = is_string( $logic['settings'] ?? null ) ? $logic['settings'] : '';
			if ( '' === $label || ! preg_match( self::PATTERN, $source ) || ! self::usable( $settings ) ) {
				continue;
			}
			$logics[ $id ] = array(
				'label'    => $label,
				'source'   => $source,
				'settings' => $settings,
			);
		}
		return $logics;
	}

	/**
	 * The logics of this version: the three show types without news.
	 *
	 * @return array<string,array{label:string,source:string,settings:string}>
	 */
	public static function core(): array {
		return array(
			'saying'      => array(
				'label'    => __( 'Saying of the day', 'autonewshost' ),
				'source'   => 'saying',
				'settings' => Saying::class,
			),
			'weather'     => array(
				'label'    => __( 'Weather report', 'autonewshost' ),
				'source'   => 'weather',
				'settings' => Weather::class,
			),
			'on_this_day' => array(
				'label'    => __( 'On this day', 'autonewshost' ),
				'source'   => 'on_this_day',
				'settings' => OnThisDay::class,
			),
		);
	}

	/**
	 * One logic, null when there is none of that id.
	 *
	 * @param string $id Id of the logic.
	 * @return array{label:string,source:string,settings:string}|null
	 */
	public static function get( string $id ): ?array {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * Whether a logic of that id exists.
	 *
	 * @param string $id Id of the logic.
	 */
	public static function has( string $id ): bool {
		return null !== self::get( $id );
	}

	/**
	 * Ids of all logics.
	 *
	 * @return string[]
	 */
	public static function ids(): array {
		return array_keys( self::all() );
	}

	/**
	 * Name of a logic for people; its id when the logic is unknown.
	 *
	 * @param string $id Id of the logic.
	 */
	public static function label( string $id ): string {
		return self::get( $id )['label'] ?? $id;
	}

	/**
	 * Source of the material of a logic, empty when the logic is unknown.
	 *
	 * @param string $id Id of the logic.
	 */
	public static function source( string $id ): string {
		return self::get( $id )['source'] ?? '';
	}

	/**
	 * Settings class of a logic, empty when the logic is unknown.
	 *
	 * @param string $id Id of the logic.
	 */
	public static function settings_class( string $id ): string {
		return self::get( $id )['settings'] ?? '';
	}

	/**
	 * Meta key under which a show kept the settings of this logic before the editors existed.
	 *
	 * @param string $id Id of the logic.
	 */
	public static function meta( string $id ): string {
		$class = self::settings_class( $id );
		return '' === $class ? '' : (string) $class::META;
	}

	/**
	 * Value of every setting of a logic.
	 *
	 * @param string $id Id of the logic.
	 * @return array<string,mixed>
	 */
	public static function defaults( string $id ): array {
		$class = self::settings_class( $id );
		return '' === $class ? array() : (array) $class::defaults();
	}

	/**
	 * Settings of a logic, cleaned by the class that owns its fields.
	 *
	 * @param string              $id    Id of the logic.
	 * @param array<string,mixed> $input Fields, raw.
	 * @return array<string,mixed>
	 */
	public static function clean( string $id, array $input ): array {
		$class = self::settings_class( $id );
		return '' === $class ? array() : (array) $class::clean( $input );
	}

	/**
	 * Id of the logic that feeds a source of Selection\Sources, empty when no logic does.
	 *
	 * @param string $source Id of the source.
	 */
	public static function for_source( string $source ): string {
		foreach ( self::all() as $id => $logic ) {
			if ( $logic['source'] === $source ) {
				return $id;
			}
		}
		return '';
	}

	/**
	 * Id of the logic that keeps its settings under a meta key, empty when no logic does.
	 *
	 * @param string $meta Meta key.
	 */
	public static function for_meta( string $meta ): string {
		foreach ( self::all() as $id => $logic ) {
			if ( (string) $logic['settings']::META === $meta ) {
				return $id;
			}
		}
		return '';
	}

	/**
	 * Whether a class can hold the settings of a logic: it needs a meta key, the defaults and the
	 * cleaning of its fields.
	 *
	 * @param string $owner Class name of the settings class.
	 */
	private static function usable( string $owner ): bool {
		if ( '' === $owner || ! class_exists( $owner ) || ! defined( $owner . '::META' ) ) {
			return false;
		}
		foreach ( array( 'defaults', 'clean' ) as $method ) {
			if ( ! is_callable( array( $owner, $method ) ) ) {
				return false;
			}
		}
		$meta = constant( $class . '::META' );
		return is_string( $meta ) && '' !== $meta;
	}
}
