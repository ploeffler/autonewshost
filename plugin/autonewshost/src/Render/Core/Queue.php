<?php
/**
 * The queue of render jobs.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * One job per approval of an episode. The job carries `episode_id`, `script_hash` and
 * `approved_at`.
 */
final class Queue {

	public const JOB = 'render';

	/**
	 * Approvals older than this are not caught up: the news is stale.
	 */
	private const CATCH_UP_WINDOW = 7 * DAY_IN_SECONDS;

	/**
	 * Creates the job of an approved episode, once per approval.
	 *
	 * @param int $episode_id Episode.
	 * @return int Job id, 0 if there is nothing to do.
	 */
	public static function add( int $episode_id ): int {
		return self::enqueue( $episode_id, 0 );
	}

	/**
	 * Starts over for an approval whose video could not be made: everybody is asked again.
	 *
	 * @param int $episode_id Episode.
	 * @return int Job id, 0 if there is nothing to do.
	 */
	public static function retry( int $episode_id ): int {
		$state = State::read( $episode_id );
		return State::FAILED === ( $state['status'] ?? '' ) ? self::enqueue( $episode_id, 1 + (int) ( $state['round'] ?? 0 ) ) : 0;
	}

	/**
	 * See add() and retry().
	 *
	 * @param int $episode_id Episode.
	 * @param int $round      0, or the number of the new start.
	 */
	private static function enqueue( int $episode_id, int $round ): int {
		$row = Episodes::get( $episode_id );
		if ( ! $row || Status::APPROVED !== $row['status'] || '' === $row['script_hash'] ) {
			return 0;
		}
		$key   = State::key( $row['script_hash'], $row['approved_at'] );
		$state = State::read( $episode_id );
		if ( ! $round && ( $state['key'] ?? '' ) === $key ) {
			return (int) ( $state['job_id'] ?? 0 );
		}
		$job_id = Jobs::enqueue(
			self::JOB,
			array(
				'episode_id'  => $episode_id,
				'script_hash' => $row['script_hash'],
				'approved_at' => $row['approved_at'],
			),
			array(
				'episode_id'   => $episode_id,
				'dedupe_key'   => 'render:' . $episode_id . ':' . $key . ( $round ? ':' . $round : '' ),
				// The runner decides when to give up; this only bounds lost workers.
				'max_attempts' => 10,
			)
		);
		if ( $job_id ) {
			State::reset(
				$episode_id,
				array(
					'key'    => $key,
					'status' => State::QUEUED,
					'job_id' => $job_id,
				) + ( $round ? array( 'round' => $round ) : array() )
			);
		}
		return $job_id;
	}

	/**
	 * Adds jobs whose approval action did not arrive.
	 */
	public static function catch_up(): void {
		global $wpdb;
		$table = Schema::table( 'episodes' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE status = %s AND approved_at >= %d ORDER BY id DESC LIMIT 50",
				Status::APPROVED,
				time() - self::CATCH_UP_WINDOW
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $ids as $id ) {
			self::add( (int) $id );
		}
	}

	/**
	 * Media of the current approval of an episode, for players and distribution. They
	 * still ask Approval\Engine::is_releasable() right before they publish.
	 *
	 * @param int $episode_id Episode.
	 * @return array{attachment_id:int,subtitles_id:int,checksum:string,mime:string,bytes:int}|null
	 */
	public static function media( int $episode_id ): ?array {
		$row   = Episodes::get( $episode_id );
		$state = State::read( $episode_id );
		if ( ! $row || Status::APPROVED !== $row['status'] || State::DONE !== ( $state['status'] ?? '' )
			|| State::key( $row['script_hash'], $row['approved_at'] ) !== $state['key'] ) {
			return null;
		}
		return $state['media'];
	}
}
