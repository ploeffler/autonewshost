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
	 * What a block of type story is for in shows that tell a story in several blocks.
	 */
	public const ROLES = array( 'known', 'open', 'outlook', 'agreement', 'difference', 'question', 'answer' );

	/**
	 * Constructor.
	 *
	 * @param string $type     intro, alert, headlines, story, recap or outro.
	 * @param string $text     Spoken text.
	 * @param int    $event_id Event of a story, 0 otherwise.
	 * @param string $origin   Who worded it: template, ai, source (wording of the material) or person (changed by hand).
	 * @param int    $speaker  Staff id of who speaks it, 0 if the episode has one presenter.
	 * @param string $role     One of ROLES, empty for a story in one block and for all other types.
	 */
	public function __construct(
		public readonly string $type,
		public readonly string $text,
		public readonly int $event_id = 0,
		public readonly string $origin = self::ORIGIN_TEMPLATE,
		public readonly int $speaker = 0,
		public readonly string $role = ''
	) {}

	/**
	 * The same block with other words.
	 *
	 * @param string $text   Spoken text.
	 * @param string $origin Who worded it.
	 */
	public function reworded( string $text, string $origin ): self {
		return new self( $this->type, $text, $this->event_id, $origin, $this->speaker, $this->role );
	}

	/**
	 * The same block spoken by somebody else.
	 *
	 * @param int $speaker Staff id.
	 */
	public function spoken_by( int $speaker ): self {
		return new self( $this->type, $this->text, $this->event_id, $this->origin, $speaker, $this->role );
	}

	/**
	 * Plain data for storing; speaker and role only if there are any.
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		$data = get_object_vars( $this );
		if ( ! $this->speaker ) {
			unset( $data['speaker'] );
		}
		if ( '' === $this->role ) {
			unset( $data['role'] );
		}
		return $data;
	}
}
