<?php
/**
 * Result of a selection.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Selection;

defined( 'ABSPATH' ) || exit;

/**
 * Stories of one episode in their order, and everything that was left out.
 */
final class Selection {

	/**
	 * Constructor.
	 *
	 * @param Item[]   $items       Stories in the order of the episode.
	 * @param Reason[] $skipped     One entry per omitted event.
	 * @param int      $seconds     Estimated length of the whole episode, 0 without stories.
	 * @param int      $min_seconds Shortest length of the format.
	 * @param int      $max_seconds Length the selection does not exceed.
	 */
	public function __construct(
		public readonly array $items = array(),
		public readonly array $skipped = array(),
		public readonly int $seconds = 0,
		public readonly int $min_seconds = 0,
		public readonly int $max_seconds = 0
	) {}

	/**
	 * Whether there is enough for an episode of this format.
	 */
	public function is_enough(): bool {
		return array() !== $this->items && $this->seconds >= $this->min_seconds;
	}

	/**
	 * Input of Data\Episodes::set_items(); storing it blocks repetitions.
	 *
	 * @return array<int,array{event_id:int,updated_at:int}>
	 */
	public function episode_items(): array {
		return array_map(
			static fn( Item $item ): array => array(
				'event_id'   => $item->event->id,
				'updated_at' => Item::version_of( $item->event ),
			),
			$this->items
		);
	}
}
