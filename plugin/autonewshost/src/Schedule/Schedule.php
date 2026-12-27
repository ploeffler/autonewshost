<?php
/**
 * The tick: turns due times and breaking news into jobs.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Schedule;

use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Show\Formats;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Only creates jobs of type self::JOB; the work itself happens elsewhere.
 *
 * Job payload: `show_id`, `trigger` ("schedule" or "breaking"), `planned_at` (scheduled
 * jobs, which also carry an episode id) or `event_id` (breaking jobs, episode id 0).
 *
 * All state is in the database: unique keys make repeated and parallel calls harmless.
 */
final class Schedule {

	public const JOB = 'episode';

	/**
	 * How far back a missed time is still made up, in seconds.
	 */
	private const CATCH_UP_WINDOW = 86400;

	/**
	 * Creates the jobs that are due and missing.
	 *
	 * @param string           $via    Trigger that called: hint, cron, cli or rest.
	 * @param int|null         $now    Unix time, the current time by default.
	 * @param EventSource|null $source Events for missed breaking news, the plugin's source by default.
	 * @param float            $budget Seconds after which the rest is left to the next tick.
	 * @return array{jobs:int[],complete:bool} Ids of all due jobs, new or existing.
	 */
	public static function tick( string $via = 'cron', ?int $now = null, ?EventSource $source = null, float $budget = 5.0 ): array {
		$now      = $now ?? time();
		$deadline = microtime( true ) + $budget;
		$result   = array(
			'jobs'     => array(),
			'complete' => true,
		);
		if ( (int) get_option( Schema::OPTION, 0 ) < 1 ) {
			$result['complete'] = false;
			return $result;
		}
		/**
		 * Filters how many missed episodes per show are made up, newest first.
		 *
		 * @param int $limit Default 1.
		 */
		$limit    = max( 1, (int) apply_filters( 'anh_tick_catch_up', 1 ) );
		$breaking = array();
		foreach ( self::shows() as $show ) {
			if ( microtime( true ) >= $deadline ) {
				$result['complete'] = false;
				break;
			}
			if ( self::is_breaking( $show ) ) {
				$breaking[] = $show;
			}
			$plan = Schedules::get( (int) $show['schedule_id'] );
			if ( ! $plan ) {
				continue;
			}
			$from  = max( $now - self::CATCH_UP_WINDOW, $plan['active_from'], self::created_at( $show ) );
			$slots = Plan::slots( $plan, wp_timezone(), $from, $now );
			foreach ( array_slice( $slots, -$limit ) as $slot ) {
				$job = self::scheduled_job( $show, $slot );
				if ( $job ) {
					$result['jobs'][] = $job;
				}
			}
		}
		if ( $result['complete'] && $breaking ) {
			$result['jobs'] = array_merge( $result['jobs'], self::missed_breaking( $breaking, $now, $source ) );
		}
		Health::record( $via, $now );
		/**
		 * Fires after a tick, e.g. to start waiting jobs.
		 *
		 * @param array  $result Ids of due jobs and whether all shows were looked at.
		 * @param string $via    Trigger.
		 */
		do_action( 'anh_ticked', $result, $via );
		return $result;
	}

	/**
	 * Creates the jobs of all breaking news shows for one event.
	 *
	 * @param int $event_id Event id.
	 * @return int[] Job ids.
	 */
	public static function breaking( int $event_id ): array {
		if ( $event_id < 1 || (int) get_option( Schema::OPTION, 0 ) < 1 ) {
			return array();
		}
		$jobs = array();
		foreach ( self::shows() as $show ) {
			if ( self::is_breaking( $show ) ) {
				$jobs[] = self::breaking_job( $show, $event_id );
			}
		}
		return array_values( array_filter( $jobs ) );
	}

	/**
	 * Breaking news whose action did not arrive.
	 *
	 * @param array<int,array<string,mixed>> $shows  Breaking news shows.
	 * @param int                            $now    Unix time.
	 * @param EventSource|null               $source Events.
	 * @return int[] Job ids.
	 */
	private static function missed_breaking( array $shows, int $now, ?EventSource $source ): array {
		$source = $source ?? Provider::get();
		if ( ! $source ) {
			return array();
		}
		$jobs   = array();
		$events = $source->events_since( $now - self::CATCH_UP_WINDOW, array( 'breaking' => true ) );
		foreach ( $events as $event ) {
			foreach ( $shows as $show ) {
				// A new show does not report older news.
				if ( $event->breaking_at >= self::created_at( $show ) ) {
					$jobs[] = self::breaking_job( $show, $event->id );
				}
			}
		}
		return array_values( array_filter( $jobs ) );
	}

	/**
	 * Episode and job of one planned time.
	 *
	 * @param array<string,mixed> $show Template.
	 * @param int                 $slot Unix time.
	 * @return int Job id, 0 if nothing is to do.
	 */
	private static function scheduled_job( array $show, int $slot ): int {
		$episode_id = Episodes::create( (int) $show['id'], $slot );
		$episode    = $episode_id ? Episodes::get( $episode_id ) : null;
		// An episode that has moved on needs no job, even after old jobs were cleaned up.
		if ( ! $episode || Episodes::PLANNED !== $episode['status'] || '' !== $episode['script_hash'] ) {
			return 0;
		}
		return Jobs::enqueue(
			self::JOB,
			array(
				'show_id'    => (int) $show['id'],
				'trigger'    => 'schedule',
				'planned_at' => $slot,
			),
			array(
				'episode_id' => $episode_id,
				'dedupe_key' => 'episode:' . $show['id'] . ':' . $slot,
			)
		);
	}

	/**
	 * Job of one breaking news event.
	 *
	 * @param array<string,mixed> $show     Template.
	 * @param int                 $event_id Event id.
	 */
	private static function breaking_job( array $show, int $event_id ): int {
		return Jobs::enqueue(
			self::JOB,
			array(
				'show_id'  => (int) $show['id'],
				'trigger'  => 'breaking',
				'event_id' => $event_id,
			),
			array( 'dedupe_key' => 'breaking:' . $show['id'] . ':' . $event_id )
		);
	}

	/**
	 * All published shows.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function shows(): array {
		$ids = get_posts(
			array(
				'post_type'        => PostType::NAME,
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		return array_values( array_filter( array_map( array( Template::class, 'get' ), array_map( 'intval', $ids ) ) ) );
	}

	/**
	 * Whether a show reports breaking news. A disabled schedule pauses it.
	 *
	 * @param array<string,mixed> $show Template.
	 */
	private static function is_breaking( array $show ): bool {
		$formats = Formats::load();
		if ( 'breaking' !== ( $formats[ $show['format'] ]['kind'] ?? '' ) ) {
			return false;
		}
		$plan = Schedules::get( (int) $show['schedule_id'] );
		return ! $plan || $plan['enabled'];
	}

	/**
	 * When a show was created.
	 *
	 * @param array<string,mixed> $show Template.
	 */
	private static function created_at( array $show ): int {
		return (int) get_post_time( 'U', true, (int) $show['id'] );
	}
}
