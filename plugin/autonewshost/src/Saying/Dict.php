<?php
/**
 * Small text helpers for sayings.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

defined( 'ABSPATH' ) || exit;

/**
 * Comparing two sayings and setting the spacing of a spoken text. Pure text, no WordPress.
 */
final class Dict {

	/**
	 * The text in a shape that compares: lower case, one space between the words, without a
	 * closing period. Two imports of the same saying then meet.
	 *
	 * @param string $text Text.
	 */
	public static function normal( string $text ): string {
		$text = str_replace( array( "\u{00A0}", "\r", "\n", "\t" ), ' ', $text );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		$text = trim( $text, " \t." );
		return mb_strtolower( $text, 'UTF-8' );
	}

	/**
	 * Joins parts with one space, leaving out empty ones. A part keeps its own punctuation.
	 *
	 * @param string ...$parts Parts.
	 */
	public static function join( string ...$parts ): string {
		$kept = array();
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' !== $part ) {
				$kept[] = $part;
			}
		}
		return (string) preg_replace( '/\s+/u', ' ', implode( ' ', $kept ) );
	}

	/**
	 * The text with a closing period, unless it ends with a punctuation mark already.
	 *
	 * @param string $text Text.
	 */
	public static function sentence( string $text ): string {
		$text = trim( $text );
		if ( '' === $text ) {
			return '';
		}
		return preg_match( '/[.!?:;„“"”]$/u', $text ) ? $text : $text . '.';
	}
}
