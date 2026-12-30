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
	 */
	public function __construct(
		public readonly array $data,
		public readonly string $connection = '',
		public readonly string $provider = '',
		public readonly float $usd = 0.0,
		public readonly bool $images = false
	) {}
}
