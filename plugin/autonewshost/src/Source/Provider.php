<?php
/**
 * Access point for the event source.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

use Autonewshost\Newsdesk\Module as Newsdesk;

defined( 'ABSPATH' ) || exit;

/**
 * Hands out the event source: the own newsdesk, or Cross-Source Fact Check while it is active.
 */
final class Provider {

	/**
	 * The event source; null if the active Cross-Source Fact Check lacks version 1 of its interface.
	 */
	public static function get(): ?EventSource {
		$blocked = Newsdesk::blocked();
		if ( $blocked && ! self::factchecker_usable() ) {
			return null;
		}
		/**
		 * Filters the event source.
		 *
		 * @param EventSource $source Default: the own newsdesk, or Cross-Source Fact Check while it is active.
		 */
		$source = apply_filters( 'anh_event_source', $blocked ? new FactcheckerApi() : new NewsdeskSource() );
		return $source instanceof EventSource ? $source : null;
	}

	/**
	 * Whether Cross-Source Fact Check has version 1 of its interface (2.1.0 or newer).
	 */
	public static function factchecker_usable(): bool {
		return defined( 'FACTCHECKER_API_VERSION' ) && 1 === (int) FACTCHECKER_API_VERSION;
	}
}
