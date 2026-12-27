<?php
/**
 * AI access.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * The only way Autonewshost asks an AI model. Implementations never hold keys:
 * connections, limits and costs belong to Cross-Source Fact Check.
 */
interface Gateway {

	/**
	 * Runs one task.
	 *
	 * @param Request $request Task.
	 * @throws LimitReached     If the task cannot run now but may run later.
	 * @throws Unavailable      If there is no AI access at all.
	 * @throws GatewayException If the task itself is rejected.
	 */
	public function complete( Request $request ): Response;
}
