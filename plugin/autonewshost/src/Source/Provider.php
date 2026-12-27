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
	 * The event source, null without a usable Cross-Source Fact Check or its interface version 1.
	 */
	public static function get(): ?EventSource {
		if ( ! Plugin::requirements_met() || ! defined( 'FACTCHECKER_API_VERSION' )
			|| 1 !== (int) FACTCHECKER_API_VERSION ) {
			return null;
		}
		/**
		 * Filters the event source.
		 *
		 * @param EventSource $source Default: the public interface of Cross-Source Fact Check.
		 */
		$source = apply_filters( 'anh_event_source', new FactcheckerApi() );
		return $source instanceof EventSource ? $source : null;
	}
}
