<?php
/**
 * Value object: one report behind an event.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

defined( 'ABSPATH' ) || exit;

/**
 * One report of a medium. The article text is deliberately not part of it.
 */
final class SourceRef {

	/**
	 * Constructor.
	 *
	 * @param int    $id           Report id, referenced by the evidence of claims.
	 * @param string $publisher    Medium.
	 * @param string $title        Headline of the report.
	 * @param string $url          Address of the report.
	 * @param int    $published_at Publication time, 0 if unknown.
	 * @param string $language     Two-letter code.
	 * @param string $country      Country of the medium.
	 * @param string $genre        Genre of the medium.
	 * @param bool   $secured      Official primary source.
	 * @param string $tier         full, teaser, meta or empty if unknown.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $publisher = '',
		public readonly string $title = '',
		public readonly string $url = '',
		public readonly int $published_at = 0,
		public readonly string $language = '',
		public readonly string $country = '',
		public readonly string $genre = '',
		public readonly bool $secured = false,
		public readonly string $tier = ''
	) {}
}
