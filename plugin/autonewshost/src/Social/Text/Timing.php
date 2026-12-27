<?php
/**
 * When a post goes out.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Pure logic.
 */
final class Timing {

	/**
	 * Settings of a network: delay and gap in minutes, quiet hours "HH:MM" (empty = none).
	 *
	 * @return array{delay:int,gap:int,quiet_from:string,quiet_to:string}
	 */
	public static function defaults(): array {
		return array(
			'delay'      => 0,
			'gap'        => 15,
			'quiet_from' => '',
			'quiet_to'   => '',
		);
	}

	/**
	 * The first time from release plus delay that is outside the quiet hours and keeps the gap
	 * to the other posts of the network. Breaking news waits for neither.
	 *
	 * @param int                 $release  Time the episode goes out.
	 * @param array<string,mixed> $settings See defaults().
	 * @param int[]               $taken    Planned times of the network.
	 * @param \DateTimeZone       $zone     Time zone of the site.
	 * @param bool                $breaking Breaking news.
	 */
	public static function slot( int $release, array $settings, array $taken, \DateTimeZone $zone, bool $breaking = false ): int {
		$settings = array_merge( self::defaults(), $settings );
		if ( $breaking ) {
			return $release;
		}
		$time = $release + 60 * max( 0, (int) $settings['delay'] );
		$gap  = 60 * max( 0, (int) $settings['gap'] );
		sort( $taken );
		$rounds = 2 * count( $taken ) + 2;
		// Every round moves forward, past one quiet period or one post.
		for ( $round = 0; $round <= $rounds; $round++ ) {
			$before = $time;
			$time   = self::after_quiet( $time, (string) $settings['quiet_from'], (string) $settings['quiet_to'], $zone );
			foreach ( $taken as $other ) {
				if ( abs( $time - $other ) < $gap ) {
					$time = $other + $gap;
				}
			}
			if ( $time === $before ) {
				break;
			}
		}
		return $time;
	}

	/**
	 * The end of the quiet period if the time is inside one.
	 *
	 * @param int           $time Time.
	 * @param string        $from "HH:MM".
	 * @param string        $to   "HH:MM", before $from if the period spans midnight.
	 * @param \DateTimeZone $zone Time zone.
	 */
	private static function after_quiet( int $time, string $from, string $to, \DateTimeZone $zone ): int {
		$valid = '/^([01]\d|2[0-3]):[0-5]\d$/';
		if ( $from === $to || ! preg_match( $valid, $from ) || ! preg_match( $valid, $to ) ) {
			return $time;
		}
		$local = ( new \DateTimeImmutable( '@' . $time ) )->setTimezone( $zone );
		$clock = $local->format( 'H:i' );
		$quiet = $from < $to ? ( $clock >= $from && $clock < $to ) : ( $clock >= $from || $clock < $to );
		if ( ! $quiet ) {
			return $time;
		}
		$end = $local->setTime( (int) substr( $to, 0, 2 ), (int) substr( $to, 3 ) );
		return ( $end <= $local ? $end->modify( '+1 day' ) : $end )->getTimestamp();
	}
}
