<?php
/**
 * Part of a script.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

defined( 'ABSPATH' ) || exit;

/**
 * One spoken block.
 */
final class Segment {

	public const ORIGIN_TEMPLATE = 'template';
	public const ORIGIN_AI       = 'ai';
	public const ORIGIN_SOURCE   = 'source';
	public const ORIGIN_PERSON   = 'person';

	/**
	 * Constructor.
	 *
	 * @param string $type     intro, alert, headlines, story, recap or outro.
	 * @param string $text     Spoken text.
	 * @param int    $event_id Event of a story, 0 otherwise.
	 * @param string $origin   Who worded it: template, ai, source (wording of the material) or person (changed by hand).
	 */
	public function __construct(
		public readonly string $type,
		public readonly string $text,
		public readonly int $event_id = 0,
		public readonly string $origin = self::ORIGIN_TEMPLATE
	) {}
}
