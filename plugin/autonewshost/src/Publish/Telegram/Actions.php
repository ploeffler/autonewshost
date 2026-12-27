<?php
/**
 * Changes made on the Telegram page.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Data\Episodes;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Every method checks the actor's rights and the input; the nonce is checked by the caller
 * that takes the HTTP request. Input is unslashed.
 *
 * Token, default chat and retention concern all newsrooms and need the right to manage
 * settings; the chat of a show needs the right to manage distribution in its newsroom.
 */
final class Actions {

	/**
	 * Saves the form. Fields a person may not change are refused, not ignored.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input token, remove_token, chat, hours, show_chats[id].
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
	 * @return true|\WP_Error
	 */
	public static function retry( Actor $actor, int $episode_id ) {
		$row  = Episodes::get( $episode_id );
		$show = $row ? Template::get( $row['show_id'] ) : array();
		if ( ! $show || ! Matrix::allowed( $actor, Capabilities::MANAGE_DISTRIBUTION, (int) $show['newsroom_id'] ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
		}
		if ( ! in_array( Ledger::get( $episode_id )['state'] ?? '', array( Ledger::FAILED, Ledger::UNKNOWN ), true ) ) {
			return NewsroomGuard::invalid( array( __( 'There is nothing to send again.', 'autonewshost' ) ) );
		}
		if ( $row['approved_at'] < time() - Sender::CATCH_UP_WINDOW ) {
			return NewsroomGuard::invalid( array( __( 'The episode is too old to be sent.', 'autonewshost' ) ) );
		}
		Ledger::release( $episode_id );
		NewsroomGuard::log( $actor, 'episode', $episode_id, 'telegram_retry' );
		Module::schedule();
		return true;
	}
}
