<?php
/**
 * Links to Telegram chats.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

defined( 'ABSPATH' ) || exit;

/**
 * Turns what people copy in Telegram into what the Bot API takes. The forms are described at
 * https://core.telegram.org/api/links; an invitation does not tell a bot which chat it leads to.
 */
final class ChatLink {

	/**
	 * First parts of links that are no names of chats.
	 */
	private const RESERVED = array(
		'addemoji',
		'addlist',
		'addstickers',
		'addstyle',
		'addtheme',
		'auction',
		'boost',
		'call',
		'confirmphone',
		'contact',
		'giftcode',
		'invoice',
		'joinchat',
		'login',
		'newbot',
		'oauth',
		'proxy',
		'setlanguage',
		'share',
		'socks',
	);

	/**
	 * The chat a link leads to, "@name" or a number. Anything else comes back trimmed.
	 *
	 * @param string $entered What was entered.
	 */
	public static function to_chat( string $entered ): string {
		$entered = trim( $entered );
		$parts   = self::parts( $entered );
		if ( ! $parts ) {
			return $entered;
		}
		if ( 'c' === $parts[0] ) {
			// A private chat, with a post and perhaps the topic before it.
			return preg_match( '~^c/([1-9]\d{0,11})(/\d+){0,2}$~D', implode( '/', $parts ), $found )
				? (string) -( 1000000000000 + (int) $found[1] )
				: $entered;
		}
		if ( 's' === $parts[0] ) {
			array_shift( $parts ); // The preview in the browser.
		}
		return preg_match( '~^([A-Za-z][A-Za-z0-9_]{3,31})(/\d+){0,2}$~D', implode( '/', $parts ), $found ) && ! in_array( strtolower( $found[1] ), self::RESERVED, true )
			? '@' . $found[1]
			: $entered;
	}

	/**
	 * Why something is not a chat, with what helps instead.
	 *
	 * @param string $entered What was entered.
	 */
	public static function problem( string $entered ): string {
		$parts = self::parts( trim( $entered ) );
		if ( $parts && ( 'joinchat' === strtolower( $parts[0] ) || str_starts_with( $parts[0], '+' ) ) ) {
			return __( 'An invitation link does not tell the bot which chat it leads to.', 'autonewshost' ) . ' ' . self::advice();
		}
		return __( 'A chat is a channel name such as @name, a numeric chat id or a link to a post in the channel.', 'autonewshost' );
	}

	/**
	 * How to get a link that always works.
	 */
	public static function advice(): string {
		return __( 'Choose "Copy link" at a post in the channel and paste it here.', 'autonewshost' );
	}

	/**
	 * Parts of the path of a link to Telegram, without parameters.
	 *
	 * @param string $entered Text.
	 * @return string[] Empty if it is not such a link.
	 */
	private static function parts( string $entered ): array {
		if ( ! preg_match( '~^(?:https?://)?(?:www\.)?(?:t\.me|telegram\.(?:me|dog))/([^?#\s]+)(?:[?#]\S*)?$~iD', $entered, $found ) ) {
			return array();
		}
		return array_values( array_filter( explode( '/', $found[1] ), static fn( string $part ): bool => '' !== $part ) );
	}
}
