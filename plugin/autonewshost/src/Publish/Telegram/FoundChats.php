<?php
/**
 * Chats a bot has been seen in.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

use Autonewshost\Newsdesk\Connections\Connection;

defined( 'ABSPATH' ) || exit;

/**
 * Option `anh_telegram_found`: number, name and kind of the channels and groups found for each
 * connection, because Telegram tells a bot about them for 24 hours only. Nothing else of what
 * Telegram reports is kept.
 */
final class FoundChats {

	public const OPTION = 'anh_telegram_found';

	/**
	 * Chats kept for each connection. A search checks as many.
	 */
	public const LIMIT = 30;

	/**
	 * Chats of a connection.
	 *
	 * @param string $connection Connection id.
	 * @return array<int,array{name:string,type:string}> By number, the latest first.
	 */
	public static function of( string $connection ): array {
		$chats = self::all()[ $connection ] ?? array();
		return is_array( $chats ) ? $chats : array();
	}

	/**
	 * Replaces the chats of a connection.
	 *
	 * @param string                                       $connection Connection id.
	 * @param array<int,array{name:string,type:string}> $chats      By number, the latest first.
	 */
	public static function keep( string $connection, array $chats ): void {
		$all                = self::all();
		$all[ $connection ] = array_slice( $chats, 0, self::LIMIT, true );
		self::write( array_filter( $all ) );
	}

	/**
	 * Forgets a connection.
	 *
	 * @param string $connection Connection id.
	 */
	public static function forget( string $connection ): void {
		$all = self::all();
		if ( isset( $all[ $connection ] ) ) {
			unset( $all[ $connection ] );
			self::write( $all );
		}
	}

	/**
	 * Forgets the chats if a connection has got another bot or is for other newsrooms now.
	 *
	 * @param Connection $before Connection as it was.
	 * @param Connection $after  Connection as it is stored.
	 */
	public static function changed( Connection $before, Connection $after ): void {
		if ( self::bot( $before ) !== self::bot( $after ) || $before->newsrooms !== $after->newsrooms ) {
			self::forget( $after->id );
		}
	}

	/**
	 * Number of the bot. A new token for the same bot starts with it too.
	 *
	 * @param Connection $c Connection.
	 */
	private static function bot( Connection $c ): string {
		return strstr( $c->get( 'token' ), ':', true ) ?: '';
	}

	/**
	 * Everything stored.
	 *
	 * @return array<string,mixed>
	 */
	private static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Stores everything.
	 *
	 * @param array<string,mixed> $all By connection id.
	 */
	private static function write( array $all ): void {
		if ( $all ) {
			update_option( self::OPTION, $all, false );
		} else {
			delete_option( self::OPTION );
		}
	}
}
