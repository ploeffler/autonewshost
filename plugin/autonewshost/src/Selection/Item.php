<?php
/**
 * Value object: one story of a selection.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Selection;

use Autonewshost\Source\Event;

defined( 'ABSPATH' ) || exit;

/**
 * A chosen event with what the selection knows about it.
 */
final class Item {

	/**
	 * Constructor.
	 *
	 * @param Event  $event              The event.
	 * @param string $section            Slug of the section it counts for, empty without one.
	 * @param int    $seconds            Estimated spoken length.
	 * @param bool   $breaking           Whether it is breaking news.
	 * @param bool   $update             Whether the show already had it and it changed since.
	 * @param int[]  $blocked_source_ids Reports of this event that must not be named.
	 * @param bool   $preferred          Whether it is about a topic the newsroom puts first.
	 */
	public function __construct(
		public readonly Event $event,
		public readonly string $section,
		public readonly int $seconds,
		public readonly bool $breaking = false,
		public readonly bool $update = false,
		public readonly array $blocked_source_ids = array(),
		public readonly bool $preferred = false
	) {}

	/**
	 * State of the event as it is used, compared to detect later news.
	 *
	 * @param Event $event Event.
	 */
	public static function version_of( Event $event ): int {
		return max( $event->last_at, $event->updated_at );
	}
}
