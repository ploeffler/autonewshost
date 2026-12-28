<?php
/**
 * REST routes for the area "Auswertung": costs, episodes, operations and source quality.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\CostsPages;
use Autonewshost\Admin\StatsModule;
use Autonewshost\Admin\StatsPages;
use Autonewshost\Newsdesk\Admin\StatsPage;
use Autonewshost\Newsdesk\Connections\CallerUsage;
use Autonewshost\Newsdesk\Connections\Usage;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsdesk\Stats\Evaluation;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Stats\Report as Episodes;
use Autonewshost\Usage\Forecast;
use Autonewshost\Usage\Report;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only. The sums come from the classes the admin pages use, so both show the same.
 * Everybody gets the numbers of their newsrooms; records without a newsroom are only for
 * administrators. Amounts are in millionths of the currency.
 */
final class Auswertung extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		return array(
			array( 'GET', '/auswertung/kosten', Capabilities::VIEW_COSTS, 'costs' ),
			array( 'GET', '/auswertung/folgen', Capabilities::VIEW_COSTS, 'episodes' ),
			array( 'GET', '/auswertung/betrieb', Capabilities::VIEW_COSTS, 'operations' ),
			array( 'GET', '/auswertung/abrufe', Capabilities::VIEW_COSTS, 'calls' ),
			array( 'GET', '/auswertung/quellen', Capabilities::VIEW_COSTS, 'sources' ),
		);
	}

	/**
	 * Titles and ids of the shows an actor gets numbers of.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request with an optional filter `newsroom`.
	 * @return array{0:array<int,array<string,mixed>>,1:int[]|null}|\WP_Error Shows by id, and ids or null for everything.
	 */
	private static function scope( Actor $actor, \WP_REST_Request $request ) {
		$shows    = CostsPages::shows( $actor );
		$newsroom = (int) self::filter( $request, 'newsroom' );
		if ( ! $newsroom ) {
			return array( $shows, StatsModule::scope( $actor )[1] );
		}
		if ( ! isset( self::newsrooms( $actor, Capabilities::VIEW_COSTS )[ $newsroom ] ) ) {
			return self::forbidden();
		}
		$shows = array_filter( $shows, static fn( array $show ): bool => (int) $show['newsroom_id'] === $newsroom );
		return array( $shows, array_keys( $shows ) );
	}

	/**
	 * A period of the request.
	 *
	 * @param \WP_REST_Request     $request Request.
	 * @param array<string,string> $periods Known periods.
	 * @param string               $usual   Period without a choice.
	 */
	private static function period( \WP_REST_Request $request, array $periods, string $usual ): string {
		$period = self::filter( $request, 'period' );
		return isset( $periods[ $period ] ) ? $period : $usual;
	}

	/**
	 * Costs by show, episode and purpose. `period`: today, month or 30d.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function costs( Actor $actor, \WP_REST_Request $request ) {
		$scope = self::scope( $actor, $request );
		if ( is_wp_error( $scope ) ) {
			return $scope;
		}
		list( $shows, $ids ) = $scope;
		$period              = self::period( $request, CostsPages::periods(), 'month' );
		$since               = CostsPages::since( $period );
		$by_show             = Report::usage( 'show_id', $since, $ids );
		$total               = array();
		foreach ( $by_show as $row ) {
			$sum = $total[ $row['currency'] ] ?? array(
				'currency'   => $row['currency'],
				'calls'      => 0,
				'cost_micro' => 0,
			);

			$sum['calls']             += $row['calls'];
			$sum['cost_micro']        += $row['cost_micro'];
			$total[ $row['currency'] ] = $sum;
		}
		$forecast = array();
		foreach ( $shows as $id => $show ) {
			if ( $show['active'] ) {
				$forecast[] = array( 'show_id' => $id ) + Forecast::of( $show );
			}
		}
		return array(
			'period'     => $period,
			'since'      => $since,
			'total'      => array_values( $total ),
			'by_show'    => $by_show,
			'by_episode' => Report::usage( 'episode_id', $since, $ids ),
			'by_purpose' => Report::usage( 'purpose', $since, $ids ),
			'forecast'   => $forecast,
			'shows'      => (object) array_map( static fn( array $show ): string => (string) $show['title'], $shows ),
		);
	}

	/**
	 * Episodes with views, costs and failures. `period`: 30d, month or 365d.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error Page of episodes with the sums per show.
	 */
	public static function episodes( Actor $actor, \WP_REST_Request $request ) {
		$scope = self::scope( $actor, $request );
		if ( is_wp_error( $scope ) ) {
			return $scope;
		}
		list( $shows, $ids ) = $scope;
		$period              = self::period( $request, StatsPages::periods(), StatsPages::DEFAULT_PERIOD );
		$rows                = Episodes::episodes( StatsPages::since( $period ), $ids );
		$by_show             = array();
		foreach ( Episodes::by_show( $rows ) as $id => $sums ) {
			$by_show[] = array(
				'show_id' => $id,
				'show'    => (string) ( $shows[ $id ]['title'] ?? '' ),
			) + $sums;
		}
		$response = self::slice( $request, $rows );
		$response->set_data(
			array(
				'period'   => $period,
				'by_show'  => $by_show,
				'episodes' => $response->get_data(),
			)
		);
		return $response;
	}

	/**
	 * Jobs per status and the newest problems.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function operations( Actor $actor, \WP_REST_Request $request ) {
		$scope = self::scope( $actor, $request );
		return is_wp_error( $scope ) ? $scope : array(
			'jobs'     => Report::job_counts( $scope[1] ),
			'problems' => Report::problems( $scope[1], self::paging( $request )[0] ),
		);
	}

	/**
	 * AI calls by connection and by caller over `days` (1, 7 or 30). They belong to no newsroom.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function calls( Actor $actor, \WP_REST_Request $request ) {
		if ( ! user_can( $actor->user_id, 'manage_options' ) ) {
			return self::forbidden();
		}
		$days = (int) self::filter( $request, 'days' );
		$days = in_array( $days, array( 1, 7, 30 ), true ) ? $days : 30;
		return array(
			'days'        => $days,
			'connections' => (object) Usage::totals( $days ),
			'callers'     => (object) CallerUsage::totals( $days ),
		);
	}

	/**
	 * Quality of the sources. `days`: 7, 30 or 90; filters section, folder (slug), language, country,
	 * newsroom; `sort` (column) and `order` (asc or desc).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function sources( Actor $actor, \WP_REST_Request $request ) {
		$error    = self::newsdesk_error();
		$rooms    = self::newsrooms( $actor, Capabilities::VIEW_COSTS );
		$newsroom = (int) self::filter( $request, 'newsroom' );
		if ( $error ) {
			return $error;
		}
		if ( $newsroom && ! isset( $rooms[ $newsroom ] ) ) {
			return self::forbidden();
		}
		$days = (int) self::filter( $request, 'days' );
		$days = in_array( $days, Evaluation::PERIODS, true ) ? $days : Evaluation::DEFAULT_DAYS;
		$sort = self::filter( $request, 'sort' );
		$desc = 'desc' === self::filter( $request, 'order' );
		$rows = StatsPage::rows(
			$days,
			array(
				'ressort'  => self::filter( $request, 'section' ),
				'folder'   => self::filter( $request, 'folder' ),
				'language' => self::filter( $request, 'language' ),
				'country'  => self::filter( $request, 'country' ),
			),
			'' === $sort ? 'name' : $sort,
			$desc
		);
		if ( $newsroom || ! user_can( $actor->user_id, 'manage_options' ) ) {
			$own  = array_flip( array_merge( array(), ...array_map( array( Feeds::class, 'sources_of' ), $newsroom ? array( $newsroom ) : array_keys( $rooms ) ) ) );
			$rows = array_filter( $rows, static fn( array $row ): bool => isset( $own[ $row['source_id'] ] ) );
		}
		return self::slice( $request, $rows );
	}
}
