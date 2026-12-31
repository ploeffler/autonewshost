<?php
/**
 * An avatar service that can tell that it did not charge an order.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

defined( 'ABSPATH' ) || exit;

/**
 * The price of an order is held against the limits until the service says that it was free.
 */
interface Gratis {

	/**
	 * Whether the result fetched with download() in this run was free. False if nobody knows.
	 *
	 * @param string $remote Result of submit().
	 */
	public function was_free( string $remote ): bool;
}
