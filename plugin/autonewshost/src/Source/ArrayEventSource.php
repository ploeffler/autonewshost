<?php
/**
 * In-memory event source.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Test double: serves the value objects it was given.
 */
final class ArrayEventSource implements EventSource {

	/**
	 * Events by id.
	 *
	 * @var array<int,Event>
	 */
	private array $events = array();

	/**
	 * Constructor.
	 *
	 * @param Event[]                $events  Events.
	 * @param array<int,Claim[]>     $claims  Claims by event id.
	 * @param array<int,SourceRef[]> $sources Reports by event id.
	 */
	public function __construct( array $events = array(), private array $claims = array(), private array $sources = array() ) {
		foreach ( $events as $event ) {
			$this->events[ $event->id ] = $event;
		}
	}

	public function events_since( int $ts, array $filter = array() ): array {
		$filter = Filter::from( $filter );
		$found  = array_values(
			array_filter(
				$this->events,
				static fn( Event $event ): bool => $event->activity_at() >= $ts && $filter->matches( $event )
			)
		);
		usort( $found, static fn( Event $a, Event $b ): int => array( $b->activity_at(), $b->id ) <=> array( $a->activity_at(), $a->id ) );
		return array_slice( $found, $filter->offset, $filter->limit );
	}

	public function event( int $id ): ?Event {
		return $this->events[ $id ] ?? null;
	}

	public function claims( int $event_id ): array {
		return $this->claims[ $event_id ] ?? array();
	}

	public function sources( int $event_id ): array {
		return $this->sources[ $event_id ] ?? array();
	}

	public function post_for( int $event_id ): ?int {
		$post_id = isset( $this->events[ $event_id ] ) ? $this->events[ $event_id ]->post_id : 0;
		return $post_id > 0 ? $post_id : null;
	}
}
