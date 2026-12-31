<?php
/**
 * Removes what has expired.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Maintenance;

use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Data\Usage;
use Autonewshost\Einladung\Store as Invitations;
use Autonewshost\Episode\PostType;
use Autonewshost\Episode\Record;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes expired jobs, log entries, usage records, invitations and media of episodes. Only files the
 * plugin has put into the media library (meta `_anh_episode_id`) are ever touched.
 */
final class Cleanup {

	/**
	 * Most episodes and files handled in one run; the next run goes on.
	 */
	private const BATCH = 100;

	/**
	 * One run.
	 *
	 * @param int|null $now Unix time, the current time by default.
	 * @return array{jobs:int,log:int,usage:int,media:int} Deleted entries.
	 */
	public static function run( ?int $now = null ): array {
		$now  = $now ?? time();
		$keep = Retention::all();
		$old  = static fn( int $days ): int => $now - $days * DAY_IN_SECONDS;

		Withdrawal::retry();
		Invitations::clean( $now, Retention::INVITATION_DAYS );
		ClipCleanup::run();
		return array(
			'jobs'  => $keep['jobs_days'] ? Jobs::purge_finished_before( $old( $keep['jobs_days'] ) ) : 0,
			'log'   => $keep['log_days'] ? Log::purge_before( $old( $keep['log_days'] ) ) : 0,
			'usage' => $keep['usage_days'] ? Usage::purge_before( $old( $keep['usage_days'] ) ) : 0,
			'media' => self::published( $now ) + self::unused( $now, $keep['unused_media_days'] ),
		);
	}

	/**
	 * Takes expired episodes off the site and deletes their files.
	 *
	 * @param int $now Unix time.
	 * @return int Deleted files.
	 */
	private static function published( int $now ): int {
		$days = Retention::published_media_days();
		if ( ! $days ) {
			return 0;
		}
		$posts = get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => 'publish',
				'numberposts' => self::BATCH,
				'orderby'     => 'date',
				'order'       => 'ASC',
				'fields'      => 'ids',
				'date_query'  => array(
					array(
						'column' => 'post_date_gmt',
						'before' => gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS ),
					),
				),
			)
		);
		$count = 0;
		foreach ( $posts as $post_id ) {
			$episode_id = (int) ( Record::get( $post_id )['episode_id'] ?? 0 );
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				)
			);
			foreach ( $episode_id ? Withdrawal::files( $episode_id ) : array() as $file ) {
				$count += wp_delete_attachment( $file, true ) ? 1 : 0;
			}
			Log::add( 'episode', $episode_id, 'expired', Log::VIRTUAL, 0, array( 'post_id' => $post_id ) );
		}
		return $count;
	}

	/**
	 * Deletes old files that no published or scheduled episode shows: superseded renders,
	 * withdrawn and never published episodes.
	 *
	 * @param int $now  Unix time.
	 * @param int $days Age, 0 to keep everything.
	 * @return int Deleted files.
	 */
	private static function unused( int $now, int $days ): int {
		if ( ! $days ) {
			return 0;
		}
		$files = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => array( 'inherit', 'private' ),
				'meta_key'    => '_anh_episode_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'fields'      => 'ids',
				'date_query'  => array(
					array(
						'column' => 'post_date_gmt',
						'before' => gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS ),
					),
				),
			)
		);
		$count = 0;
		foreach ( $files as $file ) {
			if ( $count >= self::BATCH ) {
				break;
			}
			if ( ! self::in_use( $file ) ) {
				$count += wp_delete_attachment( $file, true ) ? 1 : 0;
			}
		}
		return $count;
	}

	/**
	 * Whether a public or scheduled episode shows this file.
	 *
	 * @param int $file Attachment.
	 */
	private static function in_use( int $file ): bool {
		$row  = Episodes::get( (int) get_post_meta( $file, '_anh_episode_id', true ) );
		$post = (int) ( $row['post_id'] ?? 0 );
		if ( ! $post || ! in_array( get_post_status( $post ), array( 'publish', 'future' ), true ) ) {
			return false;
		}
		return in_array( $file, Withdrawal::shown( $post ), true );
	}
}
