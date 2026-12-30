<?php
/**
 * Numbers of the cost and operations overview.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Usage;

use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Newsdesk\Api;
use Autonewshost\Newsdesk\Module as Newsdesk;

defined( 'ABSPATH' ) || exit;

// Own tables: direct, uncached queries are intended; table names come from Schema::table().
// Lists of show ids are cast to integers before they enter a query.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL

/**
 * Read-only sums and lists over the usage records and the jobs. A list of show ids limits
 * every result to those shows (0 stands for records without a show); null means everything.
 */
final class Report {

	/**
	 * Columns by which usage can be grouped.
	 */
	private const GROUPS = array( 'show_id', 'episode_id', 'purpose' );

	/**
	 * Calls and costs since a time, grouped by one column and by currency.
	 * The currency is empty for calls whose costs are not known.
	 *
	 * @param string     $group     show_id, episode_id or purpose.
	 * @param int        $since     Unix time.
	 * @param int[]|null $show_ids  Shows.
	 * @param int[]      $newsrooms With shows: also the calls without a show for these newsrooms.
	 * @return array<int,array{key:string,show_id:int,currency:string,calls:int,cost_micro:int}> Most expensive first.
	 */
	public static function usage( string $group, int $since, ?array $show_ids = null, array $newsrooms = array() ): array {
		global $wpdb;
		if ( ! in_array( $group, self::GROUPS, true ) ) {
			return array();
		}
		$table = Schema::table( 'usage' );
		$where = $wpdb->prepare( 'created_at >= %d', $since ) . self::only( 'show_id', $show_ids );
		if ( null !== $show_ids && $newsrooms ) {
			$where = '(' . $where . ') OR (' . $wpdb->prepare( 'created_at >= %d AND show_id = 0', $since ) . self::only( 'newsroom_id', $newsrooms ) . ')';
		}
		$rows = $wpdb->get_results(
			"SELECT {$group} AS group_key, MAX(show_id) AS show_id, currency, COUNT(*) AS calls, SUM(cost_micro) AS cost_micro
			FROM {$table} WHERE {$where} GROUP BY {$group}, currency ORDER BY cost_micro DESC, calls DESC, group_key LIMIT 200",
			ARRAY_A
		);
		return array_map(
			static fn( array $row ): array => array(
				'key'        => (string) $row['group_key'],
				'show_id'    => (int) $row['show_id'],
				'currency'   => (string) $row['currency'],
				'calls'      => (int) $row['calls'],
				'cost_micro' => (int) $row['cost_micro'],
			),
			(array) $rows
		);
	}

	/**
	 * Number of jobs per status.
	 *
	 * @param int[]|null $show_ids Shows.
	 * @return array<string,int> Every status, 0 included.
	 */
	public static function job_counts( ?array $show_ids = null ): array {
		global $wpdb;
		$jobs     = Schema::table( 'jobs' );
		$episodes = Schema::table( 'episodes' );
		$where    = '1=1' . self::only( 'COALESCE(e.show_id, 0)', $show_ids );
		$rows     = $wpdb->get_results(
			"SELECT j.status, COUNT(*) AS jobs FROM {$jobs} j LEFT JOIN {$episodes} e ON e.id = j.episode_id WHERE {$where} GROUP BY j.status",
			ARRAY_A
		);
		$counts   = array_fill_keys( array( Jobs::QUEUED, Jobs::RUNNING, Jobs::DONE, Jobs::FAILED, Jobs::CANCELLED ), 0 );
		foreach ( (array) $rows as $row ) {
			$counts[ $row['status'] ] = (int) $row['jobs'];
		}
		return $counts;
	}

	/**
	 * Failed jobs and jobs that wait for a reason, newest first.
	 *
	 * @param int[]|null $show_ids Shows.
	 * @param int        $limit    Most rows.
	 * @return array<int,array{id:int,type:string,status:string,error:string,episode_id:int,show_id:int,available_at:int,finished_at:int}>
	 */
	public static function problems( ?array $show_ids = null, int $limit = 20 ): array {
		global $wpdb;
		$jobs     = Schema::table( 'jobs' );
		$episodes = Schema::table( 'episodes' );
		$where    = $wpdb->prepare( "(j.status = %s OR (j.status = %s AND j.error <> ''))", Jobs::FAILED, Jobs::QUEUED )
			. self::only( 'COALESCE(e.show_id, 0)', $show_ids );
		$limit    = max( 1, $limit );
		$rows     = $wpdb->get_results(
			"SELECT j.id, j.type, j.status, j.error, j.episode_id, COALESCE(e.show_id, 0) AS show_id, j.available_at, j.finished_at
			FROM {$jobs} j LEFT JOIN {$episodes} e ON e.id = j.episode_id WHERE {$where} ORDER BY j.id DESC LIMIT {$limit}",
			ARRAY_A
		);
		return array_map(
			static fn( array $row ): array => array(
				'id'           => (int) $row['id'],
				'type'         => (string) $row['type'],
				'status'       => (string) $row['status'],
				'error'        => (string) $row['error'],
				'episode_id'   => (int) $row['episode_id'],
				'show_id'      => (int) $row['show_id'],
				'available_at' => (int) $row['available_at'],
				'finished_at'  => (int) $row['finished_at'],
			),
			(array) $rows
		);
	}

	/**
	 * What the connections counted for the shows, all together: the own ones, or those of
	 * Cross-Source Fact Check while it is active.
	 *
	 * @param int $days Days, today included.
	 * @return array{calls:int,usd:float,tokens:int}|null Null if Cross-Source Fact Check cannot tell.
	 */
	public static function connections( int $days ): ?array {
		return Newsdesk::blocked() ? self::factchecker( $days ) : self::factchecker( $days, array( Api::class, 'usage' ) );
	}

	/**
	 * The part of this plugin in what Cross-Source Fact Check counted.
	 *
	 * @param int           $days Days, today included.
	 * @param callable|null $call Another counter of the same shape instead of Factchecker\Api::usage().
	 * @return array{calls:int,usd:float,tokens:int}|null Null if Factchecker cannot tell.
	 */
	public static function factchecker( int $days, ?callable $call = null ): ?array {
		if ( null === $call ) {
			if ( ! is_callable( array( '\\Factchecker\\Api', 'usage' ) ) ) {
				return null;
			}
			$call = array( '\\Factchecker\\Api', 'usage' );
		}
		$all = $call( $days );
		if ( ! is_array( $all ) ) {
			return null;
		}
		$own = (array) ( $all['autonewshost'] ?? array() );
		return array(
			'calls'  => (int) ( $own['calls'] ?? 0 ),
			'usd'    => (float) ( $own['usd'] ?? 0 ),
			'tokens' => (int) ( $own['tokens'] ?? 0 ),
		);
	}

	/**
	 * SQL condition for a list of show ids, empty without a list.
	 *
	 * @param string     $column   Fixed column expression.
	 * @param int[]|null $show_ids Shows.
	 */
	private static function only( string $column, ?array $show_ids ): string {
		if ( null === $show_ids ) {
			return '';
		}
		// An empty list matches nothing.
		return " AND {$column} IN (" . ( $show_ids ? implode( ',', array_map( 'intval', $show_ids ) ) : '-1' ) . ')';
	}
}
