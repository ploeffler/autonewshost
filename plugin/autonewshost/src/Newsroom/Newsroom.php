<?php
/**
 * A virtual newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

defined( 'ABSPATH' ) || exit;

/**
 * Data of one post of type `anh_newsroom`.
 */
final class Newsroom {

	/**
	 * Sets all fields.
	 *
	 * @param int                  $id          Post id.
	 * @param string               $key         Stable key, e.g. "allgemein"; may be empty.
	 * @param string               $name        Name.
	 * @param string               $description Description.
	 * @param string[]             $ressorts    Cross-Source Fact Check sections; empty means all.
	 * @param string               $language    Language code, e.g. "de".
	 * @param array<string,string> $style       Station style, see Repository::STYLE_FIELDS.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $key,
		public readonly string $name,
		public readonly string $description,
		public readonly array $ressorts,
		public readonly string $language,
		public readonly array $style
	) {}

	/**
	 * Topics of the orientation.
	 *
	 * @param string $field "topics_first" or "topics_never".
	 * @return string[]
	 */
	public function topics( string $field ): array {
		return array_values( array_filter( array_map( 'trim', explode( "\n", (string) ( $this->style[ $field ] ?? '' ) ) ), static fn( string $topic ): bool => '' !== $topic ) );
	}
}
