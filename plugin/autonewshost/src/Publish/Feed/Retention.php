<?php
/**
 * How long episodes stay in the archive and the feeds.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Feed;

defined( 'ABSPATH' ) || exit;

/**
 * One setting in the option `anh_feeds`: days, 0 for permanently (default). Nothing is
 * deleted here; older episodes only leave the archive and the feeds.
 */
final class Retention {

	public const OPTION = 'anh_feeds';

	/**
	 * Days an episode stays listed, 0 for permanently.
	 */
	public static function days(): int {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) ? max( 0, (int) ( $saved['keep_days'] ?? 0 ) ) : 0;
	}

	/**
	 * Unix time of the oldest episode that is still listed, 0 for all.
	 */
	public static function since(): int {
		$days = self::days();
		return $days ? time() - $days * DAY_IN_SECONDS : 0;
	}

	/**
	 * Stores the setting. Callers check capability and nonce.
	 *
	 * @param int $days Days, 0 for permanently.
	 */
	public static function save( int $days ): void {
		update_option( self::OPTION, array( 'keep_days' => max( 0, $days ) ), false );
	}
}
