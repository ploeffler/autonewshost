<?php
/**
 * Quota limits of the services.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Drivers;

use Autonewshost\Social\Core\Result;

defined( 'ABSPATH' ) || exit;

/**
 * After a service has said "not now", nothing is sent to it until then.
 */
final class Quota {

	private const PREFIX = 'anh_social_quota_';

	/**
	 * The refusal to report while a channel is blocked, else null.
	 *
	 * @param string $channel Channel id.
	 */
	public static function blocked( string $channel ): ?Result {
		$until = (int) get_transient( self::PREFIX . $channel );
		return $until > time() ? Result::failed( __( 'The quota of this service is used up.', 'autonewshost' ), $until - time() ) : null;
	}

	/**
	 * Blocks a channel and returns the refusal.
	 *
	 * @param string $channel Channel id.
	 * @param int    $seconds How long.
	 * @param string $error   Answer of the service.
	 */
	public static function block( string $channel, int $seconds, string $error ): Result {
		$seconds = max( MINUTE_IN_SECONDS, min( DAY_IN_SECONDS, $seconds ) );
		set_transient( self::PREFIX . $channel, time() + $seconds, $seconds );
		return Result::failed( $error, $seconds );
	}
}
