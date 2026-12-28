<?php
/**
 * Limits the statistics to newsrooms, before any query reaches its maximum number of rows.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Stats;

use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Publish\Desk;
use Autonewshost\Newsdesk\Publish\Rights;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Actor;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own tables, no object cache layer.

/**
 * An event belongs to the newsrooms whose sources report on it. Everywhere null means the whole
 * website, including what belongs to no newsroom; an empty list means nothing.
 */
final class Scope {

	/**
	 * Condition for a column with event ids, ready to be put into a query.
	 *
	 * @param int[]|null $newsrooms Newsroom ids.
	 * @param string     $column    Column, fixed text of the caller.
	 * @return string Empty for everything, else " AND …".
	 */
	public static function events( ?array $newsrooms, string $column = 'e.id' ): string {
		if ( null === $newsrooms ) {
			return '';
		}
		if ( ! $newsrooms ) {
			return ' AND 1=0';
		}
		$articles = Schema::table( 'articles' );
		$feeds    = Schema::table( 'feeds' );
		$ids      = implode( ',', array_map( 'intval', $newsrooms ) );
		return " AND {$column} IN ( SELECT sa.event_id FROM {$articles} sa INNER JOIN {$feeds} sf ON sf.source_id = sa.source_id WHERE sf.newsroom_id IN ({$ids}) )";
	}

	/**
	 * Sources of newsrooms.
	 *
	 * @param int[]|null $newsrooms Newsroom ids.
	 * @return int[]|null
	 */
	public static function sources( ?array $newsrooms ): ?array {
		return null === $newsrooms ? null : array_merge( array(), ...array_map( array( Feeds::class, 'sources_of' ), array_values( $newsrooms ) ) );
	}

	/**
	 * Counters of some sources only.
	 *
	 * @param array<int,array<string,mixed>> $rows    Rows with source_id.
	 * @param int[]|null                     $sources Source ids.
	 * @return array<int,array<string,mixed>>
	 */
	public static function rows( array $rows, ?array $sources ): array {
		if ( null === $sources ) {
			return $rows;
		}
		$own = array_flip( $sources );
		return array_values( array_filter( $rows, static fn( array $row ): bool => isset( $own[ (int) $row['source_id'] ] ) ) );
	}

	/**
	 * Leaves out events of sections an actor may not see, like the list of stories does.
	 *
	 * @param Actor                          $actor  Who looks.
	 * @param array<int,array<string,mixed>> $events Rows.
	 * @param string                         $key    Name of the event id in the rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function readable( Actor $actor, array $events, string $key = 'id' ): array {
		global $wpdb;
		if ( ! $events || user_can( $actor->user_id, 'manage_options' ) || ! array_filter( array_column( Rights::config(), 'view' ) ) ) {
			return $events;
		}
		$allowed = array();
		foreach ( array_chunk( array_unique( array_map( 'intval', array_column( $events, $key ) ) ), 500 ) as $ids ) {
			$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- $marks holds one %d per id.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT e.id, c.details FROM %i e LEFT JOIN %i c ON c.id = e.check_id WHERE e.id IN ({$marks})", array_merge( array( Schema::table( 'events' ), Schema::table( 'checks' ) ), $ids ) ) );
			foreach ( (array) $rows as $row ) {
				$allowed[ (int) $row->id ] = Desk::section_allows( $actor, 'view', Rights::event_path( (array) json_decode( (string) $row->details, true ) ) );
			}
		}
		return array_values( array_filter( $events, static fn( array $event ): bool => $allowed[ (int) $event[ $key ] ] ?? false ) );
	}
}
