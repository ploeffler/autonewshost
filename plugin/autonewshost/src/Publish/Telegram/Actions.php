<?php
/**
 * Changes made on the Telegram page.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Render\Core\State;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Every method checks the actor's rights and the input; the nonce is checked by the caller
 * that takes the HTTP request. Input is unslashed.
 *
 * Token, default chat and retention concern all newsrooms and need the right to manage
 * settings; the chat of a newsroom or show needs the right to manage distribution there.
 */
final class Actions {

	/**
	 * Error code: it may have arrived, so sending again needs a confirmation.
	 */
	public const UNCLEAR = 'anh_send_unclear';

	/**
	 * Saves the form. Fields a person may not change are refused, not ignored.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input token, remove_token, chat, hours, newsroom_chats[id], show_chats[id].
	 * @return true|\WP_Error
	 */
	public static function save( Actor $actor, array $input ) {
		$errors  = array();
		$general = isset( $input['chat'] ) || isset( $input['hours'] ) || isset( $input['token'] ) || ! empty( $input['remove_token'] );
		if ( $general ) {
			$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SETTINGS, null );
			if ( $denied ) {
				return $denied;
			}
		}
		$shows = is_array( $input['show_chats'] ?? null ) ? $input['show_chats'] : array();
		foreach ( array_keys( $shows ) as $show_id ) {
			$show   = Template::get( (int) $show_id );
			$denied = $show ? NewsroomGuard::deny( $actor, Capabilities::MANAGE_DISTRIBUTION, (int) $show['newsroom_id'] )
				: NewsroomGuard::invalid( array( __( 'This show does not exist.', 'autonewshost' ) ) );
			if ( $denied ) {
				return $denied;
			}
		}
		$rooms = is_array( $input['newsroom_chats'] ?? null ) ? $input['newsroom_chats'] : array();
		foreach ( array_keys( $rooms ) as $room_id ) {
			$denied = isset( NewsroomGuard::newsrooms()[ $room_id ] ) ? NewsroomGuard::deny( $actor, Capabilities::MANAGE_DISTRIBUTION, (int) $room_id )
				: NewsroomGuard::invalid( array( __( 'This newsroom does not exist.', 'autonewshost' ) ) );
			if ( $denied ) {
				return $denied;
			}
		}

		$token = trim( NewsroomGuard::text( $input['token'] ?? '' ) );
		if ( ! empty( $input['remove_token'] ) ) {
			Config::set_token( '' );
		} elseif ( '' !== $token && ! Config::set_token( $token ) ) {
			$errors[] = __( 'This is not a bot token, or this server cannot encrypt it.', 'autonewshost' );
		}
		$invalid_chat = __( 'A chat is a channel name such as @name or a numeric chat id.', 'autonewshost' );
		if ( isset( $input['chat'] ) && ! Config::set_chat( trim( NewsroomGuard::text( $input['chat'] ) ) ) ) {
			$errors[] = $invalid_chat;
		}
		if ( isset( $input['hours'] ) ) {
			$hours = trim( NewsroomGuard::text( $input['hours'] ) );
			if ( ! ctype_digit( '' === $hours ? '0' : $hours ) || ! Config::set_hours( (int) $hours ) ) {
				$errors[] = __( 'Messages can be deleted after 1 to 47 hours, or kept with 0.', 'autonewshost' );
			}
		}
		foreach ( $rooms as $room_id => $chat ) {
			if ( ! Config::set_newsroom_chat( trim( NewsroomGuard::text( $chat ) ), (int) $room_id ) ) {
				$errors[] = $invalid_chat;
			}
		}
		foreach ( $shows as $show_id => $chat ) {
			if ( ! Config::set_chat( trim( NewsroomGuard::text( $chat ) ), (int) $show_id ) ) {
				$errors[] = $invalid_chat;
			}
		}
		NewsroomGuard::log( $actor, 'telegram', 0, 'updated' );
		return $errors ? NewsroomGuard::invalid( array_values( array_unique( $errors ) ) ) : true;
	}

	/**
	 * Sends an episode again after a failed or unclear attempt.
	 *
	 * @param Actor $actor      Who acts.
	 * @param int   $episode_id Episode.
	 * @param bool  $confirmed  Whether the person knows that an unclear message may have arrived.
	 * @return true|\WP_Error
	 */
	public static function retry( Actor $actor, int $episode_id, bool $confirmed = true ) {
		$row  = Episodes::get( $episode_id );
		$show = $row ? Template::get( $row['show_id'] ) : array();
		if ( ! $show || ! Matrix::allowed( $actor, Capabilities::MANAGE_DISTRIBUTION, (int) $show['newsroom_id'] ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
		}
		$refusal = self::refusal( $episode_id );
		if ( null !== $refusal ) {
			return NewsroomGuard::invalid( array( $refusal ) );
		}
		if ( ! $confirmed && Ledger::UNKNOWN === Ledger::get( $episode_id )['state'] ) {
			return new \WP_Error( self::UNCLEAR, __( 'The message may have arrived. Check the chat and confirm before it is sent again.', 'autonewshost' ) );
		}
		if ( ! Ledger::release( $episode_id, $confirmed ? array( Ledger::FAILED, Ledger::UNKNOWN ) : array( Ledger::FAILED ) ) ) {
			return NewsroomGuard::invalid( array( __( 'There is nothing to send again.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'episode', $episode_id, 'telegram_retry' );
		Module::schedule();
		return true;
	}

	/**
	 * Bot and chat for the next message of an episode.
	 *
	 * @param array<string,mixed> $row    Row of the episode.
	 * @param array<string,mixed> $show   Its show.
	 * @param array<string,mixed> $record Record of the ledger, empty if there is none.
	 */
	public static function route( array $row, array $show, array $record ): Route {
		$key = State::key( (string) $row['script_hash'], (int) $row['approved_at'] );
		return Route::of( $show, Ledger::repeats( $record, $key ) ? $record : array() );
	}

	/**
	 * Why an episode cannot be sent again, null if it can.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function refusal( int $episode_id ): ?string {
		$record = Ledger::get( $episode_id );
		if ( ! in_array( $record['state'] ?? '', array( Ledger::FAILED, Ledger::UNKNOWN ), true ) ) {
			return __( 'There is nothing to send again.', 'autonewshost' );
		}
		$row  = Episodes::get( $episode_id );
		$show = $row ? Template::get( $row['show_id'] ) : array();
		if ( ! $show || Status::APPROVED !== $row['status'] ) {
			return __( 'The episode is not approved.', 'autonewshost' );
		}
		if ( $row['approved_at'] < time() - Sender::CATCH_UP_WINDOW ) {
			return __( 'The episode is too old to be sent.', 'autonewshost' );
		}
		if ( ! in_array( 'telegram', (array) $show['channels'], true ) ) {
			return __( 'Telegram is not set up for this show.', 'autonewshost' );
		}
		return self::route( $row, $show, $record )->problem();
	}
}
