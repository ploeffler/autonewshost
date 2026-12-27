<?php
/**
 * Access point for the event source.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

use Autonewshost\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Hands out the event source.
 */
final class Provider {

	/**
	 * The event source, null without a usable Cross-Source Fact Check.
	 */
	public static function get(): ?EventSource {
		if ( ! Plugin::requirements_met() ) {
			return null;
		}
		/**
		 * Filters the event source.
		 *
		 * @param EventSource $source Default: the internal access to Cross-Source Fact Check.
		 */
		$source = apply_filters( 'anh_event_source', new FactcheckerStore() );
		return $source instanceof EventSource ? $source : null;
	}
}
