<?php
/**
 * Settings of the Telegram distribution.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

defined( 'ABSPATH' ) || exit;

/**
 * Option `anh_telegram`: the encrypted bot token, the default chat, chats of single shows and
 * the retention. A show sends only if it also has the distribution channel "telegram".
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
	 * @return array{token:string,chat:string,show_chats:array<int,string>,delete_after_hours:int}
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'token'              => '',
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
		return Vault::open( (string) self::all()['token'] );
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
		$sealed = '';
		if ( '' !== $token ) {
			if ( ! preg_match( '/^\d+:[A-Za-z0-9_-]{20,}$/', $token ) ) {
				return false;
			}
			$sealed = Vault::seal( $token );
			if ( '' === $sealed ) {
				return false;
			}
		}
		self::write( array( 'token' => $sealed ) );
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
