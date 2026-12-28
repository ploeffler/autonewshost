<?php
/**
 * AI access through Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the public interface of Cross-Source Fact Check 2.1 (Factchecker\Api::ai()). Used only
 * while that plugin is active.
 */
final class FactcheckerAi extends ApiGateway {

	protected const FAILED = 'factchecker_ai_failed';

	/**
	 * The call of the public interface, null if this Factchecker has none.
	 */
	protected static function api(): ?callable {
		if ( ! defined( 'FACTCHECKER_API_VERSION' )
			|| version_compare( (string) FACTCHECKER_API_VERSION, '1.0', '<' )
			|| version_compare( (string) FACTCHECKER_API_VERSION, '2.0', '>=' )
			|| ! is_callable( array( '\\Factchecker\\Api', 'ai' ) ) ) {
			return null;
		}
		return array( '\\Factchecker\\Api', 'ai' );
	}
}
