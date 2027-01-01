<?php
/**
 * AI answer.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Answer of one task. The content is unchecked model output.
 */
final class Response {

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $data       Decoded answer.
	 * @param string              $connection Connection that answered.
	 * @param string              $provider   Its driver.
	 * @param float               $usd        Cost in US dollars, 0 if unknown.
	 * @param bool                $images     Whether the pictures of the task were looked at.
	 * @param string              $model      Model that answered.
	 * @param string              $fallback   Model that stood in and why; empty when the first one answered.
	 */
	public function __construct(
		public readonly array $data,
		public readonly string $connection = '',
		public readonly string $provider = '',
		public readonly float $usd = 0.0,
		public readonly bool $images = false,
		public readonly string $model = '',
		public readonly string $fallback = ''
	) {}
}
