<?php
/**
 * Result of one rule.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Approval;

defined( 'ABSPATH' ) || exit;

/**
 * One rule and whether the episode passes it.
 */
final class Check {

	/**
	 * Constructor.
	 *
	 * @param string $rule   Rule name, see Rules::labels().
	 * @param bool   $ok     Passed.
	 * @param bool   $hard   Also applies on the level "auto".
	 * @param string $detail Short explanation, may be empty.
	 */
	public function __construct(
		public readonly string $rule,
		public readonly bool $ok,
		public readonly bool $hard = false,
		public readonly string $detail = ''
	) {}
}
