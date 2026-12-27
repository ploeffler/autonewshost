<?php
/**
 * Queue of background jobs.
 *
 * Life cycle: queued -> running -> done | failed; queued or running -> cancelled.
 * A running job belongs to the holder of its claim token. Every change by the
 * worker needs that token, so a worker whose job was released and claimed again
 * cannot overwrite the new run.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Data;

defined( 'ABSPATH' ) || exit;

// Own tables: direct, uncached queries are intended; table names come from Schema::table().
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Adds, claims and finishes jobs.
 */
final class Jobs {

	public const QUEUED    = 'queued';
	public const RUNNING   = 'running';
	public const DONE      = 'done';
	public const FAILED    = 'failed';
	public const CANCELLED = 'cancelled';

	/**
	 * Adds a job.
	 *
	 * With a dedupe key, a second call with the same key adds nothing and returns
	 * the existing job, whatever its status.
	 *
	 * @param string              $type    Job type, e.g. "render".
	 * @param array<string,mixed> $payload Data of the job; never secrets.
	 * @param array<string,mixed> $args    Optional: episode_id, dedupe_key, available_at, max_attempts.
	 * @return int Job id, 0 on error.
	 */
	public static function enqueue( string $type, array $payload = array(), array $args = array() ): int {
		global $wpdb;
		$table = Schema::table( 'jobs' );
		$now   = time();
		$row   = array(
			'type'         => $type,
			'episode_id'   => (int) ( $args['episode_id'] ?? 0 ),
			'payload'      => (string) wp_json_encode( $payload ),
			'error'        => '',
			'created_at'   => $now,
			'available_at' => (int) ( $args['available_at'] ?? $now ),
			'max_attempts' => max( 1, (int) ( $args['max_attempts'] ?? 3 ) ),
		);
		$key   = (string) ( $args['dedupe_key'] ?? '' );
		if ( '' === $key ) {
			return $wpdb->insert( $table, $row ) ? (int) $wpdb->insert_id : 0;
		}

		// Values are passed as one array, which the sniff cannot count.
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders
		$result = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (type, episode_id, payload, error, created_at, available_at, max_attempts, dedupe_key)
				VALUES (%s, %d, %s, %s, %d, %d, %d, %s)
				ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)",
				array_merge( array_values( $row ), array( $key ) )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders
		return false === $result ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Takes the oldest due job. Two parallel callers never get the same one.
	 *
	 * @param array<int,string> $types Only these types; empty means all.
	 * @return array<string,mixed>|null The job including its claim_token, or null if nothing is due.
	 */
	public static function claim( array $types = array() ): ?array {
		global $wpdb;
		$table = Schema::table( 'jobs' );
		$where = $wpdb->prepare( 'status = %s AND available_at <= %d', self::QUEUED, time() );
		if ( $types ) {
			$marks = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- generated placeholders.
			$where .= $wpdb->prepare( " AND type IN ({$marks})", array_values( $types ) );
			// phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
		}

		while ( true ) {
			$ids = $wpdb->get_col( "SELECT id FROM {$table} WHERE {$where} ORDER BY available_at, id LIMIT 10" );
			if ( ! $ids ) {
				return null;
			}
			foreach ( $ids as $id ) {
				$token = bin2hex( random_bytes( 16 ) );
				// The status condition makes this the atomic step: only one caller changes the row.
				$changed = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table} SET status = %s, claim_token = %s, attempts = attempts + 1, started_at = %d, finished_at = 0
						WHERE id = %d AND status = %s",
						self::RUNNING,
						$token,
						time(),
						$id,
						self::QUEUED
					)
				);
				if ( false === $changed ) {
					return null;
				}
				if ( 1 === $changed ) {
					return self::get( (int) $id );
				}
			}
		}
	}

	/**
	 * One job.
	 *
	 * @param int $id Job id.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = Schema::table( 'jobs' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		foreach ( array( 'id', 'episode_id', 'attempts', 'max_attempts', 'created_at', 'available_at', 'started_at', 'finished_at' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		$payload        = json_decode( (string) $row['payload'], true );
		$row['payload'] = is_array( $payload ) ? $payload : array();
		return $row;
	}

	/**
	 * Marks a running job as done.
	 *
	 * @param int    $id    Job id.
	 * @param string $token Claim token.
	 */
	public static function complete( int $id, string $token ): bool {
		return self::change_running(
			$id,
			$token,
			array(
				'status'      => self::DONE,
				'error'       => '',
				'claim_token' => '',
				'finished_at' => time(),
			)
		);
	}

	/**
	 * Records an error. The job is queued again while attempts remain.
	 *
	 * @param int    $id          Job id.
	 * @param string $token       Claim token.
	 * @param string $error       Message; never secrets.
	 * @param int    $retry_after Seconds until the next attempt.
	 * @param bool   $permanent   True: no further attempt.
	 */
	public static function fail( int $id, string $token, string $error, int $retry_after = 60, bool $permanent = false ): bool {
		$job = self::get( $id );
		if ( ! $job ) {
			return false;
		}
		$final = $permanent || $job['attempts'] >= $job['max_attempts'];
		return self::change_running(
			$id,
			$token,
			array(
				'status'       => $final ? self::FAILED : self::QUEUED,
				'error'        => $error,
				'claim_token'  => '',
				'remote_id'    => '',
				'available_at' => time() + max( 0, $retry_after ),
				'finished_at'  => $final ? time() : 0,
			)
		);
	}

	/**
	 * Puts a running job back to wait, e.g. at a usage limit. Does not count as an attempt.
	 *
	 * @param int    $id     Job id.
	 * @param string $token  Claim token.
	 * @param int    $until  Unix time of the next try.
	 * @param string $reason Why it waits.
	 */
	public static function defer( int $id, string $token, int $until, string $reason = '' ): bool {
		global $wpdb;
		$table = Schema::table( 'jobs' );
		return 1 === $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = %s, claim_token = '', attempts = attempts - 1, available_at = %d, error = %s
				WHERE id = %d AND status = %s AND claim_token = %s",
				self::QUEUED,
				$until,
				$reason,
				$id,
				self::RUNNING,
				$token
			)
		);
	}

	/**
	 * Stores where a running job is being worked on.
	 *
	 * @param int    $id        Job id.
	 * @param string $token     Claim token.
	 * @param string $renderer  Renderer id.
	 * @param string $remote_id Id at the renderer.
	 */
	public static function set_remote( int $id, string $token, string $renderer, string $remote_id ): bool {
		return self::change_running(
			$id,
			$token,
			array(
				'renderer'  => $renderer,
				'remote_id' => $remote_id,
			)
		);
	}

	/**
	 * Cancels a job that is not finished yet.
	 *
	 * @param int $id Job id.
	 */
	public static function cancel( int $id ): bool {
		global $wpdb;
		$table = Schema::table( 'jobs' );
		return 1 === $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = %s, claim_token = '', finished_at = %d WHERE id = %d AND status IN (%s, %s)",
				self::CANCELLED,
				time(),
				$id,
				self::QUEUED,
				self::RUNNING
			)
		);
	}

	/**
	 * Releases jobs whose worker disappeared: queued again, or failed without attempts left.
	 *
	 * @param int $timeout Seconds since the start after which a running job counts as lost.
	 * @return int Number of released jobs.
	 */
	public static function release_stale( int $timeout ): int {
		global $wpdb;
		$table = Schema::table( 'jobs' );
		$now   = time();
		$count = 0;
		foreach ( array(
			self::FAILED => 'attempts >= max_attempts',
			self::QUEUED => 'attempts < max_attempts',
		) as $status => $condition ) {
			$count += (int) $wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed condition from the list above.
					"UPDATE {$table} SET status = %s, claim_token = '', remote_id = '', error = %s, available_at = %d, finished_at = %d
					WHERE status = %s AND started_at <= %d AND {$condition}",
					$status,
					'timeout',
					$now,
					self::FAILED === $status ? $now : 0,
					self::RUNNING,
					$now - $timeout
				)
			);
		}
		return $count;
	}

	/**
	 * Deletes finished jobs (done, failed, cancelled) older than the given time.
	 *
	 * Their dedupe keys become free again.
	 *
	 * @param int $before Unix time.
	 * @return int Number of deleted jobs.
	 */
	public static function purge_finished_before( int $before ): int {
		global $wpdb;
		$table = Schema::table( 'jobs' );
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE status IN (%s, %s, %s) AND finished_at < %d",
				self::DONE,
				self::FAILED,
				self::CANCELLED,
				$before
			)
		);
	}

	/**
	 * Updates a row only while the caller still holds it.
	 *
	 * @param int                 $id    Job id.
	 * @param string              $token Claim token.
	 * @param array<string,mixed> $data  Columns to set.
	 */
	private static function change_running( int $id, string $token, array $data ): bool {
		global $wpdb;
		if ( '' === $token ) {
			return false;
		}
		$where   = array(
			'id'          => $id,
			'status'      => self::RUNNING,
			'claim_token' => $token,
		);
		$changed = $wpdb->update( Schema::table( 'jobs' ), $data, $where );
		if ( 0 === $changed ) {
			// Nothing to change also reports 0 rows; check ownership.
			$job = self::get( $id );
			return $job && self::RUNNING === $job['status'] && $job['claim_token'] === $token;
		}
		return 1 === $changed;
	}
}
