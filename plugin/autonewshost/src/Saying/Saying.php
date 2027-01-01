<?php
/**
 * One saying of the collection.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

defined( 'ABSPATH' ) || exit;

/**
 * A saying as the collection keeps it: the text, where it comes from, what the rights on it are,
 * and whether a person has released it. A saying of a fixed date (`day`) may come again every year.
 */
final class Saying {

	public const KIND_BAUERNREGEL = 'bauernregel';
	public const KIND_INSULT      = 'insult';
	public const KIND_PROVERB     = 'proverb';
	public const KIND_FORTUNE     = 'fortune';
	public const KIND_AI          = 'ai';

	/**
	 * Kinds of sayings. "ai" is written by a model, all others stand in a collection or come
	 * from a source of its own.
	 */
	public const KINDS = array( self::KIND_BAUERNREGEL, self::KIND_INSULT, self::KIND_PROVERB, self::KIND_FORTUNE, self::KIND_AI );

	/**
	 * Constructor.
	 *
	 * @param int    $id       Post id in the collection, 0 for one not stored yet.
	 * @param string $text     The saying itself, without announcement.
	 * @param string $kind     One of KINDS.
	 * @param string $language Language of the text.
	 * @param string $origin   Where it comes from, for people and for the rights.
	 * @param string $rights   What the rights on it are, as a note.
	 * @param string $source   Id of the source it was fetched from.
	 * @param string $day      Fixed date as MM-DD, empty for none.
	 * @param string $note     One sentence of explanation, empty for none.
	 * @param bool   $approved Whether a person has released it.
	 * @param bool   $blocked  Whether it is out of use.
	 * @param int    $used_at  When it was last used, 0 for never.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $text,
		public readonly string $kind = self::KIND_PROVERB,
		public readonly string $language = 'de',
		public readonly string $origin = '',
		public readonly string $rights = '',
		public readonly string $source = '',
		public readonly string $day = '',
		public readonly string $note = '',
		public readonly bool $approved = false,
		public readonly bool $blocked = false,
		public readonly int $used_at = 0
	) {}

	/**
	 * Whether the saying may go on air: released, not blocked, with text, in the right language
	 * and without a name of a person.
	 *
	 * @param string $language Language of the episode.
	 */
	public function usable( string $language ): bool {
		return $this->approved && ! $this->blocked && '' !== trim( $this->text )
		&& Names::none( $this->text ) && $this->language === $language;
	}

	/**
	 * The saying as stored data.
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'id'       => $this->id,
			'text'     => $this->text,
			'kind'     => $this->kind,
			'language' => $this->language,
			'origin'   => $this->origin,
			'rights'   => $this->rights,
			'source'   => $this->source,
			'day'      => $this->day,
			'note'     => $this->note,
			'approved' => $this->approved,
			'blocked'  => $this->blocked,
			'used_at'  => $this->used_at,
		);
	}

	/**
	 * A saying from stored data, unknown kinds fall back to a proverb.
	 *
	 * @param array<string,mixed> $data Stored fields.
	 */
	public static function from_array( array $data ): self {
		$kind = is_string( $data['kind'] ?? null ) && in_array( $data['kind'], self::KINDS, true ) ? $data['kind'] : self::KIND_PROVERB;
		return new self(
			(int) ( $data['id'] ?? 0 ),
			trim( (string) ( $data['text'] ?? '' ) ),
			$kind,
			(string) ( $data['language'] ?? 'de' ),
			(string) ( $data['origin'] ?? '' ),
			(string) ( $data['rights'] ?? '' ),
			(string) ( $data['source'] ?? '' ),
			(string) ( $data['day'] ?? '' ),
			(string) ( $data['note'] ?? '' ),
			! empty( $data['approved'] ),
			! empty( $data['blocked'] ),
			(int) ( $data['used_at'] ?? 0 )
		);
	}

	/**
	 * Fingerprint of the text, so that a saying that is imported twice stays one.
	 */
	public function hash(): string {
		return hash( 'sha256', Dict::normal( $this->text ) );
	}
}
