<?php
/**
 * AI task.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * One task for the AI.
 */
final class Request {

	/**
	 * Constructor.
	 *
	 * @param string              $purpose    What the task is for, e.g. "script_story".
	 * @param string              $prompt     Material and task.
	 * @param string              $system     Instructions.
	 * @param array<string,mixed> $schema     JSON schema of the answer.
	 * @param string              $tier       routine, check or hard.
	 * @param int                 $show_id    Show the costs belong to, 0 if none.
	 * @param int                 $episode_id Episode the costs belong to, 0 if none.
	 */
	public function __construct(
		public readonly string $purpose,
		public readonly string $prompt,
		public readonly string $system = '',
		public readonly array $schema = array(),
		public readonly string $tier = 'check',
		public readonly int $show_id = 0,
		public readonly int $episode_id = 0
	) {}
}
