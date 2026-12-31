<?php
/**
 * State of work at a renderer.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Answer of Renderer::poll().
 */
final class Status {

	public const RUNNING = 'running';
	public const WAITING = 'waiting';
	public const DONE    = 'done';
	public const FAILED  = 'failed';

	/**
	 * Cause of "waiting" or "failed": the account of the renderer has no credit. Another way
	 * that makes the wanted format then takes over at once, see Runner::pass_on().
	 */
	public const NO_CREDIT = 'no_credit';

	/**
	 * Cause of "failed": the renderer never answered. A free way then takes over after the
	 * first attempt, see Runner::failed_attempt().
	 */
	public const NO_ANSWER = 'no_answer';

	/**
	 * Constructor.
	 *
	 * @param string $state    One of the constants; "waiting" means held back by a usage limit.
	 * @param int    $progress 0 to 100.
	 * @param string $message  Short note, never secrets.
	 * @param string $cause    self::NO_CREDIT, self::NO_ANSWER or empty.
	 */
	public function __construct(
		public readonly string $state,
		public readonly int $progress = 0,
		public readonly string $message = '',
		public readonly string $cause = ''
	) {}
}
