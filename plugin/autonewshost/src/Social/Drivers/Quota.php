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
 * After a service has said "not now", nothing is sent to this account until then.
 */
final class Quota {

	private const PREFIX = 'anh_social_quota_';

	/**
	 * The refusal to report while an account is blocked, else null.
	 *
	 * @param string $channel Channel id.
	 * @param string $account Credentials::$account.
	 */
	public static function blocked( string $channel, string $account ): ?Result {
		$until = (int) get_transient( self::name( $channel, $account ) );
		return $until > time() ? Result::failed( __( 'The quota of this service is used up.', 'autonewshost' ), $until - time() ) : null;
	}

	/**
	 * Blocks an account and returns the refusal.
	 *
	 * @param string $channel Channel id.
	 * @param string $account Credentials::$account.
	 * @param int    $seconds How long.
	 * @param string $error   Answer of the service.
	 */
	public static function block( string $channel, string $account, int $seconds, string $error ): Result {
		$seconds = max( MINUTE_IN_SECONDS, min( DAY_IN_SECONDS, $seconds ) );
		set_transient( self::name( $channel, $account ), time() + $seconds, $seconds );
		return Result::failed( $error, $seconds );
	}

	/**
	 * Name of the transient. The connection id already contains the channel.
	 *
	 * @param string $channel Channel id.
	 * @param string $account Connection id, empty for credentials without one.
	 */
	private static function name( string $channel, string $account ): string {
		return self::PREFIX . ( '' === $account ? $channel : $account );
	}
}
