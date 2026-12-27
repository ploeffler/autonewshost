<?php
/**
 * Event source that reads the tables of Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- foreign tables, read only.
// phpcs:disable WordPress.DB.PreparedSQL -- table names come from the prefix; all values go through prepare().

/**
 * Internal access to Cross-Source Fact Check until its public API exists
 * (ploeffler/Factchecker#530). Only SELECT statements.
 */
final class FactcheckerStore implements EventSource {

	/**
	 * Breaking news window in seconds if Cross-Source Fact Check does not tell.
	 */
	private const BREAKING_SECONDS = 6 * 3600;

	/**
	 * Reads the visible claims: callable(int[] $event_ids): array<int,object[]>.
	 *
	 * @var callable|null
	 */
	private $claims_reader;

	/**
	 * Constructor.
	 *
	 * @param callable|null $claims_reader Replaces Factchecker\Data\Store::claims_of() (tests).
	 */
	public function __construct( ?callable $claims_reader = null ) {
		$this->claims_reader = $claims_reader;
	}

	public function events_since( int $ts, array $filter = array() ): array {
		global $wpdb;
		$filter = Filter::from( $filter );
		if ( array() === $filter->ratings ) {
			return array();
		}
		$where  = array(
			'e.article_count > 0', // Emptied by a merge of two events.
			'GREATEST(e.last_at, e.updated_at, e.checked_at, e.breaking_at) >= %d',
		);
		$values = array( $ts );
		if ( $filter->until ) {
			$where[]  = 'e.last_at <= %d';
			$values[] = $filter->until;
		}
		if ( null !== $filter->ratings ) {
			$where[] = 'e.rating IN (' . implode( ',', array_fill( 0, count( $filter->ratings ), '%s' ) ) . ')';
			$values  = array_merge( $values, $filter->ratings );
		}
		if ( null !== $filter->breaking ) {
			$where[]  = $filter->breaking ? 'e.breaking_at > %d' : 'e.breaking_at <= %d';
			$values[] = time() - self::breaking_seconds();
		}
		if ( $filter->with_post ) {
			$where[] = 'p.ID IS NOT NULL';
		}
		if ( '' !== $filter->ressort ) {
			$name    = $wpdb->esc_like( $filter->ressort );
			$where[] = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} r WHERE r.post_id = p.ID AND r.meta_key = '_fc_section_path' AND (r.meta_value = %s OR r.meta_value LIKE %s OR r.meta_value LIKE %s OR r.meta_value LIKE %s))";
			array_push( $values, $filter->ressort, $name . ' > %', '% > ' . $name, '% > ' . $name . ' > %' );
		}
		if ( '' !== $filter->language ) {
			// Posts carry a language only when it was mirrored; all others are in the target language.
			$has      = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} l WHERE l.post_id = p.ID AND l.meta_key = '_fc_lang' AND l.meta_value <> ''";
			$match    = $has . ' AND LEFT(l.meta_value, 2) = %s)';
			$where[]  = self::target_language() === $filter->language ? "({$match} OR NOT {$has}))" : $match;
			$values[] = $filter->language;
		}
		array_push( $values, $filter->limit, $filter->offset );
		$sql  = $this->select() . ' WHERE ' . implode( ' AND ', $where )
			. ' ORDER BY GREATEST(e.last_at, e.updated_at, e.checked_at, e.breaking_at) DESC, e.id DESC LIMIT %d OFFSET %d';
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $values ) );
		$this->prime( $rows );
		return array_map( array( $this, 'to_event' ), $rows );
	}

	public function event( int $id ): ?Event {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( $this->select() . ' WHERE e.id = %d', $id ) );
		return $row ? $this->to_event( $row ) : null;
	}

	public function claims( int $event_id ): array {
		$reader = $this->claims_reader;
		if ( null === $reader ) {
			// Factchecker's own reader leaves out hidden claims. Without it show nothing rather than hidden claims.
			if ( ! class_exists( '\Factchecker\Data\Store' ) ) {
				return array();
			}
			$reader = array( '\Factchecker\Data\Store', 'claims_of' );
		}
		$claims = array();
		foreach ( (array) ( $reader( array( $event_id ) )[ $event_id ] ?? array() ) as $row ) {
			$evidence = array();
			foreach ( (array) ( $row->evidence ?? array() ) as $item ) {
				$evidence[] = array(
					'source_id' => (int) ( $item->article_id ?? 0 ),
					'stance'    => (string) ( $item->stance ?? '' ),
					'quote'     => (string) ( $item->quote ?? '' ),
				);
			}
			$claims[] = new Claim(
				(int) ( $row->id ?? 0 ),
				$event_id,
				(int) ( $row->position ?? 0 ),
				(string) ( $row->claim ?? '' ),
				(string) ( $row->kind ?? '' ),
				(string) ( $row->rating ?? '' ),
				array_values( array_filter( explode( ',', (string) ( $row->flags ?? '' ) ) ) ),
				$evidence
			);
		}
		return $claims;
	}

	public function sources( int $event_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'fc_articles';
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, source_id, publisher, url, title, text, text_origin, published_at FROM {$table} WHERE event_id = %d ORDER BY first_seen_at, id", $event_id ) );
		$refs  = array();
		foreach ( $rows as $row ) {
			$source = (int) ( $row->source_id ?? 0 );
			$meta   = static fn( string $key ): string => $source ? (string) get_post_meta( $source, $key, true ) : '';
			$tier   = '';
			if ( class_exists( '\Factchecker\Fetch\Tier' ) ) {
				$tier = (string) \Factchecker\Fetch\Tier::of( (string) ( $row->text_origin ?? '' ), (string) ( $row->title ?? '' ), (string) ( $row->text ?? '' ) );
			}
			$refs[] = new SourceRef(
				(int) $row->id,
				(string) ( $row->publisher ?? '' ),
				(string) ( $row->title ?? '' ),
				(string) ( $row->url ?? '' ),
				(int) ( $row->published_at ?? 0 ),
				strtolower( substr( $meta( 'fc_language' ), 0, 2 ) ) ?: 'de', // Default of a Factchecker source.
				$meta( 'fc_country' ),
				$meta( 'fc_genre' ),
				'secured' === $meta( 'fc_reliability' ),
				$tier
			);
		}
		return $refs;
	}

	public function post_for( int $event_id ): ?int {
		$event = $this->event( $event_id );
		return $event && $event->post_id ? $event->post_id : null;
	}

	/**
	 * SELECT of events with the id of their published post.
	 */
	private function select(): string {
		global $wpdb;
		return "SELECT e.*, p.ID AS published_post_id FROM {$wpdb->prefix}fc_events e LEFT JOIN {$wpdb->posts} p ON p.ID = e.post_id AND p.post_status = 'publish'";
	}

	/**
	 * Loads the post meta of all rows at once.
	 *
	 * @param object[] $rows Event rows.
	 */
	private function prime( array $rows ): void {
		$ids = array_values( array_filter( array_map( static fn( object $row ): int => (int) ( $row->published_post_id ?? 0 ), $rows ) ) );
		if ( $ids ) {
			update_meta_cache( 'post', $ids );
		}
	}

	/**
	 * Value object of a row; missing columns become defaults.
	 *
	 * @param object $row Event row.
	 */
	private function to_event( object $row ): Event {
		$post_id     = (int) ( $row->published_post_id ?? 0 );
		$path        = $post_id ? (string) get_post_meta( $post_id, '_fc_section_path', true ) : '';
		$language    = $post_id ? strtolower( substr( (string) get_post_meta( $post_id, '_fc_lang', true ), 0, 2 ) ) : '';
		$breaking_at = (int) ( $row->breaking_at ?? 0 );
		return new Event(
			(int) ( $row->id ?? 0 ),
			(string) ( $row->title ?? '' ),
			(string) ( $row->headline ?? '' ),
			(string) ( $row->summary ?? '' ),
			(string) ( $row->status ?? 'new' ),
			(string) ( $row->rating ?? '' ),
			(int) ( $row->first_at ?? 0 ),
			(int) ( $row->last_at ?? 0 ),
			(int) ( $row->updated_at ?? 0 ),
			(int) ( $row->checked_at ?? 0 ),
			(int) ( $row->publisher_count ?? 0 ),
			(int) ( $row->article_count ?? 0 ),
			$post_id,
			$breaking_at > time() - self::breaking_seconds(),
			$breaking_at,
			(string) ( $row->breaking_reason ?? '' ),
			'' === $path ? array() : explode( ' > ', $path ),
			$language ?: self::target_language()
		);
	}

	/**
	 * How long an event counts as breaking news.
	 */
	private static function breaking_seconds(): int {
		return class_exists( '\Factchecker\Breaking\Detector' )
			? (int) \Factchecker\Breaking\Detector::display_seconds()
			: self::BREAKING_SECONDS;
	}

	/**
	 * Language Factchecker writes its posts in.
	 */
	private static function target_language(): string {
		return class_exists( '\Factchecker\Lang\Target' )
			? (string) \Factchecker\Lang\Target::code()
			: strtolower( substr( (string) get_locale(), 0, 2 ) );
	}
}
