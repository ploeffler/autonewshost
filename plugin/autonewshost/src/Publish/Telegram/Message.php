<?php
/**
 * Text of a Telegram message.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

defined( 'ABSPATH' ) || exit;

/**
 * Plain text: disclosure first, then title, stories and link. Stories are left out when the
 * message would get too long; disclosure and link never are.
 */
final class Message {

	/**
	 * Limit of a caption; used for text messages too.
	 */
	public const LIMIT = 1024;

	/**
	 * Builds the text.
	 *
	 * @param string   $disclosure Disclosure text.
	 * @param string   $title      Title of the episode.
	 * @param string[] $stories    One line per story.
	 * @param string   $link       Address, may be empty.
	 */
	public static function build( string $disclosure, string $title, array $stories, string $link ): string {
		$tail  = '' === $link ? '' : "\n\n" . $link;
		$text  = $disclosure;
		$room  = self::LIMIT - self::length( $text . $tail ) - 2;
		$text .= "\n\n" . self::cut( $title, max( 0, $room ) );
		$first = true;
		foreach ( $stories as $story ) {
			$line = ( $first ? "\n\n" : "\n" ) . '• ' . $story;
			if ( self::length( $text . $line . $tail ) > self::LIMIT ) {
				break;
			}
			$text .= $line;
			$first = false;
		}
		return $text . $tail;
	}

	/**
	 * Length as Telegram counts it (UTF-16 code units).
	 *
	 * @param string $text UTF-8 text.
	 */
	public static function length( string $text ): int {
		// Characters beyond the basic plane (four bytes in UTF-8) count twice.
		return (int) preg_match_all( '/./su', $text ) + (int) preg_match_all( '/[\x{10000}-\x{10FFFF}]/u', $text );
	}

	/**
	 * Shortens a text to a length.
	 *
	 * @param string $text Text.
	 * @param int    $max  Code units.
	 */
	private static function cut( string $text, int $max ): string {
		if ( self::length( $text ) <= $max ) {
			return $text;
		}
		$chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		while ( $chars && self::length( implode( '', $chars ) ) >= $max ) {
			array_pop( $chars );
		}
		return $max > 0 ? implode( '', $chars ) . '…' : '';
	}
}
