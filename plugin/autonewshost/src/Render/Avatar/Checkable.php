<?php
/**
 * An avatar service whose key can be checked for free.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Newsdesk\Connections\Status;

defined( 'ABSPATH' ) || exit;

/**
 * Optional for a Driver. Without it the page of the connections says that the provider offers
 * no check.
 */
interface Checkable {

	/**
	 * Checks the key. Must cost nothing, start and upload nothing, and answer within 8 seconds.
	 * Shown are the state, `account` as a short text and `error`, which must not contain the key.
	 *
	 * @param string $key   Key of the account.
	 * @param string $model Model that would be ordered, empty if the driver has none.
	 */
	public function check( string $key, string $model ): Status;
}
