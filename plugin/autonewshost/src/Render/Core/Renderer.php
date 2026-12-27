<?php
/**
 * Contract of a renderer.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a RenderJob into one result. Renderers are added with the filter `anh_renderers`.
 *
 * The work may take longer than one request: submit() starts it, later runs call poll()
 * and, once it says done, fetch(). A renderer that works at once returns a remote id
 * whose state is already done; the run fetches it right away.
 *
 * submit(), poll() and fetch() throw RenderLimit to wait and RenderException (or anything
 * else) to count a failed attempt. Messages must never contain secrets.
 */
interface Renderer {

	/**
	 * Short stable id, e.g. "openhands" or "local" (letters, digits, "_", "-"; at most 40).
	 */
	public function id(): string;

	/**
	 * Whether it can take jobs now, and which formats it makes. Must be cheap.
	 */
	public function available(): Availability;

	/**
	 * Starts the work.
	 *
	 * @param RenderJob $job What to make.
	 * @return string Id of the work at the renderer, not empty, at most 190 characters.
	 */
	public function submit( RenderJob $job ): string;

	/**
	 * State of started work.
	 *
	 * @param string $remote Result of submit().
	 */
	public function poll( string $remote ): Status;

	/**
	 * Result of finished work.
	 *
	 * @param string $remote Result of submit().
	 */
	public function fetch( string $remote ): Result;

	/**
	 * Stops work that is no longer wanted. Best effort; unknown ids are ignored.
	 *
	 * @param string $remote Result of submit().
	 */
	public function cancel( string $remote ): void;
}
