<?php
/**
 * Whether a renderer can work.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Answer of Renderer::available().
 */
final class Availability {

	public const VIDEO = 'video';
	public const AUDIO = 'audio';

	/**
	 * Constructor.
	 *
	 * @param bool     $ok      Whether jobs can be submitted.
	 * @param string   $reason  Why not, for people.
	 * @param string[] $formats Formats it makes (self::VIDEO, self::AUDIO).
	 */
	public function __construct(
		public readonly bool $ok,
		public readonly string $reason = '',
		public readonly array $formats = array( self::VIDEO, self::AUDIO )
	) {}
}
