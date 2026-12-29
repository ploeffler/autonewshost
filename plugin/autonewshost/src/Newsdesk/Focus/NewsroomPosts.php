<?php
/**
 * Posts of events on which the sources of a newsroom report.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Focus;

use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Sources\Feeds;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- joins own tables, no object cache layer.

/**
 * The newsroom is part of the query, so that an upper limit counts only its own posts.
 */
final class NewsroomPosts {

	private const EVENT = '_anh_nd_event_id';

	/**
	 * Posts of a newsroom, newest first.
	 *
	 * @param int                 $newsroom Newsroom id.
	 * @param int                 $limit    Most posts.
	 * @param array<string,mixed> $filters  `from` and `to` (Unix times, 0 = open), `meta` (field the post must
	 *                                      have), `unpublished` (posts that are not published count too).
	 * @return int[] Post ids.
	 */
	public static function find( int $newsroom, int $limit, array $filters = array() ): array {
		global $wpdb;
		$where = empty( $filters['unpublished'] ) ? "p.post_status = 'publish'" : "p.post_status NOT IN ('trash','auto-draft','inherit')";
		$args  = array( $wpdb->posts, $wpdb->postmeta, self::EVENT, Schema::table( 'articles' ), Schema::table( 'feeds' ), $newsroom );
		if ( ! empty( $filters['from'] ) ) {
			$where .= ' AND p.post_date_gmt >= %s';
			$args[] = gmdate( 'Y-m-d H:i:s', $filters['from'] );
		}
		if ( ! empty( $filters['to'] ) ) {
			$where .= ' AND p.post_date_gmt <= %s';
			$args[] = gmdate( 'Y-m-d H:i:s', $filters['to'] );
		}
		if ( ! empty( $filters['meta'] ) ) {
			$where .= ' AND EXISTS (SELECT 1 FROM %i w WHERE w.post_id = p.ID AND w.meta_key = %s)';
			$args[] = $wpdb->postmeta;
			$args[] = $filters['meta'];
		}
		$args[] = $limit;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders -- $where holds only fixed text and placeholders.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID, p.post_date FROM %i p INNER JOIN %i m ON m.post_id = p.ID AND m.meta_key = %s
				WHERE p.post_type = 'post'
				AND EXISTS (SELECT 1 FROM %i a INNER JOIN %i f ON f.source_id = a.source_id WHERE a.event_id = CAST(m.meta_value AS UNSIGNED) AND f.newsroom_id = %d)
				AND {$where} ORDER BY p.post_date DESC, p.ID DESC LIMIT %d",
				$args
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders
		return array_map( 'intval', $ids );
	}

	/**
	 * Event of a post, 0 without one.
	 *
	 * @param int $post Post id.
	 */
	public static function event_of( int $post ): int {
		return (int) get_post_meta( $post, self::EVENT, true );
	}

	/**
	 * Whether a post belongs to a newsroom right now.
	 *
	 * @param int $post     Post id.
	 * @param int $newsroom Newsroom id.
	 */
	public static function owns( int $post, int $newsroom ): bool {
		$event = self::event_of( $post );
		return $event && in_array( $newsroom, Feeds::newsrooms_of_events( array( $event ) )[ $event ] ?? array(), true );
	}

	/**
	 * Focus topics with at least one published post of a newsroom.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return int[] Term ids.
	 */
	public static function topics( int $newsroom ): array {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT t.term_id FROM %i t INNER JOIN %i r ON r.term_taxonomy_id = t.term_taxonomy_id
					INNER JOIN %i p ON p.ID = r.object_id AND p.post_type = 'post' AND p.post_status = 'publish'
					INNER JOIN %i m ON m.post_id = p.ID AND m.meta_key = %s
					WHERE t.taxonomy = %s
					AND EXISTS (SELECT 1 FROM %i a INNER JOIN %i f ON f.source_id = a.source_id WHERE a.event_id = CAST(m.meta_value AS UNSIGNED) AND f.newsroom_id = %d)",
					$wpdb->term_taxonomy,
					$wpdb->term_relationships,
					$wpdb->posts,
					$wpdb->postmeta,
					self::EVENT,
					Focus::TAXONOMY,
					Schema::table( 'articles' ),
					Schema::table( 'feeds' ),
					$newsroom
				)
			)
		);
	}
}
