<?php
/**
 * Answer of a hand-over target.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsletter\Handover;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable outcome of hand(). An edition is handed over at most once, so a failure is kept
 * and shown, never retried by itself.
 */
final class Outcome {

	/**
	 * Constructor; use the named constructors.
	 *
	 * @param bool   $ok        Whether the target took the edition.
	 * @param string $remote_id Id the target gave the edition.
	 * @param string $error     Message for the newsroom; empty when it worked.
	 */
	private function __construct(
		public readonly bool $ok,
		public readonly string $remote_id = '',
		public readonly string $error = ''
	) {}

	/**
	 * The target took the edition.
	 *
	 * @param string $remote_id Id the target gave the edition.
	 */
	public static function ok( string $remote_id = '' ): self {
		return new self( true, $remote_id );
	}

	/**
	 * The target refused; nothing was taken over.
	 *
	 * @param string $error Reason.
	 */
	public static function failed( string $error ): self {
		return new self( false, '', $error );
	}
}
