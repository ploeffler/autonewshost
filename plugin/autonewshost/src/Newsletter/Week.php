<?php
/**
 * Which edition is due.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsletter;

defined( 'ABSPATH' ) || exit;

/**
 * Plain calendar arithmetic in the time zone of the website.
 */
final class Week {

	/**
	 * The last time of the weekly schedule that has passed.
	 *
	 * @param \DateTimeImmutable $now     Now, in the time zone of the website.
	 * @param int                $weekday 1 (Monday) to 7.
	 * @param string             $time    "HH:MM".
	 */
	public static function slot( \DateTimeImmutable $now, int $weekday, string $time ): \DateTimeImmutable {
		list( $hour, $minute ) = array_map( 'intval', explode( ':', $time ) );
		$slot                  = $now->modify( '-' . ( ( (int) $now->format( 'N' ) - $weekday + 7 ) % 7 ) . ' days' )->setTime( $hour, $minute );
		return $slot > $now ? $slot->modify( '-7 days' ) : $slot;
	}

	/**
	 * Key of the week of a time, e.g. "2026-W07". There is one edition per key and newsroom.
	 *
	 * @param \DateTimeImmutable $slot Time.
	 */
	public static function key( \DateTimeImmutable $slot ): string {
		return $slot->format( 'o-\WW' );
	}
}
