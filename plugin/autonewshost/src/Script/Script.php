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
		return implode( "\n\n", array_map( static fn( Segment $s ): string => $s->text, $this->segments ) );
	}

	/**
	 * Whether a person has changed a block by hand.
	 */
	public function is_edited(): bool {
		return in_array( Segment::ORIGIN_PERSON, array_column( $this->segments, 'origin' ), true );
	}

	/**
	 * Version of the script (SHA-256), for Data\Episodes::set_script(). Empty unless ready.
	 */
	public function hash(): string {
		if ( self::READY !== $this->status ) {
			return '';
		}
		$lines = array( $this->language );
		foreach ( $this->segments as $s ) {
			$lines[] = $s->type . '|' . $s->event_id . '|' . $s->text;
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
			'segments'      => array_map( 'get_object_vars', $this->segments ),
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
			$segments[] = new Segment( (string) $s['type'], (string) $s['text'], (int) $s['event_id'], (string) $s['origin'] );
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
