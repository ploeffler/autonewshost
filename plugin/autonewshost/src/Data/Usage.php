<?php
/**
 * Record of paid or limited calls.
 *
 * Costs are stored as integers in millionths of the currency unit.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Data;

defined( 'ABSPATH' ) || exit;

// Own tables: direct, uncached queries are intended; table names come from Schema::table().
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Appends and sums usage records.
 */
final class Usage {

	/**
	 * Records one call.
	 *
	 * @param string              $call_type Kind of call, e.g. "ai" or "tts".
	 * @param array<string,mixed> $data      Optional: purpose, connection, cost_micro, currency, show_id, episode_id, job_id, newsroom_id.
	 * @return int Record id, 0 on error.
	 */
	public static function add( string $call_type, array $data = array() ): int {
		global $wpdb;
		$ok = $wpdb->insert(
			Schema::table( 'usage' ),
			array(
				'call_type'   => $call_type,
				'purpose'     => (string) ( $data['purpose'] ?? '' ),
				'connection'  => (string) ( $data['connection'] ?? '' ),
				'cost_micro'  => max( 0, (int) ( $data['cost_micro'] ?? 0 ) ),
				'currency'    => (string) ( $data['currency'] ?? '' ),
				'show_id'     => (int) ( $data['show_id'] ?? 0 ),
				'episode_id'  => (int) ( $data['episode_id'] ?? 0 ),
				'job_id'      => (int) ( $data['job_id'] ?? 0 ),
				'newsroom_id' => (int) ( $data['newsroom_id'] ?? 0 ),
				'created_at'  => time(),
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Calls and costs since a time, per currency.
	 *
	 * @param int $since   Unix time.
	 * @param int $show_id Only this show; 0 means all.
	 * @return array<string,array{calls:int,cost_micro:int}> Keyed by currency.
	 */
	public static function totals( int $since, int $show_id = 0 ): array {
		global $wpdb;
		$table = Schema::table( 'usage' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT currency, COUNT(*) AS calls, SUM(cost_micro) AS cost_micro FROM {$table}
				WHERE created_at >= %d AND (%d = 0 OR show_id = %d) GROUP BY currency",
				$since,
				$show_id,
				$show_id
			),
			ARRAY_A
		);
		$sums  = array();
		foreach ( $rows as $row ) {
			$sums[ $row['currency'] ] = array(
				'calls'      => (int) $row['calls'],
				'cost_micro' => (int) $row['cost_micro'],
			);
		}
		return $sums;
	}

	/**
	 * Deletes records older than the given time.
	 *
	 * @param int $before Unix time.
	 */
	public static function purge_before( int $before ): int {
		global $wpdb;
		$table = Schema::table( 'usage' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %d", $before ) );
	}
}
