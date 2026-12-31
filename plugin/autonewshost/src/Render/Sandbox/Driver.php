<?php
/**
 * Contract of a sandbox provider.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\Status;

defined( 'ABSPATH' ) || exit;

/**
 * Runs a Task at one provider. Drivers are added with the filter `anh_sandbox_drivers`.
 * A driver does not count costs or check limits, Sandbox does that. Keys come from the
 * connections of the plugin; messages must never contain them.
 */
interface Driver {

	/**
	 * Short stable id, e.g. "anthropic" (letters, digits, "-"; at most 20).
	 */
	public function id(): string;

	/**
	 * Whether it is set up and switched on; both are off by default. Must be cheap.
	 */
	public function available(): Availability;

	/**
	 * Largest result file the provider hands out.
	 */
	public function max_result_bytes(): int;

	/**
	 * Most one run of a task can cost, in millionths of a US dollar.
	 *
	 * @param Task $task Task.
	 */
	public function ceiling( Task $task ): int;

	/**
	 * Puts the files into a new sandbox and starts the command.
	 *
	 * RenderException and RenderLimit say that nothing runs and nothing is billed; the driver
	 * has removed what it had created. Anything else leaves the ceiling counted.
	 *
	 * @param Task $task   Task.
	 * @param int  $budget Most it may cost, millionths of a US dollar; set it at the provider if it can.
	 * @return string Id of the session, not empty.
	 */
	public function start( Task $task, int $budget ): string;

	/**
	 * State of a session. It says done only if the result file is there, and ends a command
	 * that runs longer than its timeout.
	 *
	 * @param string $session Result of start().
	 * @param Task   $task    Without its files and command, only names, limits and ids.
	 */
	public function state( string $session, Task $task ): Status;

	/**
	 * Writes a result file into a local file.
	 *
	 * @param string $session Result of start().
	 * @param string $name    Task::$result.
	 * @param string $target  Local file, to be overwritten.
	 * @param int    $max     Largest size; stop and throw beyond it.
	 */
	public function download( string $session, string $name, string $target, int $max ): void;

	/**
	 * Ends the command. Unknown or ended sessions are fine.
	 *
	 * @param string $session Result of start().
	 */
	public function stop( string $session ): void;

	/**
	 * What the session has cost, in millionths of a US dollar; null if the provider does not say.
	 *
	 * @param string $session Result of start().
	 */
	public function cost( string $session ): ?int;

	/**
	 * Deletes the session and all its files at the provider. Unknown ids are fine; throws if
	 * it has to be tried again.
	 *
	 * @param string $session Result of start().
	 */
	public function remove( string $session ): void;
}
