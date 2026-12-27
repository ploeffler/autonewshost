<?php
/**
 * Answer of a channel driver.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable outcome of test(), publish() or delete().
 */
final class Result {

	public const OK          = 'ok';
	public const FAILED      = 'failed';      // Refused: nothing happened.
	public const UNKNOWN     = 'unknown';     // It may have happened.
	public const UNSUPPORTED = 'unsupported'; // The service cannot do this.

	/**
	 * Constructor; use the named constructors.
	 *
	 * @param string $status      One of the constants.
	 * @param string $remote_id   Id of the post at the service.
	 * @param string $url         Public address of the post.
	 * @param string $error       Message for the log; drivers need not remove secrets.
	 * @param int    $retry_after Seconds to wait before the next attempt.
	 */
	private function __construct(
		public readonly string $status,
		public readonly string $remote_id = '',
		public readonly string $url = '',
		public readonly string $error = '',
		public readonly int $retry_after = 0
	) {}

	/**
	 * Success.
	 *
	 * @param string $remote_id Id of the post; required for publish().
	 * @param string $url       Public address.
	 */
	public static function ok( string $remote_id = '', string $url = '' ): self {
		return new self( self::OK, $remote_id, $url );
	}

	/**
	 * Refused; nothing was published or deleted.
	 *
	 * @param string $error       Reason.
	 * @param int    $retry_after Seconds.
	 */
	public static function failed( string $error, int $retry_after = 0 ): self {
		return new self( self::FAILED, '', '', $error, max( 0, $retry_after ) );
	}

	/**
	 * Outcome unclear.
	 *
	 * @param string $error Reason.
	 */
	public static function unknown( string $error ): self {
		return new self( self::UNKNOWN, '', '', $error );
	}

	/**
	 * The service has no such function.
	 */
	public static function unsupported(): self {
		return new self( self::UNSUPPORTED );
	}

	/**
	 * Whether it worked.
	 */
	public function is_ok(): bool {
		return self::OK === $this->status;
	}
}
