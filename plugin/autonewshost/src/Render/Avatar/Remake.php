<?php
/**
 * Clips that are made again after their episode was finished.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Data\Episodes;
use Autonewshost\Render\Core\Delivery;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Core\Status;

defined( 'ABSPATH' ) || exit;

/**
 * Looks after the finished episodes with a substitute. Runs inside the lock of the render runs,
 * so no job of the same episode is in work at the same time. Only a click orders something.
 */
final class Remake {

	/**
	 * Action `anh_render_run`.
	 *
	 * @param Runner $runner Runner.
	 */
	public static function run( Runner $runner ): void {
		foreach ( array_keys( Production::kept() ) as $episode_id ) {
			try {
				self::episode( $episode_id, $runner );
			} catch ( \Throwable $error ) {
				unset( $error ); // The next run tries again, until the time is over.
			}
		}
	}

	/**
	 * One episode.
	 *
	 * @param int    $episode_id Episode.
	 * @param Runner $runner     Runner.
	 */
	private static function episode( int $episode_id, Runner $runner ): void {
		$state = Production::read( $episode_id );
		if ( empty( $state['until'] ) ) {
			return;
		}
		try {
			$make = ( new AvatarRenderer() )->production( $state );
		} catch ( RenderException $error ) {
			// The service is not set up any more, so nothing can be made.
			if ( time() > $state['until'] ) {
				Production::close( $state );
			}
			return;
		}
		if ( ! $make->look_after() ) {
			return;
		}
		if ( '' !== Config::missing() && ! $make->in_flight() ) {
			$make->abandon( 'The avatar service is switched off.' );
			return;
		}
		if ( ! Queue::media( $episode_id ) || ! $runner->releasable( $episode_id ) ) {
			$make->abandon( 'The episode is not approved any more.' );
			return;
		}
		$status = $make->run();
		$make->note( Status::WAITING === $status->state ? $status->message : '' );
		if ( Status::DONE !== $status->state || ! $make->changed() ) {
			return;
		}
		$row = Episodes::get( $episode_id );
		// Without FFmpeg here the new cut is made in a sandbox; a later run takes it.
		$status = $make->assemble();
		if ( Status::RUNNING === $status->state || Status::WAITING === $status->state ) {
			$make->note( Status::WAITING === $status->state ? $status->message : '' );
			return;
		}
		if ( Status::FAILED === $status->state ) {
			$make->delivered( $status->message );
			$make->look_after();
			return;
		}
		try {
			list( $video, $subtitles, $own ) = $make->cut();

			$result = AvatarRenderer::result( $video, $subtitles, (array) $state['disclosure'], $own );
			$done   = Delivery::replace( $result, $episode_id, State::key( $row['script_hash'], $row['approved_at'] ) );
			$make->delivered( $done ? '' : 'The video could not be exchanged.' );
		} catch ( \Throwable $error ) {
			$make->delivered( $error->getMessage() );
		}
		$make->look_after();
	}
}
