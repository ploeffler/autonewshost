<?php
/**
 * The reels of episodes: requests, state and media.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Reel;

use Autonewshost\Approval\Status;
use Autonewshost\Approval\Store;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Render\Core\State;

defined( 'ABSPATH' ) || exit;

/**
 * One reel per story and approval. The state of each lives in an option that
 * uninstall.php removes with the other options of the episodes.
 */
final class Reels {

	public const JOB = 'reel';

	/**
	 * State of a reel.
	 *
	 * @param int $episode_id Episode.
	 * @param int $event_id   Story.
	 * @return array<string,mixed> Empty if none. Keys: key, status (see Render\Core\State),
	 *                             job_id, try, media, error, submitted_at, waiting_since.
	 */
	public static function state( int $episode_id, int $event_id ): array {
		$name = self::option( $episode_id, $event_id );
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$data = get_option( $name, array() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Changes some keys of the state.
	 *
	 * @param int                 $episode_id Episode.
	 * @param int                 $event_id   Story.
	 * @param array<string,mixed> $change     New values.
	 */
	public static function update( int $episode_id, int $event_id, array $change ): void {
		update_option( self::option( $episode_id, $event_id ), $change + self::state( $episode_id, $event_id ), false );
	}

	/**
	 * Puts a reel into the queue. The caller has checked that the episode is releasable
	 * and that the text fits.
	 *
	 * @param int $episode_id Episode.
	 * @param int $event_id   Story.
	 * @return int Job id, also of one that is under way already; 0 if there is nothing to do.
	 */
	public static function add( int $episode_id, int $event_id ): int {
		$row = Episodes::get( $episode_id );
		if ( ! $row || Status::APPROVED !== $row['status'] || '' === $row['script_hash'] ) {
			return 0;
		}
		$key   = State::key( $row['script_hash'], $row['approved_at'] );
		$state = self::state( $episode_id, $event_id );
		if ( ( $state['key'] ?? '' ) === $key && ! in_array( $state['status'], array( State::FAILED, State::CANCELLED ), true ) ) {
			return (int) $state['job_id'];
		}
		$try    = (int) ( $state['try'] ?? 0 ) + 1;
		$job_id = Jobs::enqueue(
			self::JOB,
			array(
				'episode_id'  => $episode_id,
				'event_id'    => $event_id,
				'script_hash' => $row['script_hash'],
				'approved_at' => $row['approved_at'],
			),
			array(
				'episode_id' => $episode_id,
				'dedupe_key' => "reel:{$episode_id}:{$event_id}:{$try}:{$key}",
			)
		);
		if ( $job_id ) {
			// The media of an earlier approval stay listed until a new video replaces them.
			self::update(
				$episode_id,
				$event_id,
				array(
					'key'           => $key,
					'status'        => State::QUEUED,
					'job_id'        => $job_id,
					'try'           => $try,
					'error'         => '',
					'waiting_since' => 0,
				)
			);
		}
		return $job_id;
	}

	/**
	 * The finished video of the current approval. Whoever publishes it still asks
	 * Approval\Engine::is_releasable() right before.
	 *
	 * @param int $episode_id Episode.
	 * @param int $event_id   Story.
	 * @return array{attachment_id:int,subtitles_id:int,checksum:string}|null
	 */
	public static function media( int $episode_id, int $event_id ): ?array {
		$row   = Episodes::get( $episode_id );
		$state = self::state( $episode_id, $event_id );
		if ( ! $row || Status::APPROVED !== $row['status'] || State::DONE !== ( $state['status'] ?? '' )
			|| State::key( $row['script_hash'], $row['approved_at'] ) !== $state['key'] ) {
			return null;
		}
		$id = (int) $state['media']['attachment_id'];
		// Withdrawn files are private.
		return 'inherit' === get_post_status( $id ) || 'publish' === get_post_status( $id ) ? $state['media'] : null;
	}

	/**
	 * Name of the option of a reel.
	 *
	 * @param int $episode_id Episode.
	 * @param int $event_id   Story.
	 */
	private static function option( int $episode_id, int $event_id ): string {
		return Store::PREFIX . 'reel_' . $episode_id . '_' . $event_id;
	}
}
