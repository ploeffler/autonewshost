<?php
/**
 * Settings of the Telegram distribution.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Option `anh_telegram`: the default chat, chats of newsrooms and of single shows, and the
 * retention. The bot tokens are in the connections "Telegram", one for all newsrooms and any
 * number for single ones. A show sends only if it also has the distribution channel "telegram".
 * Route finds the bot and the chat for a show.
 */
final class Config {

	public const OPTION = 'anh_telegram';

	/**
	 * Telegram lets a bot delete a message for 48 hours only.
	 */
	public const MAX_HOURS = 47;

	/**
	 * Stored values over defaults.
	 *
	 * @return array{chat:string,newsroom_chats:array<int,string>,show_chats:array<int,string>,delete_after_hours:int}
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'chat'               => '',
				'newsroom_chats'     => array(),
				'show_chats'         => array(),
				'delete_after_hours' => 0,
			),
			is_array( $saved ) ? $saved : array()
		);
	}

	/**
	 * Token of the bot for all newsrooms in clear text, empty if none is usable.
	 */
	public static function token(): string {
		self::adopt();
		return Services::settings( Services::TELEGRAM )['token'] ?? '';
	}

	/**
	 * The connection that applies to a newsroom, also if it is switched off.
	 *
	 * @param int $newsroom_id Newsroom.
	 */
	public static function connection( int $newsroom_id ): ?Connection {
		self::adopt();
		return Services::for_newsroom( Services::TELEGRAM, $newsroom_id );
	}

	/**
	 * Whether any bot can be used now.
	 */
	public static function usable(): bool {
		self::adopt();
		foreach ( Repository::all() as $c ) {
			if ( Services::TELEGRAM === $c->driver && $c->enabled && '' !== $c->get( 'token' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a text has the form of a bot token.
	 *
	 * @param string $token Text.
	 */
	public static function is_token( string $token ): bool {
		return 1 === preg_match( '/^\d+:[A-Za-z0-9_-]{20,}$/', $token );
	}

	/**
	 * Whether a text has the form of a chat: "@channelname" or a numeric chat id.
	 *
	 * @param string $chat Text.
	 */
	public static function is_chat( string $chat ): bool {
		return 1 === preg_match( '/^(@[A-Za-z0-9_]{4,32}|-?\d{1,20})$/D', $chat );
	}

	/**
	 * Moves the token version 1.0 kept in this option into the connection. One that cannot be
	 * read (the salts have changed) stays where it is.
	 */
	public static function adopt(): void {
		$saved = get_option( self::OPTION, array() );
		$token = is_array( $saved ) ? Vault::open( (string) ( $saved['token'] ?? '' ) ) : '';
		if ( '' !== $token && Services::store( Services::TELEGRAM, array( 'token' => $token ) ) ) {
			unset( $saved['token'] );
			update_option( self::OPTION, $saved, false );
		}
	}

	/**
	 * Chat of a show, else of its newsroom, else the one for all; empty if there is none.
	 *
	 * @param int  $show_id     Show, 0 for none.
	 * @param int  $newsroom_id Newsroom of the show, 0 for none.
	 * @param bool $shared      Whether the bot for all newsrooms sends. The chat for all is only for it.
	 */
	public static function chat( int $show_id, int $newsroom_id = 0, bool $shared = true ): string {
		$config = self::all();
		return (string) ( $config['show_chats'][ $show_id ] ?? $config['newsroom_chats'][ $newsroom_id ] ?? ( $shared ? $config['chat'] : '' ) );
	}

	/**
	 * Hours after which messages are deleted, 0 to keep them.
	 */
	public static function hours(): int {
		return max( 0, min( self::MAX_HOURS, (int) self::all()['delete_after_hours'] ) );
	}

	/**
	 * Stores the token of the bot for all newsrooms encrypted; an empty one removes it.
	 *
	 * @param string $token Token in clear text.
	 * @return bool False if it is not a bot token or cannot be encrypted.
	 */
	public static function set_token( string $token ): bool {
		if ( '' !== $token && ! self::is_token( $token ) ) {
			return false;
		}
		if ( ! Services::store( Services::TELEGRAM, array( 'token' => $token ) ) ) {
			return false;
		}
		$saved = get_option( self::OPTION, array() );
		if ( is_array( $saved ) && isset( $saved['token'] ) ) {
			unset( $saved['token'] ); // Left over from version 1.0.
			update_option( self::OPTION, $saved, false );
		}
		return true;
	}

	/**
	 * Sets the default chat (show 0) or the chat of a show; an empty one removes it.
	 *
	 * @param string $chat    "@channelname", numeric chat id or a link, see ChatLink.
	 * @param int    $show_id Show, 0 for the default.
	 */
	public static function set_chat( string $chat, int $show_id = 0 ): bool {
		return $show_id ? self::store_chat( $chat, 'show_chats', $show_id ) : self::store_chat( $chat );
	}

	/**
	 * Sets the chat of a newsroom; an empty one removes it.
	 *
	 * @param string $chat        "@channelname", numeric chat id or a link, see ChatLink.
	 * @param int    $newsroom_id Newsroom.
	 */
	public static function set_newsroom_chat( string $chat, int $newsroom_id ): bool {
		return self::store_chat( $chat, 'newsroom_chats', $newsroom_id );
	}

	/**
	 * Forgets a deleted newsroom.
	 *
	 * @param int $newsroom_id Newsroom.
	 */
	public static function forget_newsroom( int $newsroom_id ): void {
		if ( isset( self::all()['newsroom_chats'][ $newsroom_id ] ) ) {
			self::set_newsroom_chat( '', $newsroom_id );
		}
	}

	/**
	 * Stores or removes a chat.
	 *
	 * @param string $chat  "@channelname", numeric chat id, a link to the chat, or empty.
	 * @param string $field Field with chats by id; empty for the default chat.
	 * @param int    $id    Id in the list.
	 * @return bool False if this is not a chat.
	 */
	private static function store_chat( string $chat, string $field = '', int $id = 0 ): bool {
		$chat = ChatLink::to_chat( $chat );
		if ( '' !== $chat && ! self::is_chat( $chat ) ) {
			return false;
		}
		if ( '' === $field ) {
			self::write( array( 'chat' => $chat ) );
			return true;
		}
		$chats = (array) self::all()[ $field ];
		if ( '' === $chat ) {
			unset( $chats[ $id ] );
		} else {
			$chats[ $id ] = $chat;
		}
		self::write( array( $field => $chats ) );
		return true;
	}

	/**
	 * Sets the retention.
	 *
	 * @param int $hours 0 to 47.
	 */
	public static function set_hours( int $hours ): bool {
		if ( $hours < 0 || $hours > self::MAX_HOURS ) {
			return false;
		}
		self::write( array( 'delete_after_hours' => $hours ) );
		return true;
	}

	/**
	 * Changes single values.
	 *
	 * @param array<string,mixed> $values Values.
	 */
	private static function write( array $values ): void {
		update_option( self::OPTION, array_merge( self::all(), $values ), false );
	}
}
