<?php
/**
 * Event source narrowed to one event.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Approval;

use Autonewshost\Source\Event;
use Autonewshost\Source\EventSource;

defined( 'ABSPATH' ) || exit;

/**
 * A breaking news job is about one event: the selection only sees that one, with all
 * rules of the show applied to it.
 */
final class OneEvent implements EventSource {

	/**
	 * Constructor.
	 *
	 * @param EventSource $source   Events.
	 * @param int         $event_id The event.
	 */
	public function __construct( private readonly EventSource $source, private readonly int $event_id ) {}

	public function events_since( int $ts, array $filter = array() ): array {
		if ( ! empty( $filter['offset'] ) ) {
			return array();
		}
		$event = $this->source->event( $this->event_id );
		return $event && $event->activity_at() >= $ts ? array( $event ) : array();
	}

	public function event( int $id ): ?Event {
		return $this->source->event( $id );
	}

	public function claims( int $event_id ): array {
		return $this->source->claims( $event_id );
	}

	public function sources( int $event_id ): array {
		return $this->source->sources( $event_id );
	}

	public function post_for( int $event_id ): ?int {
		return $this->source->post_for( $event_id );
	}
}
