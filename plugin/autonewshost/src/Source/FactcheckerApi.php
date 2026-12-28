<?php
/**
 * Event source that reads the public interface of Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Factchecker\Api (version 1, Cross-Source Fact Check 2.1.0 or newer). Only events with a
 * published post that is not password protected are visible.
 *
 * The interface knows fewer filters than Filter, so every event is filtered here again. One
 * instance keeps the answers it got: ask Provider for a new one to see later changes.
 */
final class FactcheckerApi implements EventSource {

	/**
	 * Largest page the interface serves.
	 */
	private const PER_PAGE = 100;

	/**
	 * Lists events: callable(array $args): array.
	 *
	 * @var callable
	 */
	private $list_events;

	/**
	 * Reads one event: callable(int $id): ?array.
	 *
	 * @var callable
	 */
	private $one_event;

	/**
	 * Raw events by id.
	 *
	 * @var array<int,array<string,mixed>|null>
	 */
	private array $items = array();

	/**
	 * Raw pages by their arguments.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $pages = array();

	/**
	 * Constructor.
	 *
	 * @param callable|null $list_events Replaces Factchecker\Api::events() (tests).
	 * @param callable|null $one_event   Replaces Factchecker\Api::event() (tests).
	 */
	public function __construct( ?callable $list_events = null, ?callable $one_event = null ) {
		$this->list_events = $list_events ?? array( '\Factchecker\Api', 'events' );
		$this->one_event   = $one_event ?? array( '\Factchecker\Api', 'event' );
	}

	public function events_since( int $ts, array $filter = array() ): array {
		$filter = Filter::from( $filter );
		if ( array() === $filter->ratings ) {
			return array();
		}
		$args = array( 'per_page' => self::PER_PAGE );
		if ( $ts > 0 ) {
			$args['changed_since'] = $ts;
		}
		if ( $filter->until ) {
			$args['until'] = $filter->until; // Compares the first report, so it only narrows the pages.
		}
		if ( null !== $filter->ratings && 1 === count( $filter->ratings ) ) {
			$args['rating'] = $filter->ratings[0];
		}
		if ( true === $filter->breaking ) {
			$args['breaking'] = true; // "Was breaking news"; whether it still is gets checked below.
		}
		$found  = array();
		$wanted = $filter->offset + $filter->limit;
		$page   = 1;
		do {
			$answer = $this->page( $args + array( 'page' => $page ) );
			foreach ( (array) ( $answer['items'] ?? array() ) as $item ) {
				$event = $this->to_event( (array) $item );
				if ( $filter->matches( $event ) ) {
					$found[ $event->id ] = $event; // By id: the pages may shift while we read them.
				}
			}
			$enough = count( $found ) >= $wanted;
		} while ( ! $enough && $page++ < (int) ( $answer['pages'] ?? 0 ) );
		return array_slice( array_values( $found ), $filter->offset, $filter->limit );
	}

	public function event( int $id ): ?Event {
		$item = $this->item( $id );
		return $item ? $this->to_event( $item ) : null;
	}

	public function claims( int $event_id ): array {
		$claims = array();
		foreach ( array_values( (array) ( $this->item( $event_id )['claims'] ?? array() ) ) as $position => $claim ) {
			$evidence = array();
			foreach ( (array) ( $claim['evidence'] ?? array() ) as $entry ) {
				$evidence[] = array(
					'source_id' => (int) ( $entry['article_id'] ?? 0 ),
					'publisher' => (string) ( $entry['publisher'] ?? '' ),
					'url'       => (string) ( $entry['url'] ?? '' ),
					'stance'    => (string) ( $entry['stance'] ?? '' ),
					'quote'     => (string) ( $entry['quote'] ?? '' ),
				);
			}
			$claims[] = new Claim(
				0, // The interface gives claims no id.
				$event_id,
				$position,
				(string) ( $claim['text'] ?? '' ),
				(string) ( $claim['kind'] ?? '' ),
				(string) ( $claim['rating'] ?? '' ),
				array_values( array_map( 'strval', (array) ( $claim['flags'] ?? array() ) ) ),
				$evidence,
				(string) ( $claim['editorial_verdict'] ?? '' )
			);
		}
		return $claims;
	}

	public function sources( int $event_id ): array {
		$refs = array();
		foreach ( (array) ( $this->item( $event_id )['sources'] ?? array() ) as $source ) {
			$refs[] = new SourceRef(
				(int) ( $source['article_id'] ?? 0 ),
				(string) ( $source['publisher'] ?? '' ),
				(string) ( $source['title'] ?? '' ),
				(string) ( $source['url'] ?? '' ),
				(int) ( $source['published_at'] ?? 0 ),
				'', // The interface gives no language of a report.
				(string) ( $source['country'] ?? '' ),
				(string) ( $source['genre'] ?? '' ),
				! empty( $source['secured'] ),
				(string) ( $source['tier'] ?? '' )
			);
		}
		return $refs;
	}

	public function post_for( int $event_id ): ?int {
		$post_id = (int) ( $this->item( $event_id )['post_id'] ?? 0 );
		return $post_id > 0 ? $post_id : null;
	}

	/**
	 * One page of the list.
	 *
	 * @param array<string,mixed> $args Arguments.
	 * @return array<string,mixed>
	 */
	private function page( array $args ): array {
		$key = (string) wp_json_encode( $args );
		if ( ! isset( $this->pages[ $key ] ) ) {
			$this->pages[ $key ] = (array) ( $this->list_events )( $args );
			foreach ( (array) ( $this->pages[ $key ]['items'] ?? array() ) as $item ) {
				$this->items[ (int) ( $item['id'] ?? 0 ) ] = (array) $item;
			}
		}
		return $this->pages[ $key ];
	}

	/**
	 * One raw event.
	 *
	 * @param int $id Event id.
	 * @return array<string,mixed>|null
	 */
	private function item( int $id ): ?array {
		if ( ! array_key_exists( $id, $this->items ) ) {
			$item               = ( $this->one_event )( $id );
			$this->items[ $id ] = $item ? (array) $item : null;
		}
		return $this->items[ $id ];
	}

	/**
	 * Value object of a raw event; missing fields become defaults.
	 *
	 * @param array<string,mixed> $item Event as the interface returns it.
	 */
	private function to_event( array $item ): Event {
		$post     = (array) ( $item['post'] ?? array() );
		$language = strtolower( substr( (string) ( $post['language'] ?? '' ), 0, 2 ) );
		$headline = (string) ( $item['headline'] ?? '' );
		return new Event(
			(int) ( $item['id'] ?? 0 ),
			(string) ( $item['title'] ?? '' ),
			'' !== $headline ? $headline : (string) ( $item['source_headline'] ?? '' ),
			(string) ( $item['summary'] ?? '' ),
			(string) ( $item['status'] ?? 'new' ),
			(string) ( $item['rating'] ?? '' ),
			(int) ( $item['first_at'] ?? 0 ),
			(int) ( $item['last_at'] ?? 0 ),
			(int) ( $item['updated_at'] ?? 0 ),
			(int) ( $item['checked_at'] ?? 0 ),
			count( array_unique( array_column( (array) ( $item['sources'] ?? array() ), 'publisher' ) ) ),
			count( (array) ( $item['sources'] ?? array() ) ),
			(int) ( $item['post_id'] ?? 0 ),
			! empty( $item['breaking_active'] ),
			(int) ( $item['breaking_at'] ?? 0 ),
			'', // The interface gives no reason.
			array_values( array_map( 'strval', (array) ( $post['section_path'] ?? array() ) ) ),
			'' !== $language ? $language : self::target_language(),
			(int) ( $post['modified_at'] ?? 0 ),
			(string) ( $post['url'] ?? '' ),
			isset( $item['newsrooms'] ) ? array_map( 'intval', (array) $item['newsrooms'] ) : null // Cross-Source Fact Check knows no newsrooms.
		);
	}

	/**
	 * Language of posts without one of their own. The interface does not tell it, so this is the one
	 * place that asks an internal class, with the language of WordPress as fallback.
	 */
	private static function target_language(): string {
		return class_exists( '\Factchecker\Lang\Target' )
			? (string) \Factchecker\Lang\Target::code()
			: strtolower( substr( (string) get_locale(), 0, 2 ) );
	}
}
