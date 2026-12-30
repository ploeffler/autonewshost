<?php
/**
 * How large and how long own videos may be.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Video;

defined( 'ABSPATH' ) || exit;

/**
 * The reasons for the values, with measurements, are in docs/eigene-videos.md.
 */
final class Limits {

	/**
	 * Longest and shortest side of the picture in pixels.
	 */
	public const MAX_SIDE = 3840;
	public const MIN_SIDE = 120;

	/**
	 * Pictures per second.
	 */
	public const MAX_RATE = 60;

	/**
	 * Shortest video in seconds.
	 */
	public const MIN_SECONDS = 1;

	/**
	 * Largest subtitle file.
	 */
	public const SUBTITLE_BYTES = 1048576;

	/**
	 * Largest file in bytes.
	 */
	public static function bytes(): int {
		/**
		 * Filters the largest size of an own video. An episode that is made with OpenHands loads
		 * the file into the memory of PHP.
		 *
		 * @param int $bytes Default 100 MB.
		 */
		return max( 1, (int) apply_filters( 'anh_video_max_bytes', 100 * MB_IN_BYTES ) );
	}

	/**
	 * Largest file this server lets through, in bytes.
	 */
	public static function upload_bytes(): int {
		return min( self::bytes(), max( 1, (int) wp_max_upload_size() ) );
	}

	/**
	 * Longest video in seconds.
	 */
	public static function seconds(): int {
		/**
		 * Filters the longest own video. How much of it an episode may show is a limit of its own.
		 *
		 * @param int $seconds Default 30 minutes.
		 */
		return max( 1, (int) apply_filters( 'anh_video_max_seconds', 30 * MINUTE_IN_SECONDS ) );
	}

	/**
	 * Longest part of a video in an episode, in seconds.
	 */
	public static function excerpt(): int {
		/**
		 * Filters the longest part of an own video that an episode may show.
		 *
		 * @param int $seconds Default 5 minutes.
		 */
		return max( 1, (int) apply_filters( 'anh_video_max_excerpt', 5 * MINUTE_IN_SECONDS ) );
	}
}
