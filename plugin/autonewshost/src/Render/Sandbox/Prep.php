<?php
/**
 * What a provider has prepared for later orders.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

defined( 'ABSPATH' ) || exit;

/**
 * One answer: what stands at the provider, since when, and what it says about it.
 */
final class Prep {

	/** Nothing is prepared yet; an order sets it up as before. */
	public const NONE = 'none';

	/** Being set up right now. */
	public const PREPARING = 'preparing';

	/** Prepared and in use. */
	public const READY = 'ready';

	/** Built from other settings than the ones in force now. */
	public const STALE = 'stale';

	/** The last attempt did not work. */
	public const FAILED = 'failed';

	/**
	 * Constructor.
	 *
	 * @param string $state One of the constants.
	 * @param int    $since Unix time it became ready, 0 if it is not.
	 * @param string $note  What is going on, or why it failed.
	 */
	public function __construct(
		public readonly string $state,
		public readonly int $since = 0,
		public readonly string $note = ''
	) {}

	/**
	 * Nothing is prepared.
	 */
	public static function none(): self {
		return new self( self::NONE );
	}

	/**
	 * Prepared since a time.
	 *
	 * @param int    $since Unix time.
	 * @param string $note  What it is, if worth saying.
	 */
	public static function ready( int $since, string $note = '' ): self {
		return new self( self::READY, $since, $note );
	}

	/**
	 * Built from other settings than the ones in force now.
	 *
	 * @param int    $since Unix time it was built, 0 if unknown.
	 * @param string $note  What changed, if known.
	 */
	public static function stale( int $since = 0, string $note = '' ): self {
		return new self( self::STALE, $since, $note );
	}

	/**
	 * Being set up.
	 *
	 * @param string $note  Next step.
	 * @param int    $since Unix time, 0 if it was never ready.
	 */
	public static function preparing( string $note, int $since = 0 ): self {
		return new self( self::PREPARING, $since, $note );
	}

	/**
	 * The last attempt did not work.
	 *
	 * @param string $note Reason; never a key.
	 */
	public static function failed( string $note ): self {
		return new self( self::FAILED, 0, $note );
	}
}
