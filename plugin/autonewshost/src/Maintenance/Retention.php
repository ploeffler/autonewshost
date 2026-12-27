<?php
/**
 * How long things are kept.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Maintenance;

defined( 'ABSPATH' ) || exit;

/**
 * Settings of the cleanup, option `anh_maintenance`. 0 days means "keep for ever".
 *
 * How long the media of published episodes stay is the retention of the archive.
 */
final class Retention {

	public const OPTION = 'anh_maintenance';

	public const DEFAULTS = array(
		'jobs_days'         => 30,
		'log_days'          => 365,
		'usage_days'        => 400,
		'unused_media_days' => 0,
	);

	/**
	 * Shortest periods: the schedule and the publisher look back up to seven days, and
	 * monthly cost limits need two months of usage.
	 */
	public const MINIMUMS = array(
		'jobs_days'         => 8,
		'log_days'          => 8,
		'usage_days'        => 62,
		'unused_media_days' => 8,
	);

	/**
	 * Stored values over the defaults.
	 *
	 * @return array<string,int>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Known keys only; a missing or unreadable value is the default, a too short one the minimum.
	 *
	 * @param array<string,mixed> $input Raw values.
	 * @return array<string,int>
	 */
	public static function sanitize( array $input ): array {
		$result = self::DEFAULTS;
		foreach ( self::DEFAULTS as $key => $default ) {
			$value = $input[ $key ] ?? null;
			if ( is_numeric( $value ) && (int) $value >= 0 ) {
				$result[ $key ] = 0 === (int) $value ? 0 : max( self::MINIMUMS[ $key ], (int) $value );
			}
		}
		return $result;
	}

	/**
	 * Stores the settings.
	 *
	 * @param array<string,mixed> $input Raw values.
	 */
	public static function save( array $input ): void {
		update_option( self::OPTION, self::sanitize( $input ), false );
	}

	/**
	 * Days the media of published episodes are kept, 0 for ever.
	 */
	public static function published_media_days(): int {
		$archive = '\Autonewshost\Publish\Feed\Retention';
		$days    = class_exists( $archive ) ? (int) $archive::days() : 0;
		/**
		 * Filters how long the media of published episodes are kept.
		 *
		 * @param int $days Days, 0 for ever.
		 */
		$days = (int) apply_filters( 'anh_published_media_days', $days );
		return $days > 0 ? max( self::MINIMUMS['unused_media_days'], $days ) : 0;
	}
}
