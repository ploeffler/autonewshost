<?php
/**
 * Test message to a Telegram chat.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * One function for every field that takes a chat: the default chat, the chat of a newsroom and
 * the chat of a show. It sends through the bot that applies there, a fixed text without sound,
 * and changes neither settings nor the records of the episodes.
 *
 * Everything Telegram answers is a result with a `state`; an error is only what the person may
 * not do or has entered wrongly.
 */
final class ChatTest {

	public const GENERAL  = 'general';
	public const NEWSROOM = 'newsroom';
	public const SHOW     = 'show';

	/**
	 * Error code: too many tests in one minute.
	 */
	public const LIMITED = 'anh_too_many';

	/**
	 * Tests of a person per minute. The question before a test in a channel counts too.
	 */
	public const PER_MINUTE = 6;

	private const RECENT  = 'anh_tg_tests_';
	private const MESSAGE = 'anh_tg_test_';

	/**
	 * Tests a chat.
	 *
	 * @param Actor  $actor     Who asks.
	 * @param string $place     GENERAL, NEWSROOM or SHOW: the field.
	 * @param int    $id        Newsroom or show, 0 for the general chat.
	 * @param mixed  $entered   Content of the field, also if it is not saved. Empty: the chat that applies instead.
	 * @param bool   $confirmed Whether the person knows that all subscribers of a channel see the message.
	 * @return array<string,mixed>|\WP_Error `state`, `message` and what the state needs.
	 */
	public static function send( Actor $actor, string $place, int $id, mixed $entered, bool $confirmed ) {
		$newsroom = self::newsroom( $actor, $place, $id );
		if ( is_wp_error( $newsroom ) ) {
			return $newsroom;
		}
		$entered = ChatLink::to_chat( NewsroomGuard::text( $entered ) );
		if ( '' !== $entered && ! Config::is_chat( $entered ) ) {
			return NewsroomGuard::invalid( array( ChatLink::problem( $entered ) ) );
		}
		$connection          = Config::connection( $newsroom );
		list( $chat, $note ) = '' !== $entered ? array( $entered, '' ) : self::fallback( $place, $newsroom, $connection );
		if ( '' === $chat ) {
			return self::result( 'no_chat', __( 'There is no chat to test. Enter one first.', 'autonewshost' ) );
		}
		$problem = Route::connection_problem( $connection );
		if ( null !== $problem ) {
			return self::token( $actor, $connection || $newsroom ? $problem : __( 'No token is stored.', 'autonewshost' ) );
		}
		if ( ! self::count( $actor, self::RECENT ) ) {
			return new \WP_Error( self::LIMITED, __( 'Too many tests. Wait a minute and try again.', 'autonewshost' ) );
		}

		$result = self::deliver( $actor, $connection, $chat, $newsroom, $confirmed );
		if ( 'sent' === $result['state'] ) {
			$key = wp_generate_password( 20, false );
			set_transient(
				self::MESSAGE . $key,
				array(
					'user'       => $actor->id,
					'place'      => $place,
					'id'         => $id,
					'connection' => $connection->id,
				) + $result['sent'],
				Config::MAX_HOURS * HOUR_IN_SECONDS
			);
			NewsroomGuard::log( $actor, 'telegram', 0, 'tested', $result['sent'] );
			$result['key'] = $key;
		}
		unset( $result['sent'] );
		// A new number can only be taken over into the field that was tested.
		if ( '' !== $note ) {
			unset( $result['new_chat'] );
			$result['message'] .= ' ' . $note;
		}
		return $result;
	}

	/**
	 * Deletes a test message. Only the person who sent it can do that, at the same field.
	 *
	 * @param Actor  $actor Who asks.
	 * @param string $place GENERAL, NEWSROOM or SHOW.
	 * @param int    $id    Newsroom or show, 0 for the general chat.
	 * @param mixed  $key   Key of the answer to the test.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function delete( Actor $actor, string $place, int $id, mixed $key ) {
		$newsroom = self::newsroom( $actor, $place, $id );
		if ( is_wp_error( $newsroom ) ) {
			return $newsroom;
		}
		$name   = self::MESSAGE . preg_replace( '/[^A-Za-z0-9]/', '', NewsroomGuard::text( $key ) );
		$stored = get_transient( $name );
		if ( ! is_array( $stored ) || $actor->id !== $stored['user'] || $place !== $stored['place'] || $id !== $stored['id'] ) {
			return self::result( 'gone', __( 'This test message is not known any more. Delete it in the chat.', 'autonewshost' ) );
		}
		// The bot that has sent it, whatever applies by now.
		$connection = Repository::get( $stored['connection'] );
		$problem    = $connection ? Route::connection_problem( $connection ) : __( 'The connection it was sent with has been removed.', 'autonewshost' );
		if ( null !== $problem ) {
			return self::token( $actor, $problem );
		}
		$answer = ( new BotApi( $connection->get( 'token' ) ) )->call(
			'deleteMessage',
			array(
				'chat_id'    => $stored['chat'],
				'message_id' => $stored['message_id'],
			)
		);
		if ( $answer['ok'] || str_contains( $answer['error'], 'message to delete not found' ) ) {
			delete_transient( $name );
			return self::result( 'deleted', __( 'The test message has been deleted.', 'autonewshost' ) );
		}
		return $answer['unknown'] || $answer['retry_after']
			? self::later()
			/* translators: %s: message of Telegram. */
			: self::result( 'refused', sprintf( __( 'Telegram does not delete the message: %s. Delete it in the chat.', 'autonewshost' ), $answer['error'] ) );
	}

	/**
	 * Newsroom of a field, if the person may save that field.
	 *
	 * @param Actor  $actor Who asks.
	 * @param string $place GENERAL, NEWSROOM or SHOW.
	 * @param int    $id    Newsroom or show.
	 * @return int|\WP_Error 0 for the general chat.
	 */
	public static function newsroom( Actor $actor, string $place, int $id ) {
		if ( self::GENERAL === $place ) {
			return NewsroomGuard::deny( $actor, Capabilities::MANAGE_SETTINGS, null ) ?? 0;
		}
		$newsroom = self::SHOW === $place ? (int) ( Template::get( $id )['newsroom_id'] ?? 0 ) : $id;
		if ( ! isset( NewsroomGuard::newsrooms()[ $newsroom ] ) ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom does not exist.', 'autonewshost' ) ) );
		}
		return NewsroomGuard::deny( $actor, Capabilities::MANAGE_DISTRIBUTION, $newsroom ) ?? $newsroom;
	}

	/**
	 * Chat that applies while a field is empty, and a sentence that names it.
	 *
	 * @param string          $place      Field.
	 * @param int             $newsroom   Newsroom, 0 for the general chat.
	 * @param Connection|null $connection Connection that applies.
	 * @return array{0:string,1:string}
	 */
	private static function fallback( string $place, int $newsroom, ?Connection $connection ): array {
		if ( self::GENERAL === $place ) {
			return array( '', '' );
		}
		$shared = null === $connection?->newsrooms;
		$of_all = Config::chat( 0, 0, $shared );
		$chat   = self::SHOW === $place ? Config::chat( 0, $newsroom, $shared ) : $of_all;
		$own    = self::SHOW === $place && isset( Config::all()['newsroom_chats'][ $newsroom ] );
		return array(
			$chat,
			$own
				/* translators: %s: chat, such as @name. */
				? sprintf( __( 'The field is empty, so the chat of the newsroom applies: %s.', 'autonewshost' ), $chat )
				/* translators: %s: chat, such as @name. */
				: sprintf( __( 'The field is empty, so the chat for all newsrooms applies: %s.', 'autonewshost' ), $chat ),
		);
	}

	/**
	 * Asks Telegram for bot and chat, then sends.
	 *
	 * @param Actor      $actor      Who asks.
	 * @param Connection $connection Connection with a token.
	 * @param string     $chat       Chat.
	 * @param int        $newsroom   Newsroom, 0 for the general chat.
	 * @param bool       $confirmed  Whether a channel is fine.
	 * @return array<string,mixed> A result; after sending with `sent`.
	 */
	private static function deliver( Actor $actor, Connection $connection, string $chat, int $newsroom, bool $confirmed ): array {
		$api = new BotApi( $connection->get( 'token' ) );
		$me  = $api->call( 'getMe', array() );
		if ( ! $me['ok'] ) {
			return self::no_bot( $actor, $connection, $me );
		}
		$bot    = '@' . ( $me['result']['username'] ?? '' );
		$answer = $api->call( 'getChat', array( 'chat_id' => $chat ) );
		if ( ! $answer['ok'] ) {
			return self::refusal( $answer, $chat, $bot, false );
		}
		$found   = (array) $answer['result'];
		$name    = self::name( $found, $chat );
		$private = 'private' === ( $found['type'] ?? '' );
		if ( 'channel' === ( $found['type'] ?? '' ) && ! $confirmed ) {
			/* translators: %s: name of a channel. */
			return self::result( 'confirm', sprintf( __( '"%s" is a channel: all its subscribers will see the test message.', 'autonewshost' ), $name ) );
		}
		$sender = $newsroom ? NewsroomGuard::newsrooms()[ $newsroom ]['name'] : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$answer = $api->call(
			'sendMessage',
			array(
				'chat_id'              => $chat,
				/* translators: %s: name of the website or newsroom. */
				'text'                 => sprintf( __( 'Test from AutoNewsHost: %s', 'autonewshost' ), $sender ),
				'disable_notification' => 'true',
				'link_preview_options' => '{"is_disabled":true}',
			)
		);
		if ( $answer['unknown'] || ( $answer['ok'] && empty( $answer['result']['message_id'] ) ) ) {
			return self::result( 'unclear', __( 'Telegram has not confirmed the message. It may have arrived: check the chat before you test again.', 'autonewshost' ) );
		}
		if ( ! $answer['ok'] ) {
			return self::refusal( $answer, $name, $bot, $private );
		}
		return self::result(
			'sent',
			/* translators: 1: name of a chat, 2: name of a bot. */
			sprintf( __( 'The test message is in "%1$s", sent by %2$s.', 'autonewshost' ), $name, $bot ),
			array(
				'sent' => array(
					'chat'       => (string) ( $answer['result']['chat']['id'] ?? $chat ),
					'message_id' => (int) $answer['result']['message_id'],
				),
			)
		);
	}

	/**
	 * What a refusal of Telegram means, with the next step.
	 *
	 * @param array<string,mixed> $answer  Answer of BotApi.
	 * @param string              $name    Name of the chat.
	 * @param string              $bot     Name of the bot.
	 * @param bool                $person  Whether the chat is one with a person.
	 * @return array<string,mixed>
	 */
	private static function refusal( array $answer, string $name, string $bot, bool $person ): array {
		$error = $answer['error'];
		if ( '' !== $answer['new_chat'] ) {
			return self::result(
				'moved',
				/* translators: %s: numeric chat id. */
				sprintf( __( 'The group has a new number: %s.', 'autonewshost' ), $answer['new_chat'] ),
				array( 'new_chat' => $answer['new_chat'] )
			);
		}
		if ( $answer['unknown'] || $answer['retry_after'] ) {
			return self::later();
		}
		if ( preg_match( '/chat not found|PEER_ID_INVALID|USERNAME_(INVALID|NOT_OCCUPIED)/i', $error ) ) {
			/* translators: %s: chat, such as @name. */
			return self::result( 'not_found', sprintf( __( 'Telegram does not find the chat %s. Check the spelling (@name or number) and whether the bot has been added to it.', 'autonewshost' ), $name ) );
		}
		if ( ( $person && str_starts_with( $error, 'Forbidden' ) ) || preg_match( '/blocked by the user|initiate conversation|user is deactivated/i', $error ) ) {
			/* translators: %s: name of a bot. */
			return self::result( 'forbidden', sprintf( __( 'The bot %s may not write to this person. The person has to open the bot in Telegram and press "Start".', 'autonewshost' ), $bot ) );
		}
		if ( preg_match( '/^Forbidden|not enough rights|no rights|administrator rights|WRITE_FORBIDDEN|ADMIN_REQUIRED|not a member/i', $error ) ) {
			/* translators: 1: name of a bot, 2: name of a chat. */
			return self::result( 'forbidden', sprintf( __( 'The bot %1$s may not write in "%2$s". Add it there as an administrator with the right to post.', 'autonewshost' ), $bot, $name ) );
		}
		/* translators: %s: message of Telegram. */
		return self::result( 'refused', sprintf( __( 'Telegram refuses the test message: %s', 'autonewshost' ), $error ) );
	}

	/**
	 * Result for a bot that cannot be used, with the way to the connections for those who may go there.
	 *
	 * @param Actor  $actor   Who asks.
	 * @param string $problem What is wrong.
	 * @return array<string,mixed>
	 */
	public static function token( Actor $actor, string $problem ): array {
		if ( ! Services::central( Services::TELEGRAM ) ) {
			return self::result( 'token', $problem );
		}
		return user_can( $actor->user_id, 'manage_options' )
			? self::result( 'token', $problem, array( 'link' => Backend::url( Backend::CONNECTIONS ) ) )
			: self::result( 'token', $problem . ' ' . __( 'An administrator enters the credentials under Connections.', 'autonewshost' ) );
	}

	/**
	 * Result if Telegram does not say who the bot is.
	 *
	 * @param Actor               $actor      Who asks.
	 * @param Connection          $connection Connection of the bot.
	 * @param array<string,mixed> $me         Answer to getMe.
	 * @return array<string,mixed>
	 */
	public static function no_bot( Actor $actor, Connection $connection, array $me ): array {
		return $me['unknown'] || $me['retry_after']
			? self::later()
			/* translators: %s: name of a connection. */
			: self::token( $actor, sprintf( __( 'Telegram does not accept the bot token of the connection "%s".', 'autonewshost' ), $connection->label ) );
	}

	/**
	 * Result while Telegram is away or wants fewer requests.
	 *
	 * @return array<string,mixed>
	 */
	public static function later(): array {
		return self::result( 'later', __( 'Telegram cannot be reached or gets too many requests. Try again later.', 'autonewshost' ) );
	}

	/**
	 * Shape of a result.
	 *
	 * @param string              $state   State.
	 * @param string              $message One or two sentences for the person.
	 * @param array<string,mixed> $more    What the state needs.
	 * @return array<string,mixed>
	 */
	public static function result( string $state, string $message, array $more = array() ): array {
		return array(
			'state'   => $state,
			'message' => $message,
		) + $more;
	}

	/**
	 * Name of a chat for people.
	 *
	 * @param array<string,mixed> $found Answer to getChat.
	 * @param string              $chat  Chat as entered.
	 */
	private static function name( array $found, string $chat ): string {
		$name = (string) ( $found['title'] ?? trim( ( $found['first_name'] ?? '' ) . ' ' . ( $found['last_name'] ?? '' ) ) );
		return '' === $name ? $chat : $name;
	}

	/**
	 * Counts a test or a search.
	 *
	 * @param Actor  $actor Who asks.
	 * @param string $kind  Start of the name under which it is counted.
	 * @return bool False if there were too many in the last minute.
	 */
	public static function count( Actor $actor, string $kind ): bool {
		$name   = $kind . $actor->user_id;
		$recent = array_filter( (array) get_transient( $name ), static fn( $time ): bool => (int) $time > time() - MINUTE_IN_SECONDS );
		if ( count( $recent ) >= self::PER_MINUTE ) {
			return false;
		}
		$recent[] = time();
		set_transient( $name, array_values( $recent ), MINUTE_IN_SECONDS );
		return true;
	}
}
