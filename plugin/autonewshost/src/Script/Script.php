<?php
/**
 * Script of an episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

use Autonewshost\Disclosure\Label;

defined( 'ABSPATH' ) || exit;

/**
 * What is spoken in an episode. Only a "ready" script may be used further.
 */
final class Script {

	public const READY   = 'ready';
	public const WAITING = 'waiting';
	public const EMPTY   = 'empty';

	/**
	 * Constructor.
	 *
	 * @param string                                      $status        ready, waiting (try again later) or empty (no story).
	 * @param string                                      $language      de or en.
	 * @param bool                                        $auto_approved Whether the disclosure says that no human approves it.
	 * @param Segment[]                                   $segments      Blocks in order.
	 * @param array<int,array{event_id:int,reason:string}> $skipped      Stories left out.
	 * @param array<int,array{event_id:int,note:string}>   $notes        What happened while writing.
	 */
	public function __construct(
		public readonly string $status,
		public readonly string $language,
		public readonly bool $auto_approved = false,
		public readonly array $segments = array(),
		public readonly array $skipped = array(),
		public readonly array $notes = array()
	) {}

	/**
	 * The whole spoken text.
	 */
	public function text(): string {
		return implode( "\n\n", array_map( static fn( Segment $s ): string => $s->text, $this->spoken() ) );
	}

	/**
	 * The blocks somebody speaks, by their position in the script.
	 *
	 * @return array<int,Segment>
	 */
	public function spoken(): array {
		return array_filter( $this->segments, static fn( Segment $s ): bool => ! $s->is_video() );
	}

	/**
	 * The own videos, by their position in the script.
	 *
	 * @return array<int,Segment>
	 */
	public function videos(): array {
		return array_filter( $this->segments, static fn( Segment $s ): bool => $s->is_video() );
	}

	/**
	 * Length of all own videos together, in seconds.
	 */
	public function video_seconds(): float {
		return array_sum( array_map( static fn( Segment $s ): float => OwnVideo::seconds( $s->video ), $this->videos() ) );
	}

	/**
	 * Whether a person has changed a block by hand.
	 */
	public function is_edited(): bool {
		return in_array( Segment::ORIGIN_PERSON, array_column( $this->segments, 'origin' ), true );
	}

	/**
	 * Staff ids of the speakers in the order of their first block; empty if the episode has
	 * one presenter, who is chosen when it is produced.
	 *
	 * @return int[]
	 */
	public function speakers(): array {
		return array_values( array_unique( array_filter( array_column( $this->segments, 'speaker' ) ) ) );
	}

	/**
	 * Whether people talk to each other. Such a script cannot do with fewer people or voices.
	 */
	public function is_talk(): bool {
		return array() !== array_intersect( array( 'question', 'answer', 'position' ), array_column( $this->segments, 'role' ) );
	}

	/**
	 * Whether it is a discussion: a host and participants who report positions.
	 */
	public function is_discussion(): bool {
		return in_array( 'position', array_column( $this->segments, 'role' ), true );
	}

	/**
	 * The same script with other blocks.
	 *
	 * @param Segment[] $segments Blocks in order.
	 */
	public function with_segments( array $segments ): self {
		return new self( $this->status, $this->language, $this->auto_approved, $segments, $this->skipped, $this->notes );
	}

	/**
	 * The same script with more notes.
	 *
	 * @param array<int,array<string,mixed>> $notes Notes.
	 */
	public function with_notes( array $notes ): self {
		return new self( $this->status, $this->language, $this->auto_approved, $this->segments, $this->skipped, array_merge( $this->notes, $notes ) );
	}

	/**
	 * Version of the script (SHA-256), for Data\Episodes::set_script(). Empty unless ready.
	 * Speakers, roles, claims and videos count only where they are set, so older scripts keep their version.
	 */
	public function hash(): string {
		if ( self::READY !== $this->status ) {
			return '';
		}
		$lines = array( $this->language );
		foreach ( $this->segments as $s ) {
			$lines[] = $s->type . '|' . $s->event_id . ( $s->speaker ? '@' . $s->speaker : '' ) . ( '' === $s->role ? '' : '#' . $s->role ) . ( $s->claims ? '~' . implode( ',', $s->claims ) : '' ) . ( $s->section ? '!' : '' ) . '|' . ( $s->video ? OwnVideo::line( $s->video ) : $s->text );
		}
		return hash( 'sha256', implode( "\n", $lines ) );
	}

	/**
	 * The content as Disclosure\Gate::assert() checks it.
	 *
	 * @return array<string,mixed>
	 */
	public function payload(): array {
		return array(
			'disclosure'    => Label::for(
				Label::KIND_EPISODE,
				array(
					'language'      => $this->language,
					'auto_approved' => $this->auto_approved,
				)
			),
			'auto_approved' => $this->auto_approved,
			'spoken'        => $this->text(),
		);
	}

	/**
	 * Plain data for storing.
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'status'        => $this->status,
			'language'      => $this->language,
			'auto_approved' => $this->auto_approved,
			'hash'          => $this->hash(),
			'segments'      => array_map( static fn( Segment $s ): array => $s->to_array(), $this->segments ),
			'skipped'       => $this->skipped,
			'notes'         => $this->notes,
		);
	}

	/**
	 * Reads the data of to_array().
	 *
	 * @param array<string,mixed> $data Stored script.
	 */
	public static function from_array( array $data ): self {
		$segments = array();
		foreach ( (array) ( $data['segments'] ?? array() ) as $s ) {
			$segments[] = new Segment( (string) $s['type'], (string) $s['text'], (int) $s['event_id'], (string) $s['origin'], (int) ( $s['speaker'] ?? 0 ), (string) ( $s['role'] ?? '' ), array_map( 'strval', (array) ( $s['claims'] ?? array() ) ), isset( $s['video'] ) ? OwnVideo::data( (array) $s['video'] ) : array(), ! empty( $s['section'] ) );
		}
		return new self(
			(string) ( $data['status'] ?? self::EMPTY ),
			(string) ( $data['language'] ?? 'de' ),
			! empty( $data['auto_approved'] ),
			$segments,
			(array) ( $data['skipped'] ?? array() ),
			(array) ( $data['notes'] ?? array() )
		);
	}
}
