<?php
/**
 * Which presenter is on air.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Staff;

defined( 'ABSPATH' ) || exit;

/**
 * The appearance rules as plain functions.
 */
final class Rotation {

	/**
	 * The first eligible presenter of the show.
	 */
	public const FIXED = 'fixed';

	/**
	 * The presenters take turns, episode by episode.
	 */
	public const ROTATE = 'rotate';

	/**
	 * Picks a presenter. The rules are relaxed step by step, so that an episode
	 * never stays without a presenter while the newsroom has an active one:
	 * first those chosen for the show who may appear on this day, then any who
	 * may appear on this day, then any.
	 *
	 * @param array<int,int[]> $active  Active presenters of the newsroom: id => weekdays (1 = Monday), empty for every day.
	 * @param int[]            $chosen  Presenters of the show in their order; empty for all.
	 * @param string           $mode    FIXED or ROTATE.
	 * @param int              $weekday Day of the broadcast, 1 to 7.
	 * @param int              $last    Presenter of the previous episode, 0 if none.
	 * @return int Id, 0 if the newsroom has no active presenter.
	 */
	public static function pick( array $active, array $chosen, string $mode, int $weekday, int $last ): int {
		if ( ! $active ) {
			return 0;
		}
		$all    = array_keys( $active );
		$wanted = $chosen ? array_values( array_intersect( $chosen, $all ) ) : $all;
		$today  = static fn( int $id ): bool => ! $active[ $id ] || in_array( $weekday, $active[ $id ], true );
		$order  = $chosen ? $chosen : $all;
		$pool   = array_filter( $wanted, $today );
		if ( ! $pool ) {
			$pool  = array_filter( $all, $today );
			$order = $all;
		}
		if ( ! $pool ) {
			$pool  = $wanted ? $wanted : $all;
			$order = $wanted ? $order : $all;
		}
		$pool = array_values( $pool );
		if ( self::ROTATE !== $mode ) {
			return $pool[0];
		}
		// The next one after the last, in the order of the list, so that a day off does not restart the turns.
		$at = array_search( $last, $order, true );
		if ( false === $at ) {
			return $pool[0];
		}
		$count = count( $order );
		for ( $step = 1; $step <= $count; $step++ ) {
			$next = $order[ ( $at + $step ) % $count ];
			if ( in_array( $next, $pool, true ) ) {
				return $next;
			}
		}
		return $pool[0];
	}

	/**
	 * Picks several presenters for one episode, the first one like pick(). The others only
	 * join on their days: an episode can do without them.
	 *
	 * @param array<int,int[]> $active  See pick().
	 * @param int[]            $chosen  See pick().
	 * @param string           $mode    See pick().
	 * @param int              $weekday See pick().
	 * @param int              $last    First presenter of the previous episode, 0 if none.
	 * @param int              $count   How many are wanted.
	 * @param int              $least   How many the episode cannot do without: these also come on their days off.
	 * @return int[] Ids, at most $count, fewer if there are not enough.
	 */
	public static function pick_several( array $active, array $chosen, string $mode, int $weekday, int $last, int $count, int $least = 1 ): array {
		$picked = array();
		$order  = $chosen ? $chosen : array_keys( $active );
		$next   = self::pick( $active, $chosen, $mode, $weekday, $last );
		while ( $next ) {
			$picked[] = $next;
			if ( count( $picked ) >= $count ) {
				break;
			}
			unset( $active[ $next ] );
			$today = array_filter( $active, static fn( array $days ): bool => ! $days || in_array( $weekday, $days, true ) );
			$next  = self::pick( $today || count( $picked ) >= $least ? $today : $active, $order, $mode, $weekday, $next );
		}
		return $picked;
	}
}
