<?php
/**
 * Estimated spoken length.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Selection;

use Autonewshost\Source\Event;

defined( 'ABSPATH' ) || exit;

/**
 * Rough length from the number of words; the real length is only known after speech synthesis.
 */
final class Length {

	public const WORDS_PER_MINUTE = 150;

	/**
	 * Seconds per story for source mention, rating and transition.
	 */
	public const STORY_EXTRA = 6;

	/**
	 * Seconds of the segments around the stories, by segment type.
	 */
	public const SEGMENTS = array(
		'intro'     => 8,
		'alert'     => 4,
		'headlines' => 12,
		'recap'     => 20,
		'outro'     => 8,
	);

	/**
	 * Length of one story: heading and summary.
	 *
	 * @param Event $event Event.
	 */
	public static function of_story( Event $event ): int {
		return self::of_text( wp_strip_all_tags( $event->heading() . ' ' . $event->summary ) ) + self::STORY_EXTRA;
	}

	/**
	 * Length of a spoken text.
	 *
	 * @param string $text Text.
	 */
	public static function of_text( string $text ): int {
		$words = preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		return (int) ceil( count( $words ? $words : array() ) * 60 / self::WORDS_PER_MINUTE );
	}

	/**
	 * Length of everything but the stories.
	 *
	 * @param array<string,mixed> $format Format from Show\Formats::load().
	 */
	public static function of_frame( array $format ): int {
		$seconds = 0;
		foreach ( $format['segments'] as $segment ) {
			$seconds += self::SEGMENTS[ $segment['type'] ] ?? 0;
		}
		return $seconds;
	}
}
