<?php
/**
 * Access point for the AI.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

use Autonewshost\Newsdesk\Module as Newsdesk;

defined( 'ABSPATH' ) || exit;

/**
 * Hands out the AI access: the own connections, or Cross-Source Fact Check while it is active.
 */
final class Provider {

	/**
	 * The AI access; null only if a filter returns something else.
	 */
	public static function get(): ?Gateway {
		/**
		 * Filters the AI access.
		 *
		 * @param Gateway $gateway Default: the own connections, or Cross-Source Fact Check while it is active.
		 */
		$gateway = apply_filters( 'anh_ai_gateway', Newsdesk::blocked() ? new FactcheckerAi() : new NewsdeskAi() );
		return $gateway instanceof Gateway ? $gateway : null;
	}
}
