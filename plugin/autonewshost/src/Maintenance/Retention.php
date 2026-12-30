<?php
/**
 * How long things are kept.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Maintenance;

use Autonewshost\Publish\Feed\Retention as Archive;

defined( 'ABSPATH' ) || exit;

/**
 * Settings of the cleanup, option `anh_maintenance`. 0 days means "keep for ever".
 *
 * The media of published episodes are deleted only if `delete_archived_media` is on, and
 * then when the episode leaves archive and feeds (the retention of the archive).
 */
final class Retention {

	public const OPTION = 'anh_maintenance';

	public const DEFAULTS = array(
		'jobs_days'             => 30,
		'log_days'              => 365,
		'usage_days'            => 400,
		'unused_media_days'     => 0,
		// On or off.
		'delete_archived_media' => 0,
	);

	/**
	 * Days an invitation that has expired, was accepted or withdrawn is kept, with its address.
	 * Not a setting.
	 */
	public const INVITATION_DAYS = 30;

	/**
	 * Shortest periods: the schedule and the publisher look back up to seven days, and
	 * monthly cost limits need two months of usage.
	 */
	public const MINIMUMS = array(
		'jobs_days'             => 8,
		'log_days'              => 8,
		'usage_days'            => 62,
		'unused_media_days'     => 8,
		'delete_archived_media' => 1,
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
				if ( 'delete_archived_media' === $key ) {
					$result[ $key ] = min( 1, $result[ $key ] );
				}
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
		$days = self::all()['delete_archived_media'] ? Archive::days() : 0;
		return $days > 0 ? max( self::MINIMUMS['unused_media_days'], $days ) : 0;
	}
}
