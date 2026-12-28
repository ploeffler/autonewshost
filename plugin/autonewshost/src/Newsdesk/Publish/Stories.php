<?php
/**
 * Lists the events of the newsdesk for the people of a newsroom, published or not.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish;

use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsroom\Actor;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own tables, no object cache layer.

/**
 * An event belongs to the newsrooms whose sources report on it.
 */
final class Stories {

	/**
	 * Events looked through when section rights hide some of them.
	 */
	private const MAX_CHECKED = 500;

	/**
	 * Events, newest report first.
	 *
	 * @param Actor               $actor     Who looks; decides which sections are visible.
	 * @param int[]|null          $newsrooms Newsroom ids; null for all events, also those of no newsroom.
	 * @param array<string,mixed> $filters   `status`, `rating`, `search`, `post` (publish, pending, draft or
	 *                                       none), `breaking` (bool); empty ones do not count.
	 * @param int                 $limit     Most rows.
	 * @param int                 $offset    Rows to leave out.
	 * @return array{events:object[],total:int}
	 */
	public static function find( Actor $actor, ?array $newsrooms, array $filters, int $limit, int $offset ): array {
		global $wpdb;
		$where = array( 'e.article_count > 0' );
		$args  = array( Schema::table( 'events' ), $wpdb->posts );
		if ( null !== $newsrooms ) {
			$newsrooms = $newsrooms ? array_map( 'intval', array_values( $newsrooms ) ) : array( 0 );
			$where[]   = 'e.id IN (SELECT a.event_id FROM %i a INNER JOIN %i f ON f.source_id = a.source_id WHERE f.newsroom_id IN (' . implode( ',', array_fill( 0, count( $newsrooms ), '%d' ) ) . '))';
			$args      = array_merge( $args, array( Schema::table( 'articles' ), Schema::table( 'feeds' ) ), $newsrooms );
		}
		foreach ( array( 'status', 'rating' ) as $column ) {
			if ( '' !== (string) ( $filters[ $column ] ?? '' ) ) {
				$where[] = "e.{$column} = %s";
				$args[]  = (string) $filters[ $column ];
			}
		}
		if ( '' !== (string) ( $filters['search'] ?? '' ) ) {
			$like    = '%' . $wpdb->esc_like( (string) $filters['search'] ) . '%';
			$where[] = '(e.title LIKE %s OR e.headline LIKE %s OR e.summary LIKE %s)';
			array_push( $args, $like, $like, $like );
		}
		$post = (string) ( $filters['post'] ?? '' );
		if ( 'none' === $post ) {
			$where[] = 'p.ID IS NULL';
		} elseif ( '' !== $post ) {
			$where[] = 'p.post_status = %s';
			$args[]  = $post;
		}
		if ( ! empty( $filters['breaking'] ) ) {
			$where[] = 'e.breaking_at > %d';
			$args[]  = time() - \Autonewshost\Newsdesk\Breaking\Detector::display_seconds();
		}
		$from       = 'FROM %i e LEFT JOIN %i p ON p.ID = e.post_id WHERE ' . implode( ' AND ', $where );
		$restricted = self::restricted( $actor );
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders -- $from holds only fixed text and placeholders.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT e.* {$from} ORDER BY e.last_at DESC, e.id DESC LIMIT %d OFFSET %d",
				array_merge( $args, $restricted ? array( self::MAX_CHECKED, 0 ) : array( $limit, $offset ) )
			)
		);
		if ( ! $restricted ) {
			return array(
				'events' => $rows,
				'total'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$from}", $args ) ),
			);
		}
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders
		$details = Store::check_details( array_map( static fn( object $event ): int => (int) $event->check_id, $rows ) );
		$rows    = array_values( array_filter( $rows, static fn( object $event ): bool => Desk::section_allows( $actor, 'view', Rights::event_path( $details[ (int) $event->check_id ] ?? array() ) ) ) );
		return array(
			'events' => array_slice( $rows, $offset, $limit ),
			'total'  => count( $rows ),
		);
	}

	/**
	 * Whether section rights could hide events from an actor.
	 *
	 * @param Actor $actor Who looks.
	 */
	private static function restricted( Actor $actor ): bool {
		return ! user_can( $actor->user_id, 'manage_options' ) && (bool) array_filter( array_column( Rights::config(), 'view' ) );
	}
}
