<?php
/**
 * Starts an episode on request, outside the schedule.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Only creates the job. Approval, limits and the "nothing to report" rule stay the same as for
 * planned episodes.
 */
final class EpisodeActions {

	/**
	 * Asks for an episode of a show now. Asking again within the same minute changes nothing.
	 *
	 * @param Actor    $actor   Who acts.
	 * @param int      $show_id Show.
	 * @param int|null $now     Unix time.
	 * @return int|\WP_Error Episode id.
	 */
	public static function produce( Actor $actor, int $show_id, ?int $now = null ) {
		$show = Template::get( $show_id );
		if ( ! $show ) {
			return NewsroomGuard::invalid( array( __( 'This show does not exist.', 'autonewshost' ) ) );
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::RUN_JOBS, (int) $show['newsroom_id'] );
		if ( $denied ) {
			return $denied;
		}
		if ( 'publish' !== get_post_status( $show_id ) ) {
			return NewsroomGuard::invalid( array( __( 'This show is deactivated.', 'autonewshost' ) ) );
		}
		$time       = $now ?? time();
		$time      -= $time % MINUTE_IN_SECONDS;
		$episode_id = Episodes::create( $show_id, $time );
		$job        = $episode_id ? Jobs::enqueue(
			Schedule::JOB,
			array(
				'show_id'    => $show_id,
				'trigger'    => 'schedule',
				'planned_at' => $time,
			),
			array(
				'episode_id' => $episode_id,
				'dedupe_key' => 'episode:' . $show_id . ':' . $time,
			)
		) : 0;
		if ( ! $job ) {
			return NewsroomGuard::invalid( array( __( 'The job could not be created.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'episode', $episode_id, 'requested' );
		return $episode_id;
	}
}
