<?php
/**
 * Limits of one social network.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Text;

defined( 'ABSPATH' ) || exit;

/**
 * What a post on a network may look like. No credentials and no sending: that is the channel's job.
 */
final class Network {

	/**
	 * Constructor.
	 *
	 * @param string $id          Key, e.g. "mastodon".
	 * @param int    $limit       Longest text.
	 * @param bool   $bytes       Whether the limit counts bytes instead of characters.
	 * @param int    $link_length What a link counts, 0 for its real length.
	 * @param int    $hashtags    Most hashtags.
	 * @param int    $title_limit Longest separate title, 0 if the network has none.
	 * @param bool   $long        Whether the text is the description of an upload and carries the long disclosure.
	 */
	public function __construct(
		public readonly string $id,
		public readonly int $limit,
		public readonly bool $bytes = false,
		public readonly int $link_length = 0,
		public readonly int $hashtags = 3,
		public readonly int $title_limit = 0,
		public readonly bool $long = false
	) {}

	/**
	 * Length of a text as this network counts it. Code points are never fewer than the
	 * graphemes some networks count, so the result errs on the short side.
	 *
	 * @param string $text UTF-8 text.
	 * @param string $link Link contained in the text, empty if none.
	 */
	public function length( string $text, string $link = '' ): int {
		$length = $this->bytes ? strlen( $text ) : mb_strlen( $text, 'UTF-8' );
		if ( $this->link_length && '' !== $link && str_contains( $text, $link ) ) {
			$length += $this->link_length - ( $this->bytes ? strlen( $link ) : mb_strlen( $link, 'UTF-8' ) );
		}
		return $length;
	}
}
