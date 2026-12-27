<?php
/**
 * A post that is wanted for a channel.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

defined( 'ABSPATH' ) || exit;

/**
 * What a text or reel component hands to Publisher::submit(). The language and whether the
 * content was approved automatically are taken from the episode, not from the caller.
 */
final class Post {

	/**
	 * Constructor.
	 *
	 * @param int    $episode_id    Approved episode the post belongs to.
	 * @param string $channel       Channel::id().
	 * @param string $text          Complete text with the disclosure (Label "short" for $kind).
	 * @param string $link          Public address to link to, or empty.
	 * @param int    $attachment_id Media file of this episode (meta `_anh_episode_id`), 0 for none.
	 * @param string $title         Title, for channels that have one.
	 * @param string $kind          A Disclosure\Label::KIND_* constant.
	 * @param string $part          Distinguishes several posts of one episode, e.g. reels: a-z, 0-9,
	 *                              at most 16 characters.
	 * @param int    $not_before    Planned time (Unix), 0 for as soon as released.
	 */
	public function __construct(
		public readonly int $episode_id,
		public readonly string $channel,
		public readonly string $text,
		public readonly string $link = '',
		public readonly int $attachment_id = 0,
		public readonly string $title = '',
		public readonly string $kind = 'post',
		public readonly string $part = '',
		public readonly int $not_before = 0
	) {}
}
