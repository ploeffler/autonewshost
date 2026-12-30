<?php
/**
 * Search for the channels and groups of a bot.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * The Bot API has no list of the chats of a bot. It only reports what has happened in them
 * during the last 24 hours, so the search reads these events and remembers the chats.
 *
 * Another program may use the same bot. So the events are only read, never confirmed (no
 * `offset`), the kinds of events are not changed (no `allowed_updates`), and a webhook stays.
 *
 * Like ChatTest, everything Telegram answers is a result with a `state`.
 */
final class ChatSearch {

	/**
	 * Events Telegram returns at most, the oldest ones.
	 */
	private const EVENTS = 100;

	/**
	 * Seconds the questions about bot and events may take each, seconds after which no further
	 * chat is checked, and seconds one check may take.
	 */
	private const START_TIME = 10;
	private const TIME       = 15;
	private const CHECK_TIME = 5;

	private const RECENT = 'anh_tg_searches_';

	/**
	 * Finds the chats of the bot that applies at a field.
	 *
	 * @param Actor  $actor Who asks.
	 * @param string $place Field: ChatTest::GENERAL, NEWSROOM or SHOW.
	 * @param int    $id    Newsroom or show, 0 for the general chat.
	 * @return array<string,mixed>|\WP_Error `state`, `message`; after a search also `chats` and `add`.
	 */
	public static function find( Actor $actor, string $place, int $id ) {
		$newsroom = ChatTest::newsroom( $actor, $place, $id );
		if ( is_wp_error( $newsroom ) ) {
			return $newsroom;
		}
		$connection = Config::connection( $newsroom );
		if ( $connection && ! self::sees( $actor, $connection ) ) {
			return ChatTest::result( 'shared', __( 'This bot also works for other newsrooms, so you cannot see its channels here.', 'autonewshost' ) . ' ' . ChatLink::advice() );
		}
		$problem = Route::connection_problem( $connection );
		if ( null !== $problem ) {
			return ChatTest::token( $actor, $connection || $newsroom ? $problem : __( 'No token is stored.', 'autonewshost' ) );
		}
		if ( ! ChatTest::count( $actor, self::RECENT ) ) {
			return new \WP_Error( ChatTest::LIMITED, __( 'Too many searches. Wait a minute and try again.', 'autonewshost' ) );
		}

		$api = new BotApi( $connection->get( 'token' ) );
		$me  = $api->call( 'getMe', array(), null, self::START_TIME );
		if ( ! $me['ok'] ) {
			return ChatTest::no_bot( $actor, $connection, $me );
		}
		$events = $api->call( 'getUpdates', array(), null, self::START_TIME );
		$known  = FoundChats::of( $connection->id );
		$new    = $events['ok'] ? self::chats( (array) $events['result'] ) : array();
		$notes  = array_filter( array( self::note( $events ) ) );

		list( $chats, $keep, $complete ) = self::check( $api, (int) ( $me['result']['id'] ?? 0 ), $new + $known );
		FoundChats::keep( $connection->id, $keep );
		if ( ! $complete ) {
			$notes[] = __( 'Not every channel could be checked. Search again later.', 'autonewshost' );
		}
		if ( ! $chats && ! $notes ) {
			$notes[] = __( 'No channel was found. Write a post in the channel and search again.', 'autonewshost' );
		}
		if ( ! $chats || $notes ) {
			$notes[] = ChatLink::advice();
		}
		return ChatTest::result(
			$chats ? 'found' : 'nothing',
			implode( ' ', $notes ),
			array(
				'chats' => $chats,
				'add'   => 'https://t.me/' . rawurlencode( (string) ( $me['result']['username'] ?? '' ) ) . '?startchannel&admin=post_messages',
			)
		);
	}

	/**
	 * Whether a person may see the chats of a bot: they manage the distribution of every
	 * newsroom it works for, else private channels of other newsrooms would show. The bot for
	 * all newsrooms also needs the right to manage settings.
	 *
	 * @param Actor      $actor      Who asks.
	 * @param Connection $connection Connection of the bot.
	 */
	private static function sees( Actor $actor, Connection $connection ): bool {
		if ( null === $connection->newsrooms && ! Matrix::allowed( $actor, Capabilities::MANAGE_SETTINGS, null ) ) {
			return false;
		}
		foreach ( $connection->newsrooms ?? array_keys( NewsroomGuard::newsrooms() ) as $newsroom ) {
			if ( ! Matrix::allowed( $actor, Capabilities::MANAGE_DISTRIBUTION, (int) $newsroom ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * What has to be said about the answer with the events, empty for nothing.
	 *
	 * @param array<string,mixed> $events Answer of BotApi.
	 */
	private static function note( array $events ): string {
		if ( $events['ok'] ) {
			return count( (array) $events['result'] ) >= self::EVENTS
				? __( 'Telegram only shows the oldest 100 events of this bot, so newer channels can be missing.', 'autonewshost' )
				: '';
		}
		if ( $events['unknown'] || $events['retry_after'] ) {
			return ChatTest::later()['message'];
		}
		if ( str_contains( $events['error'], 'webhook' ) ) {
			return __( 'Another program receives the events of this bot (webhook), so new channels cannot be searched. The webhook stays as it is.', 'autonewshost' );
		}
		if ( str_contains( $events['error'], 'Conflict' ) ) {
			return __( 'Another program is reading the events of this bot, so new channels cannot be searched now.', 'autonewshost' );
		}
		/* translators: %s: message of Telegram. */
		return sprintf( __( 'Telegram refuses the search: %s', 'autonewshost' ), $events['error'] );
	}

	/**
	 * Channels and groups in which something has happened. Chats with persons are left out.
	 *
	 * @param array<int,mixed> $events Events, the oldest first.
	 * @return array<int,array{name:string,type:string}> By number, the latest first.
	 */
	private static function chats( array $events ): array {
		$chats = array();
		foreach ( array_reverse( $events ) as $event ) {
			foreach ( is_array( $event ) ? $event : array() as $content ) {
				$chat = is_array( $content ) ? ( $content['chat'] ?? null ) : null;
				$id   = is_array( $chat ) ? NewsroomGuard::text( $chat['id'] ?? '' ) : '';
				if ( ! Config::is_chat( $id ) || ! in_array( $chat['type'] ?? '', array( 'channel', 'group', 'supergroup' ), true ) ) {
					continue;
				}
				$name           = sanitize_text_field( NewsroomGuard::text( $chat['title'] ?? '' ) );
				$chats[ $id ] ??= array(
					'name' => '' === $name ? $id : $name,
					'type' => $chat['type'],
				);
			}
		}
		return $chats;
	}

	/**
	 * Asks Telegram whether the bot is still in the chats and may write there.
	 *
	 * @param BotApi                                       $api   Calls.
	 * @param int                                          $bot   User id of the bot.
	 * @param array<int,array{name:string,type:string}> $chats Chats by number.
	 * @return array{0:array<int,array<string,mixed>>,1:array<int,array{name:string,type:string}>,2:bool}
	 *         Chats to show, chats to remember, and whether all were checked.
	 */
	private static function check( BotApi $api, int $bot, array $chats ): array {
		$show  = array();
		$keep  = array();
		$start = microtime( true );
		$done  = 0;
		while ( $chats ) {
			if ( $done >= FoundChats::LIMIT || microtime( true ) - $start > self::TIME ) {
				return array( $show, $keep + $chats, false );
			}
			$id     = (string) array_key_first( $chats );
			$chat   = $chats[ $id ];
			$answer = $api->call(
				'getChatMember',
				array(
					'chat_id' => $id,
					'user_id' => $bot,
				),
				null,
				self::CHECK_TIME
			);
			if ( $answer['unknown'] || $answer['retry_after'] ) {
				return array( $show, $keep + $chats, false );
			}
			++$done;
			unset( $chats[ $id ] );
			if ( '' !== $answer['new_chat'] ) {
				if ( ! isset( $keep[ $answer['new_chat'] ] ) ) {
					$chats += array( $answer['new_chat'] => array( 'type' => 'supergroup' ) + $chat );
				}
				continue;
			}
			$writes = $answer['ok'] ? self::writes( (array) $answer['result'], $chat['type'] ) : null;
			if ( null === $writes ) {
				continue; // The bot is not in this chat any more.
			}
			$keep[ $id ] = $chat;
			$show[]      = array(
				'chat'   => $id,
				'name'   => $chat['name'],
				'type'   => 'channel' === $chat['type'] ? 'channel' : 'group',
				'writes' => $writes,
			);
		}
		return array( $show, $keep, true );
	}

	/**
	 * Whether the bot may write in a chat, null if it is not in it.
	 *
	 * @param array<string,mixed> $member Answer to getChatMember.
	 * @param string              $type   Kind of chat.
	 */
	private static function writes( array $member, string $type ): ?bool {
		return match ( $member['status'] ?? '' ) {
			'creator'       => true,
			'administrator' => 'channel' !== $type || ! empty( $member['can_post_messages'] ),
			'member'        => 'channel' !== $type,
			'restricted'    => empty( $member['is_member'] ) ? null : ! empty( $member['can_send_messages'] ),
			default         => null,
		};
	}
}
