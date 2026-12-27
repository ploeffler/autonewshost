<?php
/**
 * The short text of a reel.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Reel;

use Autonewshost\I18n\Profile;
use Autonewshost\Render\Local\Text as Sentences;

defined( 'ABSPATH' ) || exit;

/**
 * Shortens the approved text of one story. Nothing is reworded: sentences are only left
 * out, and never the first one, the source mention or the rating.
 */
final class Text {

	/**
	 * Words of a reel, disclosure included. At about 150 words per minute this stays
	 * clearly below the 60 seconds the render scripts accept.
	 */
	public const MAX_WORDS = 110;

	/**
	 * The text, or null if even the sentences that must stay are too long.
	 *
	 * @param string $text     Story segment of the approved script.
	 * @param string $language Language of the script.
	 * @param int    $budget   Most words.
	 */
	public static function shorten( string $text, string $language, int $budget ): ?string {
		$texts = Profile::texts( $language );
		$text  = trim( $text );
		// "In other news." makes no sense on its own.
		foreach ( (array) $texts['transitions'] as $transition ) {
			if ( '' !== $transition && str_starts_with( $text, $transition . ' ' ) ) {
				$text = substr( $text, strlen( $transition ) + 1 );
				break;
			}
		}
		if ( self::words( $text ) <= $budget ) {
			return $text;
		}

		// The end of a story: the source mention and, if there is one, the rating.
		$rating = '';
		foreach ( (array) $texts['ratings'] as $sentence ) {
			if ( '' !== $sentence && str_ends_with( $text, $sentence ) ) {
				$rating = $sentence;
				break;
			}
		}
		$body = Sentences::sentences( '' === $rating ? $text : substr( $text, 0, -strlen( $rating ) ) );
		if ( count( $body ) < 2 ) {
			return null;
		}
		$tail = trim( array_pop( $body ) . ' ' . $rating );
		$kept = array_shift( $body );
		$left = $budget - self::words( $kept ) - self::words( $tail );
		if ( $left < 0 ) {
			return null;
		}
		foreach ( $body as $sentence ) {
			$left -= self::words( $sentence );
			if ( $left < 0 ) {
				break;
			}
			$kept .= ' ' . $sentence;
		}
		return $kept . ' ' . $tail;
	}

	/**
	 * Number of words.
	 *
	 * @param string $text Text.
	 */
	public static function words( string $text ): int {
		return count( (array) preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) );
	}
}
