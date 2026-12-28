<?php
/**
 * File jobs through Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\OpenHands;

defined( 'ABSPATH' ) || exit;

/**
 * Factchecker\Api of version 1.x (Factchecker 2.1). Used only while that plugin is active.
 */
final class FactcheckerJobs extends ApiJobs {

	protected function api(): string {
		return '\Factchecker\Api';
	}

	public function exists(): bool {
		return defined( 'FACTCHECKER_API_VERSION' ) && 1 === (int) FACTCHECKER_API_VERSION && parent::exists();
	}
}
