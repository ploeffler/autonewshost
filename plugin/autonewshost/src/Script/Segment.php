<?php
/**
 * Part of a script.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

use Autonewshost\Source\Claim;

defined( 'ABSPATH' ) || exit;

/**
 * One spoken block, or an own video that runs between them and has no text. A block of the
 * commentary section that a show can switch on is marked as such.
 */
final class Segment {

	public const ORIGIN_TEMPLATE = 'template';
	public const ORIGIN_AI       = 'ai';
	public const ORIGIN_SOURCE   = 'source';
	public const ORIGIN_PERSON   = 'person';

	/**
	 * Type of a block that shows an own video.
	 */
	public const VIDEO = 'video';

	/**
	 * What a block of type story is for in shows that tell a story in several blocks.
	 */
	public const ROLES = array( 'known', 'open', 'outlook', 'agreement', 'difference', 'question', 'answer', 'facts', 'round', 'position', 'summary', 'analysis', 'comment', 'counter' );

	/**
	 * Role of the announcement of the station before and after the episode. Not one of ROLES:
	 * it is no block of a story and no format asks for it.
	 */
	public const STATION = 'station';

	/**
	 * Constructor.
	 *
	 * @param string   $type     intro, alert, headlines, story, recap, outro or VIDEO.
	 * @param string   $text     Spoken text.
	 * @param int      $event_id Event of a story, 0 otherwise.
	 * @param string   $origin   Who worded it: template, ai, source (wording of the material) or person (changed by hand).
	 * @param int      $speaker  Staff id of who speaks it, 0 if the episode has one presenter.
	 * @param string   $role     One of ROLES or STATION, empty for a story in one block and for all other types.
	 * @param string[] $claims   Claims a block of a discussion rests on, see claim_key().
	 * @param array    $video    Only for VIDEO: which one and how it is shown, see OwnVideo::data().
	 * @param bool     $section  Whether it belongs to the commentary section of an episode that is no analysis itself.
	 * @param array    $data     Only for a block of a source outside the newsdesk: the values it rests on, so that the picture shows what the words say. The renderer checks them again.
	 */
	public function __construct(
		public readonly string $type,
		public readonly string $text,
		public readonly int $event_id = 0,
		public readonly string $origin = self::ORIGIN_TEMPLATE,
		public readonly int $speaker = 0,
		public readonly string $role = '',
		public readonly array $claims = array(),
		public readonly array $video = array(),
		public readonly bool $section = false,
		public readonly array $data = array()
	) {}

	/**
	 * Whether the block shows an own video instead of speaking.
	 */
	public function is_video(): bool {
		return self::VIDEO === $this->type;
	}

	/**
	 * How a block refers to a claim. Not every source of events numbers its claims, and a claim
	 * that was reworded since is not the same one.
	 *
	 * @param Claim $claim Claim.
	 */
	public static function claim_key( Claim $claim ): string {
		return substr( hash( 'sha256', $claim->text ), 0, 16 );
	}

	/**
	 * The same block with other words.
	 *
	 * @param string $text   Spoken text.
	 * @param string $origin Who worded it.
	 */
	public function reworded( string $text, string $origin ): self {
		return new self( $this->type, $text, $this->event_id, $origin, $this->speaker, $this->role, $this->claims, $this->video, $this->section, $this->data );
	}

	/**
	 * The same block as part of the commentary section of an episode.
	 */
	public function as_section(): self {
		return new self( $this->type, $this->text, $this->event_id, $this->origin, $this->speaker, $this->role, $this->claims, $this->video, true, $this->data );
	}

	/**
	 * The same block spoken by somebody else.
	 *
	 * @param int $speaker Staff id.
	 */
	public function spoken_by( int $speaker ): self {
		return new self( $this->type, $this->text, $this->event_id, $this->origin, $speaker, $this->role, $this->claims, $this->video, $this->section, $this->data );
	}

	/**
	 * Plain data for storing; speaker, role, claims and video only if there are any.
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
		if ( ! $this->claims ) {
			unset( $data['claims'] );
		}
		if ( ! $this->video ) {
			unset( $data['video'] );
		}
		if ( ! $this->section ) {
			unset( $data['section'] );
		}
		if ( ! $this->data ) {
			unset( $data['data'] );
		}
		return $data;
	}
}
