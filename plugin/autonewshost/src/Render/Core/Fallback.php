<?php
/**
 * When a breaking news episode is published as text.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Log;
use Autonewshost\Show\Breaking;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Either no renderer can make the episode now, which Runner notes here, or the deadline of the
 * show is over. Work on the media goes on; Episode\Publisher puts them into the same post later.
 * Whoever publishes still asks Approval\Engine::is_releasable() right before.
 */
final class Fallback {

	/**
	 * Whether an episode belongs to a breaking news show that stays ready.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function applies( int $episode_id ): bool {
		$row = Episodes::get( $episode_id );
		return $row && Breaking::applies( Template::get( $row['show_id'] ) );
	}

	/**
	 * Notes that nobody can make the media now, once per approval.
	 *
	 * @param int    $episode_id Episode.
	 * @param string $reason     Why.
	 */
	public static function now( int $episode_id, string $reason ): void {
		if ( ! empty( State::read( $episode_id )['text_at'] ) ) {
			return;
		}
		State::update( $episode_id, array( 'text_at' => time() ) );
		Log::add( 'episode', $episode_id, 'text_instead', Log::VIRTUAL, 0, array( 'reason' => $reason ) );
		/**
		 * Fires when a breaking news episode can only be published as text for now.
		 *
		 * @param int $episode_id Episode.
		 */
		do_action( 'anh_episode_as_text', $episode_id );
	}

	/**
	 * Whether an episode is published as text now. Approvals from before the show was made ready
	 * keep waiting for their media.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function due( int $episode_id ): bool {
		$row = Episodes::get( $episode_id );
		if ( ! $row || Status::APPROVED !== $row['status'] || '' === $row['script_hash'] || ! self::applies( $episode_id ) ) {
			return false;
		}
		$settings = Breaking::get( $row['show_id'] );
		if ( (int) $row['approved_at'] < $settings['since'] || Queue::media( $episode_id ) ) {
			return false;
		}
		$state = State::read( $episode_id );
		$noted = ( $state['key'] ?? '' ) === State::key( $row['script_hash'], $row['approved_at'] ) && ! empty( $state['text_at'] );
		return $noted || time() >= (int) $row['approved_at'] + $settings['minutes'] * MINUTE_IN_SECONDS;
	}
}
