<?php
/**
 * Asks for a reel.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Reel;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Approval\Episode;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * One story of an approved episode becomes a short video.
 */
final class Order {


	/**
	 * Asks for a reel; needs the right to manage media in the newsroom of the show.
	 *
	 * @param Actor  $actor      Who acts.
	 * @param Runner $runner     Runner.
	 * @param int    $episode_id Episode.
	 * @param int    $event_id   Story.
	 * @return int|\WP_Error Job id.
	 */
	public static function request( Actor $actor, Runner $runner, int $episode_id, int $event_id ): int|\WP_Error {
		$episode = Episode::load( $episode_id );
		$show    = $episode ? Template::get( $episode->show_id ) : array();
		$denied  = $show ? NewsroomGuard::deny( $actor, Capabilities::MANAGE_MEDIA, (int) $show['newsroom_id'] ) : null;
		if ( ! $show || $denied ) {
			return $denied ? $denied : new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
		}
		$result = $runner->request( $episode_id, $event_id );
		if ( ! is_wp_error( $result ) ) {
			NewsroomGuard::log( $actor, 'episode', $episode_id, 'reel_requested', array( 'event_id' => $event_id ) );
			Module::schedule();
		}
		return $result;
	}
}
