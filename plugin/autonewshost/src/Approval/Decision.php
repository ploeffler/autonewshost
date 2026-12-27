<?php
/**
 * Outcome of an approval.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Approval;

defined( 'ABSPATH' ) || exit;

/**
 * What was decided, why and by whom.
 */
final class Decision {

	/**
	 * The episode has to be written and checked again.
	 */
	public const RETRY = 'retry';

	/**
	 * The decision cannot be made now.
	 */
	public const WAITING = 'waiting';

	/**
	 * Constructor.
	 *
	 * @param string   $status     A Status value, RETRY or WAITING.
	 * @param string[] $reasons    Names of failed rules, or why nothing was done.
	 * @param string   $actor_type Data\Log::VIRTUAL or REAL.
	 * @param int      $actor_id   Virtual staff or user id, 0 for the system.
	 */
	public function __construct(
		public readonly string $status,
		public readonly array $reasons = array(),
		public readonly string $actor_type = 'virtual',
		public readonly int $actor_id = 0
	) {}

	/**
	 * Whether the episode may go on.
	 */
	public function is_approved(): bool {
		return Status::APPROVED === $this->status;
	}
}
