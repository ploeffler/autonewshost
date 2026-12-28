<?php
/**
 * Filter of an event query.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Normalized filter, shared by all implementations.
 *
 * Keys: until (Unix time, latest report), newsroom (id; events without information about their
 * newsrooms pass), ressort (name of a section at any level), language
 * (two-letter code), min_rating (single, multiple or official), ratings (list of allowed
 * ratings), breaking (bool), with_post (bool, only events with a published post), limit
 * (1 to 500, default 100) and offset.
 */
final class Filter {

	public const MAX_LIMIT     = 500;
	public const DEFAULT_LIMIT = 100;

	/**
	 * Ratings from weakest to strongest. Contradictory, unverifiable and held never satisfy a minimum.
	 */
	private const STRENGTH = array( 'single', 'multiple', 'official' );

	/**
	 * Constructor; use from().
	 *
	 * @param int           $until     Latest report at or before this time, 0 for no limit.
	 * @param string        $ressort   Section name, empty for all.
	 * @param string        $language  Language code, empty for all.
	 * @param string[]|null $ratings   Allowed ratings, null for all.
	 * @param bool|null     $breaking  Only (not) breaking news, null for both.
	 * @param bool          $with_post Only events with a published post.
	 * @param int           $limit     Most events.
	 * @param int           $offset    Events to skip.
	 * @param int           $newsroom  Newsroom id, 0 for all.
	 */
	private function __construct(
		public readonly int $until,
		public readonly string $ressort,
		public readonly string $language,
		public readonly ?array $ratings,
		public readonly ?bool $breaking,
		public readonly bool $with_post,
		public readonly int $limit,
		public readonly int $offset,
		public readonly int $newsroom
	) {}

	/**
	 * Reads a filter array. An unknown minimum rating allows nothing.
	 *
	 * @param array<string,mixed> $filter Raw filter.
	 */
	public static function from( array $filter ): self {
		$ratings = isset( $filter['ratings'] ) ? array_values( array_map( 'strval', (array) $filter['ratings'] ) ) : null;
		$min     = (string) ( $filter['min_rating'] ?? '' );
		if ( '' !== $min ) {
			$from    = array_search( $min, self::STRENGTH, true );
			$enough  = false === $from ? array() : array_slice( self::STRENGTH, $from );
			$ratings = null === $ratings ? $enough : array_values( array_intersect( $ratings, $enough ) );
		}
		$limit = (int) ( $filter['limit'] ?? self::DEFAULT_LIMIT );
		return new self(
			max( 0, (int) ( $filter['until'] ?? 0 ) ),
			trim( (string) ( $filter['ressort'] ?? '' ) ),
			strtolower( substr( trim( (string) ( $filter['language'] ?? '' ) ), 0, 2 ) ),
			$ratings,
			isset( $filter['breaking'] ) ? (bool) $filter['breaking'] : null,
			! empty( $filter['with_post'] ),
			min( self::MAX_LIMIT, $limit > 0 ? $limit : self::DEFAULT_LIMIT ),
			max( 0, (int) ( $filter['offset'] ?? 0 ) ),
			max( 0, (int) ( $filter['newsroom'] ?? 0 ) )
		);
	}

	/**
	 * Whether an event passes the filter (limit and offset aside).
	 *
	 * @param Event $event Event.
	 */
	public function matches( Event $event ): bool {
		return ( 0 === $this->until || $event->last_at <= $this->until )
			&& ( 0 === $this->newsroom || $event->belongs_to( $this->newsroom ) )
			&& ( '' === $this->ressort || in_array( $this->ressort, $event->section_path, true ) )
			&& ( '' === $this->language || $event->language === $this->language )
			&& ( null === $this->ratings || in_array( $event->rating, $this->ratings, true ) )
			&& ( null === $this->breaking || $event->breaking === $this->breaking )
			&& ( ! $this->with_post || $event->post_id > 0 );
	}
}
