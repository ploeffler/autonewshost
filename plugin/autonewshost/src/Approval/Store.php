<?php
/**
 * Scripts of episodes and the atomic status changes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Approval;

use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Render\Core\Queue;

defined( 'ABSPATH' ) || exit;

// Own tables: direct, uncached queries are intended; table names come from Schema::table().
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * The script of an episode is kept in an option that is not loaded automatically.
 * uninstall.php removes options with this prefix.
 */
final class Store {

	public const PREFIX = 'anh_ep_';

	/**
	 * Stored data of an episode.
	 *
	 * @param int $episode_id Episode.
	 * @return array<string,mixed> Keys script, breaking, seconds, material; empty if none.
	 */
	public static function read( int $episode_id ): array {
		$data = get_option( self::PREFIX . $episode_id, array() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Stores the data of an episode.
	 *
	 * @param int                 $episode_id Episode.
	 * @param array<string,mixed> $data       Data.
	 */
	public static function write( int $episode_id, array $data ): void {
		update_option( self::PREFIX . $episode_id, $data, false );
		Videos::remember( $episode_id, (array) ( $data['script'] ?? array() ) );
	}

	/**
	 * Removes the data of an episode.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function delete( int $episode_id ): void {
		delete_option( self::PREFIX . $episode_id );
	}

	/**
	 * Changes the status, but only if the script and the status are still the expected ones.
	 * Of concurrent decisions only the first takes effect.
	 *
	 * @param int      $id    Episode.
	 * @param string   $hash  Script hash the decision is about.
	 * @param string[] $from  Status values the episode may have now.
	 * @param string   $to    New status.
	 * @param string   $actor_type Who approves; only read for APPROVED.
	 * @param int      $actor_id   Virtual staff or user id.
	 * @param bool     $auto       Approved by rules without a person.
	 */
	public static function transition( int $id, string $hash, array $from, string $to, string $actor_type = '', int $actor_id = 0, bool $auto = false ): bool {
		global $wpdb;
		$table    = Schema::table( 'episodes' );
		$approved = Status::APPROVED === $to;
		$now      = time();
		$marks    = implode( ',', array_fill( 0, count( $from ), '%s' ) );
		$args     = array_merge(
			array( $to, $approved ? $actor_id : 0, $approved ? $actor_type : '', $approved ? $now : 0, $approved && $auto ? 1 : 0, $now, $id, $hash ),
			array_values( $from )
		);
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders -- generated placeholders, values in one array.
		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = %s, approved_by = %d, approved_by_type = %s, approved_at = %d, auto_approved = %d, updated_at = %d
				WHERE id = %d AND script_hash = %s AND status IN ({$marks})",
				$args
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders
		return 1 === $changed;
	}

	/**
	 * Sets the hash of a text changed by hand as a new version. The episode waits for a
	 * decision again; of concurrent changes and decisions only the first takes effect.
	 *
	 * @param int      $id   Episode.
	 * @param string   $hash Script hash the change is based on.
	 * @param string   $next Hash of the changed script.
	 * @param string[] $from Status values the episode may have now.
	 */
	public static function revise( int $id, string $hash, string $next, array $from ): bool {
		global $wpdb;
		$table = Schema::table( 'episodes' );
		$marks = implode( ',', array_fill( 0, count( $from ), '%s' ) );
		$args  = array_merge( array( Status::PENDING, Status::PENDING, Status::DRAFT, time(), $next, $id, $hash ), array_values( $from ) );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders -- generated placeholders, values in one array.
		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET version = version + 1, status = IF(status = %s, %s, %s),
				approved_by = 0, approved_by_type = '', approved_at = 0, auto_approved = 0, updated_at = %d, script_hash = %s
				WHERE id = %d AND script_hash = %s AND status IN ({$marks})",
				$args
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders
		return 1 === $changed;
	}

	/**
	 * Episodes with a render job that no renderer has at the moment.
	 *
	 * @return int[] Episode ids.
	 */
	public static function waiting_for_renderer(): array {
		global $wpdb;
		$table = Schema::table( 'jobs' );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT episode_id FROM {$table} WHERE type = %s AND status = %s AND remote_id = ''", Queue::JOB, Jobs::QUEUED ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * Approved episodes of a show since a time.
	 *
	 * @param int $show_id Show.
	 * @param int $since   Unix time.
	 */
	public static function approved_since( int $show_id, int $since ): int {
		global $wpdb;
		$table = Schema::table( 'episodes' );
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE show_id = %d AND approved_at >= %d", $show_id, $since )
		);
	}

	/**
	 * Episodes of some shows, newest first.
	 *
	 * @param int[]    $show_ids Shows.
	 * @param string[] $statuses Only these states; empty for all.
	 * @param int      $limit    Most rows.
	 * @param int      $offset   Rows to leave out.
	 * @return array{ids:int[],total:int}
	 */
	public static function find( array $show_ids, array $statuses = array(), int $limit = 20, int $offset = 0 ): array {
		global $wpdb;
		if ( ! $show_ids ) {
			return array(
				'ids'   => array(),
				'total' => 0,
			);
		}
		$table = Schema::table( 'episodes' );
		$where = 'show_id IN (' . implode( ',', array_fill( 0, count( $show_ids ), '%d' ) ) . ')';
		$args  = array_map( 'intval', array_values( $show_ids ) );
		if ( $statuses ) {
			$where .= ' AND status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$args   = array_merge( $args, array_values( $statuses ) );
		}
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders -- generated placeholders.
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $limit, $offset ) ) ) );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $args ) );
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders
		return array(
			'ids'   => array_map( 'intval', $ids ),
			'total' => $total,
		);
	}

	/**
	 * Newest episodes of some shows.
	 *
	 * @param int[] $show_ids Shows.
	 * @param int   $limit    Maximum number.
	 * @return int[] Episode ids.
	 */
	public static function recent( array $show_ids, int $limit = 50 ): array {
		global $wpdb;
		if ( ! $show_ids ) {
			return array();
		}
		$table = Schema::table( 'episodes' );
		$marks = implode( ',', array_fill( 0, count( $show_ids ), '%d' ) );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders -- generated placeholders.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE show_id IN ({$marks}) ORDER BY id DESC LIMIT %d",
				array_merge( array_map( 'intval', array_values( $show_ids ) ), array( $limit ) )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders
		return array_map( 'intval', $ids );
	}
}
