<?php
/**
 * Settings of the Telegram distribution.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

use Autonewshost\Newsdesk\Connections\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Option `anh_telegram`: the default chat, chats of single shows and the retention. The bot
 * token is in the connection "Telegram". A show sends only if it also has the distribution
 * channel "telegram".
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
	 * @return array{chat:string,show_chats:array<int,string>,delete_after_hours:int}
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'chat'               => '',
				'show_chats'         => array(),
				'delete_after_hours' => 0,
			),
			is_array( $saved ) ? $saved : array()
		);
	}

	/**
	 * The bot token in clear text, empty if none is usable.
	 */
	public static function token(): string {
		self::adopt();
		return Services::settings( Services::TELEGRAM )['token'] ?? '';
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
	 * Chat of a show, empty if there is none.
	 *
	 * @param int $show_id Show.
	 */
	public static function chat( int $show_id ): string {
		$config = self::all();
		return (string) ( $config['show_chats'][ $show_id ] ?? $config['chat'] );
	}

	/**
	 * Hours after which messages are deleted, 0 to keep them.
	 */
	public static function hours(): int {
		return max( 0, min( self::MAX_HOURS, (int) self::all()['delete_after_hours'] ) );
	}

	/**
	 * Stores the token encrypted; an empty one removes it.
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
	 * @param string $chat    "@channelname" or numeric chat id.
	 * @param int    $show_id Show, 0 for the default.
	 */
	public static function set_chat( string $chat, int $show_id = 0 ): bool {
		if ( '' !== $chat && ! preg_match( '/^(@[A-Za-z0-9_]{4,32}|-?\d{1,20})$/', $chat ) ) {
			return false;
		}
		if ( ! $show_id ) {
			self::write( array( 'chat' => $chat ) );
			return true;
		}
		$chats = (array) self::all()['show_chats'];
		if ( '' === $chat ) {
			unset( $chats[ $show_id ] );
		} else {
			$chats[ $show_id ] = $chat;
		}
		self::write( array( 'show_chats' => $chats ) );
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
