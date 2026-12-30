<?php
/**
 * One invitation as it is stored.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Einladung;

defined( 'ABSPATH' ) || exit;

/**
 * Read by Store. Holds neither links nor codes nor their hashes.
 */
final class Invitation {

	public const OPEN      = 'open';
	public const EXPIRED   = 'expired';
	public const ACCEPTED  = 'accepted';
	public const WITHDRAWN = 'withdrawn';
	public const REPLACED  = 'replaced';
	public const LAPSED    = 'lapsed';

	/**
	 * Use Store::get().
	 *
	 * @param int    $id       Id.
	 * @param int    $newsroom Newsroom id.
	 * @param int    $inviter  User who is responsible for it: invited or sent it last.
	 * @param string $email    Address.
	 * @param string $role     Role key.
	 * @param string $message  Personal message, may be empty.
	 * @param string $language Language code of the mail.
	 * @param string $state    One of the constants.
	 * @param int    $end      Unix time when it expires, or when it ended.
	 * @param int    $sent     Unix time of the last mail.
	 * @param bool   $mailed   Whether WordPress has handed the last mail over.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $newsroom,
		public readonly int $inviter,
		public readonly string $email,
		public readonly string $role,
		public readonly string $message,
		public readonly string $language,
		public readonly string $state,
		public readonly int $end,
		public readonly int $sent,
		public readonly bool $mailed
	) {}

	/**
	 * Whether somebody of the newsroom can still send or withdraw it.
	 */
	public function pending(): bool {
		return in_array( $this->state, array( self::OPEN, self::EXPIRED ), true );
	}
}
