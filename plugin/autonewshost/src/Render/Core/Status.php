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
	 * Constructor.
	 *
	 * @param string $state    One of the constants; "waiting" means held back by a usage limit.
	 * @param int    $progress 0 to 100.
	 * @param string $message  Short note, never secrets.
	 */
	public function __construct(
		public readonly string $state,
		public readonly int $progress = 0,
		public readonly string $message = ''
	) {}
}
