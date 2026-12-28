<?php
/**
 * Event source that reads the public interface of Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Factchecker\Api (version 1, Cross-Source Fact Check 2.1.0 or newer). Used only while that
 * plugin is active.
 */
final class FactcheckerApi extends ApiSource {

	protected static function api(): string {
		return '\Factchecker\Api';
	}

	/**
	 * The one place that asks an internal class, with the language of WordPress as fallback.
	 */
	protected static function target_language(): string {
		return class_exists( '\Factchecker\Lang\Target' )
			? (string) \Factchecker\Lang\Target::code()
			: strtolower( substr( (string) get_locale(), 0, 2 ) );
	}
}
