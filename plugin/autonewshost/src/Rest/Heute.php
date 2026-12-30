<?php
/**
 * REST route for the area "Heute": what runs, what waits and what went wrong.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Status;
use Autonewshost\Approval\Store;
use Autonewshost\Coverage\Summary;
use Autonewshost\Data\Jobs;
use Autonewshost\Newsdesk\Publish\Stories;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Redaktion\Setup;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Schedule\Health;
use Autonewshost\Schedule\Plan;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Staff\Presenters;
use Autonewshost\Startbild\Production as StartPictures;
use Autonewshost\Usage\Report;

defined( 'ABSPATH' ) || exit;

/**
 * An overview; the lists with paging are in the other areas.
 */
final class Heute extends Controller {

	/**
	 * Most rows of each list.
	 */
	private const ROWS = 10;

	/**
	 * Seconds a skipped episode is shown, and how many of them are looked through.
	 */
	private const SKIPPED_FOR  = 2 * DAY_IN_SECONDS;
	private const SKIPPED_READ = 100;

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		return array(
			array( 'GET', '/heute', Capabilities::VIEW, 'index' ),
		);
	}

	/**
	 * Overview of the newsrooms the actor sees. Filter: newsroom. `stories` is null while the
	 * newsdesk rests, `problems` and `tick` without the right to see the log, `setup` (steps that are
	 * still open) for everybody but administrators and once the setup is over.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function index( Actor $actor, \WP_REST_Request $request ) {
		$chosen    = (int) self::filter( $request, 'newsroom' );
		$newsrooms = Meldungen::scope( $actor, $chosen );
		if ( is_wp_error( $newsrooms ) ) {
			return $newsrooms;
		}
		$shows   = self::in_newsroom( self::shows( $actor ), $chosen );
		$logged  = self::in_newsroom( self::shows( $actor, Capabilities::VIEW_LOG ), $chosen );
		$waiting = Store::find( array_keys( $shows ), array( Status::DRAFT, Status::PENDING ), self::ROWS );
		$running = Store::find( array_keys( $shows ), array( Status::PLANNED ), self::ROWS );
		return array(
			'now'      => time(),
			'timezone' => wp_timezone_string(),
			'stories'  => self::newsdesk_error() ? null : array(
				'waiting'  => self::stories( $actor, $newsrooms, array( 'post' => 'pending' ) ),
				'breaking' => self::stories( $actor, $newsrooms, array( 'breaking' => true ) ),
			),
			'episodes' => array(
				'waiting' => self::episodes( $waiting, $shows ),
				'running' => self::episodes( $running, $shows ),
				'skipped' => self::skipped( $shows ),
			),
			'jobs'     => Report::job_counts( array_keys( $shows ) ),
			'next'     => self::upcoming( $shows ),
			'problems' => $logged ? self::problems( $actor, $logged ) : null,
			'tick'     => $logged ? Health::status() : null,
			'setup'    => Setup::remaining(),
		);
	}

	/**
	 * Failed jobs and jobs that wait for a reason, with the title of their show. Jobs that wait
	 * for people or voices say how many (`needs`), those that wait for start pictures say which
	 * (`start`) and what this person can do about it.
	 *
	 * @param Actor                          $actor Who asks.
	 * @param array<int,array<string,mixed>> $shows Templates by id.
	 * @return array<int,array<string,mixed>>
	 */
	private static function problems( Actor $actor, array $shows ): array {
		return array_map(
			static function ( array $job ) use ( $actor, $shows ): array {
				$show = $shows[ $job['show_id'] ] ?? array();
				$job += array( 'show' => (string) ( $show['title'] ?? '' ) );
				if ( $show && str_starts_with( $job['error'], StartPictures::WAITS ) && Jobs::QUEUED === $job['status'] ) {
					return $job + array(
						'start' => StartPictures::describe( $job['episode_id'], $job['show_id'] ),
						'can'   => self::can(
							$actor,
							(int) $show['newsroom_id'],
							array(
								'pictures' => Capabilities::MANAGE_SHOWS,
								'portrait' => Capabilities::APPROVE_EPISODES,
							)
						),
					);
				}
				return str_starts_with( $job['error'], 'missing: ' )
					? $job + array( 'needs' => Presenters::needed( $show, Episode::load( $job['episode_id'] )?->script ) )
					: $job;
			},
			Report::problems( array_keys( $shows ), self::ROWS )
		);
	}

	/**
	 * Shows of one newsroom.
	 *
	 * @param array<int,array<string,mixed>> $shows    Templates by id.
	 * @param int                            $newsroom Newsroom id, 0 for all.
	 * @return array<int,array<string,mixed>>
	 */
	private static function in_newsroom( array $shows, int $newsroom ): array {
		return $newsroom ? array_filter( $shows, static fn( array $show ): bool => (int) $show['newsroom_id'] === $newsroom ) : $shows;
	}

	/**
	 * Newest stories and their number.
	 *
	 * @param Actor               $actor     Who asks.
	 * @param int[]|null          $newsrooms Newsroom ids, null for all.
	 * @param array<string,mixed> $filters   Filters of Stories::find().
	 * @return array{total:int,items:array<int,array<string,mixed>>}
	 */
	private static function stories( Actor $actor, ?array $newsrooms, array $filters ): array {
		$found = Stories::find( $actor, $newsrooms, $filters, self::ROWS, 0 );
		return array(
			'total' => $found['total'],
			'items' => Meldungen::summaries( $found['events'] ),
		);
	}

	/**
	 * Episodes and their number.
	 *
	 * @param array{ids:int[],total:int}     $found Result of Store::find().
	 * @param array<int,array<string,mixed>> $shows Templates by id.
	 * @return array{total:int,items:array<int,array<string,mixed>>}
	 */
	private static function episodes( array $found, array $shows ): array {
		return array(
			'total' => $found['total'],
			'items' => SendungenFolgen::summaries( $found['ids'], $shows ),
		);
	}

	/**
	 * Last skipped episode of each show in the past two days, with the reason (`why`).
	 *
	 * @param array<int,array<string,mixed>> $shows Templates by id.
	 * @return array<int,array<string,mixed>>
	 */
	private static function skipped( array $shows ): array {
		$list  = array();
		$found = Store::find( array_keys( $shows ), array( Status::SKIPPED ), self::SKIPPED_READ );
		foreach ( SendungenFolgen::summaries( $found['ids'], $shows ) as $episode ) {
			$id = $episode['show_id'];
			if ( ! isset( $list[ $id ] ) && count( $list ) < self::ROWS && max( $episode['planned_at'], $episode['created_at'] ) > time() - self::SKIPPED_FOR ) {
				$list[ $id ] = $episode + array( 'why' => Summary::of_skipped( $episode['id'], $shows[ $id ] ) );
			}
		}
		return array_values( $list );
	}

	/**
	 * Shows with episodes planned for the next 24 hours, earliest first: the next time and the number.
	 *
	 * @param array<int,array<string,mixed>> $shows Templates by id.
	 * @return array<int,array{show_id:int,show:string,at:int,runs:int}>
	 */
	private static function upcoming( array $shows ): array {
		$slots = array();
		foreach ( $shows as $id => $show ) {
			$plan  = $show['active'] ? Schedules::get( (int) $show['schedule_id'] ) : array();
			$times = $plan ? Plan::slots( $plan, wp_timezone(), time() + 1, time() + DAY_IN_SECONDS ) : array();
			if ( $times ) {
				$slots[] = array(
					'show_id' => $id,
					'show'    => (string) $show['title'],
					'at'      => (int) min( $times ),
					'runs'    => count( $times ),
				);
			}
		}
		usort( $slots, static fn( array $a, array $b ): int => $a['at'] <=> $b['at'] );
		return array_slice( $slots, 0, self::ROWS );
	}
}
