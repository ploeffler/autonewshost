<?php
/**
 * What a driver publishes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Built by the module after approval and disclosure have been checked.
 */
final class Message {

	/**
	 * Constructor.
	 *
	 * @param string              $text       Text with the disclosure.
	 * @param string              $title      Title, may be empty.
	 * @param string              $link       Address, may be empty.
	 * @param string              $file       Path of the media file, empty if none.
	 * @param string              $mime       Its type.
	 * @param array<string,mixed> $disclosure Result of Disclosure\Label::for(), e.g. to set a
	 *                                        service's "synthetic media" flag.
	 * @param int                 $episode_id Episode.
	 */
	public function __construct(
		public readonly string $text,
		public readonly string $title,
		public readonly string $link,
		public readonly string $file,
		public readonly string $mime,
		public readonly array $disclosure,
		public readonly int $episode_id
	) {}
}
