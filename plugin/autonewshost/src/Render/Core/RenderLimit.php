<?php
/**
 * The job waits for something outside itself.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * The job waits; no attempt is counted and no other renderer is tried, which might cost.
 */
final class RenderLimit extends RenderException {

	/**
	 * Seconds until the next attempt, 0 for the waiting time of the runner. Set where the reason for
	 * waiting passes by itself, such as a picture the image service is making right now.
	 */
	private int $delay;

	/**
	 * Constructor.
	 *
	 * @param string $message Why it waits.
	 * @param int    $delay   Seconds until the next attempt, 0 for the waiting time of the runner.
	 */
	public function __construct( string $message = '', int $delay = 0 ) {
		parent::__construct( $message );
		$this->delay = max( 0, $delay );
	}

	/**
	 * Seconds until the next attempt, 0 for the waiting time of the runner.
	 */
	public function delay(): int {
		return $this->delay;
	}
}
