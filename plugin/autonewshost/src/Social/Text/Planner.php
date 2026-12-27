<?php
/**
 * Plans the social posts.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Text;

use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Only creates jobs of type self::JOB. The channel claims them when they are due, asks
 * Builder for the text, publishes it and records it in History.
 *
 * Job payload: `show_id`, `episode_id`, `network`, `planned_at`.
 */
final class Planner {

	public const JOB = 'social_post';

	/**
	 * Older releases are not caught up, later times are not planned.
	 */
	public const WINDOW = 86400;

	/**
	 * Creates the missing jobs for approved episodes.
	 *
	 * @param int|null $now Unix time.
	 * @return int[] Ids of new and existing jobs.
	 */
	public static function run( ?int $now = null ): array {
		$now = $now ?? time();
		if ( (int) get_option( Schema::OPTION, 0 ) < 1 ) {
			return array();
		}
		global $wpdb;
		$table = Schema::table( 'episodes' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$ids = $wpdb->get_col(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE status = %s AND approved_at >= %d ORDER BY approved_at, id LIMIT 100", Status::APPROVED, $now - self::WINDOW )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$jobs = array();
		foreach ( $ids as $id ) {
			$jobs = array_merge( $jobs, self::plan( (int) $id, $now ) );
		}
		return $jobs;
	}

	/**
	 * Jobs of one episode, one per network.
	 *
	 * @param int $episode_id Episode.
	 * @param int $now        Unix time.
	 * @return int[]
	 */
	private static function plan( int $episode_id, int $now ): array {
		$row     = Episodes::get( $episode_id );
		$episode = Episode::load( $episode_id );
		$show    = $episode ? Template::get( $episode->show_id ) : array();
		if ( ! $row || ! $show || $now - $row['approved_at'] > self::WINDOW || ! in_array( 'social', (array) $show['channels'], true ) ) {
			return array();
		}
		/**
		 * Filters the networks a show posts to. Channels add their network here; without
		 * a channel nothing is planned.
		 *
		 * @param string[]            $networks Network ids.
		 * @param array<string,mixed> $show     Show template.
		 */
		$networks = array_intersect( (array) apply_filters( 'anh_social_planned_networks', array(), $show ), array_keys( Networks::all() ) );
		$jobs     = array();
		foreach ( array_unique( $networks ) as $network ) {
			$key = 'social:' . $network . ':' . $episode_id;
			if ( History::has_episode( $network, $episode_id ) ) {
				continue;
			}
			$planned = self::planned( $network );
			if ( isset( $planned[ $key ] ) ) {
				$jobs[] = $planned[ $key ]['id'];
				continue;
			}
			/**
			 * Filters delay, gap and quiet hours of a network.
			 *
			 * @param array<string,mixed> $settings See Timing::defaults().
			 * @param string              $network  Network id.
			 * @param array<string,mixed> $show     Show template.
			 */
			$settings = (array) apply_filters( 'anh_social_timing', Timing::defaults(), $network, $show );
			// Not before the time in the show's schedule.
			$release = max( (int) $row['planned_at'], (int) $row['approved_at'] );
			$slot    = Timing::slot( $release, $settings, array_column( $planned, 'at' ), wp_timezone(), $episode->breaking );
			if ( $slot > $release + self::WINDOW ) {
				continue;
			}
			$job = Jobs::enqueue(
				self::JOB,
				array(
					'show_id'    => (int) $show['id'],
					'episode_id' => $episode_id,
					'network'    => $network,
					'planned_at' => $slot,
				),
				array(
					'episode_id'   => $episode_id,
					'dedupe_key'   => $key,
					'available_at' => $slot,
				)
			);
			if ( $job ) {
				$jobs[] = $job;
			}
		}
		return $jobs;
	}

	/**
	 * Jobs of a network that still count for its gap, by dedupe key.
	 *
	 * @param string $network Network id.
	 * @return array<string,array{id:int,at:int}>
	 */
	private static function planned( string $network ): array {
		global $wpdb;
		$table = Schema::table( 'jobs' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, available_at, dedupe_key FROM {$table} WHERE type = %s AND status <> %s AND dedupe_key LIKE %s",
				self::JOB,
				Jobs::CANCELLED,
				$wpdb->esc_like( 'social:' . $network . ':' ) . '%'
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$jobs = array();
		foreach ( (array) $rows as $row ) {
			$jobs[ $row['dedupe_key'] ] = array(
				'id' => (int) $row['id'],
				'at' => (int) $row['available_at'],
			);
		}
		return $jobs;
	}
}
