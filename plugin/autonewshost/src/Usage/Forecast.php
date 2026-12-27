<?php
/**
 * What the next runs of a show are likely to cost.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Usage;

use Autonewshost\Approval\Policy;
use Autonewshost\Data\Schema;
use Autonewshost\Schedule\Plan;
use Autonewshost\Schedule\Schedules;

defined( 'ABSPATH' ) || exit;

// Own table: direct, uncached queries are intended; the name comes from Schema::table().
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Estimate from the schedule and from the average AI costs of past episodes. Speech and
 * video costs are only part of it where a renderer reports them.
 */
final class Forecast {

	/**
	 * Days the average looks back.
	 */
	private const HISTORY = 30 * 86400;

	/**
	 * The preview of one show.
	 *
	 * @param array<string,mixed> $show Result of Show\Template::get().
	 * @param int|null            $now  Unix time.
	 * @return array{runs_day:int,runs_month:int,next:int,average_micro:int|null,paused:bool,exceeds:bool}
	 *         runs_day: planned in the next 24 hours; runs_month: until the end of the month;
	 *         paused: a limit is reached now; exceeds: the runs of the next 24 hours are
	 *         likely to reach a limit.
	 */
	public static function of( array $show, ?int $now = null ): array {
		$now     = $now ?? time();
		$id      = (int) ( $show['id'] ?? 0 );
		$plan    = Schedules::get( (int) ( $show['schedule_id'] ?? 0 ) );
		$day     = array();
		$month   = array();
		$average = self::average( $id, $now );
		if ( $plan ) {
			$end   = Budget::local( $now )->modify( 'first day of next month' )->setTime( 0, 0 )->getTimestamp() - 1;
			$day   = Plan::slots( $plan, wp_timezone(), $now + 1, $now + 86400 );
			$month = Plan::slots( $plan, wp_timezone(), $now + 1, $end );
		}
		$paused  = ! Budget::check( $id, $now )->ok;
		$exceeds = false;
		if ( null !== $average && $day ) {
			$expected = count( $day ) * $average;
			$daily    = (int) round( (float) Policy::show( $id )['max_cost_usd'] * 1000000 );
			$exceeds  = Budget::spent( $id, Budget::day_start( $now ) ) + $expected > $daily;
			$monthly  = Budget::monthly( $id );
			if ( null !== $monthly ) {
				$exceeds = $exceeds || Budget::spent( $id, Budget::month_start( $now ) ) + $expected > (int) round( $monthly * 1000000 );
			}
		}
		return array(
			'runs_day'      => count( $day ),
			'runs_month'    => count( $month ),
			'next'          => $month ? (int) $month[0] : (int) ( $day[0] ?? 0 ),
			'average_micro' => $average,
			'paused'        => $paused,
			'exceeds'       => $exceeds,
		);
	}

	/**
	 * Average costs of one episode in the last 30 days, in millionths of a US dollar.
	 *
	 * @param int $show_id Show.
	 * @param int $now     Unix time.
	 * @return int|null Null without any episode with known costs.
	 */
	public static function average( int $show_id, int $now ): ?int {
		global $wpdb;
		$table = Schema::table( 'usage' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT episode_id) AS episodes, SUM(cost_micro) AS cost_micro FROM {$table}
				WHERE show_id = %d AND episode_id > 0 AND currency = %s AND created_at >= %d",
				$show_id,
				'USD',
				$now - self::HISTORY
			),
			ARRAY_A
		);
		$count = (int) ( $row['episodes'] ?? 0 );
		return $count ? (int) round( (int) $row['cost_micro'] / $count ) : null;
	}
}
