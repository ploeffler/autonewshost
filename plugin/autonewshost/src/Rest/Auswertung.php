<?php
/**
 * REST routes for the area "Auswertung": costs, episodes, operations and the evaluation of the sources.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsdesk\Sources\SourcePostType;
use Autonewshost\Newsdesk\Stats\Evaluation;
use Autonewshost\Newsdesk\Stats\Nightly;
use Autonewshost\Newsdesk\Stats\Report as Figures;
use Autonewshost\Newsdesk\Stats\Scope;
use Autonewshost\Newsdesk\Stats\SourceFigures;
use Autonewshost\Newsdesk\Stats\Views;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Stats\Csv;
use Autonewshost\Stats\Report as Episodes;
use Autonewshost\Stats\Scope as UsageScope;
use Autonewshost\Usage\Budget;
use Autonewshost\Usage\Forecast;
use Autonewshost\Usage\Report;

defined( 'ABSPATH' ) || exit;

/**
 * The sums come from the classes the admin pages use, so both show the same. Everybody gets the
 * numbers of their newsrooms; records without a newsroom are only for administrators, `site` says
 * that they are included. Amounts are in millionths of the currency. Figures by connection,
 * provider or model are not here but in the WordPress admin.
 *
 * The evaluations of the sources take `days` (7, 30 or 90, ending yesterday) and `newsroom`.
 */
final class Auswertung extends Controller {

	/**
	 * Periods of costs and episodes, today included: days, or 0 for the current month.
	 */
	private const PERIODS = array(
		'today' => 1,
		'7d'    => 7,
		'month' => 0,
		'30d'   => 30,
		'90d'   => 90,
		'365d'  => 365,
	);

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
			array( 'GET', '/auswertung/folgen/csv', Capabilities::VIEW_COSTS, 'episodes_csv' ),
			array( 'GET', '/auswertung/quellen', Capabilities::VIEW_COSTS, 'sources' ),
			array( 'GET', '/auswertung/quellen/csv', Capabilities::VIEW_COSTS, 'sources_csv' ),
			array( 'GET', '/auswertung/quellen/(?P<id>\d+)', Capabilities::VIEW_COSTS, 'source' ),
			array( 'GET', '/auswertung/eilmeldungen', Capabilities::VIEW_COSTS, 'breaking' ),
			array( 'GET', '/auswertung/bestaetigung', Capabilities::VIEW_COSTS, 'weak' ),
			array( 'GET', '/auswertung/abdeckung', Capabilities::VIEW_COSTS, 'coverage' ),
			array( 'GET', '/auswertung/verteilung', Capabilities::VIEW_COSTS, 'distribution' ),
			array( 'GET', '/auswertung/bewertungen', Capabilities::VIEW_COSTS, 'ratings' ),
			array( 'GET', '/auswertung/bilder', Capabilities::VIEW_COSTS, 'pictures' ),
			array( 'GET', '/auswertung/zuverlaessigkeit', Capabilities::VIEW_COSTS, 'reliability' ),
			array( 'POST', '/auswertung/berechnen', Capabilities::VIEW_COSTS, 'calculate' ),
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
		$shows    = UsageScope::shows( $actor );
		$newsroom = (int) self::filter( $request, 'newsroom' );
		if ( ! $newsroom ) {
			return array( $shows, UsageScope::ids( $actor ) );
		}
		if ( ! isset( self::newsrooms( $actor, Capabilities::VIEW_COSTS )[ $newsroom ] ) ) {
			return self::forbidden();
		}
		$shows = array_filter( $shows, static fn( array $show ): bool => (int) $show['newsroom_id'] === $newsroom );
		return array( $shows, array_keys( $shows ) );
	}

	/**
	 * The period of the request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $usual   Period without a choice.
	 * @return array{0:string,1:int} Key and start.
	 */
	private static function period( \WP_REST_Request $request, string $usual ): array {
		$period = self::filter( $request, 'period' );
		$period = isset( self::PERIODS[ $period ] ) ? $period : $usual;
		$days   = self::PERIODS[ $period ];
		return array( $period, $days ? Budget::day_start( time() - ( $days - 1 ) * DAY_IN_SECONDS ) : Budget::month_start() );
	}

	/**
	 * Costs by show, episode and purpose. `period`: a key of PERIODS.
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
		list( $shows, $ids )    = $scope;
		list( $period, $since ) = self::period( $request, 'month' );

		// What belongs to a newsroom but to no show, such as the writing help.
		$newsrooms = array_keys( self::newsrooms( $actor, Capabilities::VIEW_COSTS ) );
		$chosen    = (int) self::filter( $request, 'newsroom' );
		$newsrooms = $chosen ? array_intersect( $newsrooms, array( $chosen ) ) : $newsrooms;
		$by_show   = Report::usage( 'show_id', $since, $ids, $newsrooms );
		$total     = array();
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
			'by_episode' => Report::usage( 'episode_id', $since, $ids, $newsrooms ),
			'by_purpose' => Report::usage( 'purpose', $since, $ids, $newsrooms ),
			'forecast'   => $forecast,
			'site'       => null === $ids,
			'timezone'   => wp_timezone_string(),
			'shows'      => (object) array_map( static fn( array $show ): string => (string) $show['title'], $shows ),
		);
	}

	/**
	 * Episodes with views, costs and failures. `period`: a key of PERIODS.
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
		list( $shows, $ids )    = $scope;
		list( $period, $since ) = self::period( $request, '30d' );
		$rows                   = Episodes::episodes( $since, $ids );
		$by_show                = array();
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
				'timezone' => wp_timezone_string(),
				'by_show'  => $by_show,
				'episodes' => $response->get_data(),
			)
		);
		return $response;
	}

	/**
	 * The file with all episodes of episodes(), at most Episodes::LIMIT.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{name:string,csv:string}|\WP_Error
	 */
	public static function episodes_csv( Actor $actor, \WP_REST_Request $request ) {
		$scope = self::scope( $actor, $request );
		if ( is_wp_error( $scope ) ) {
			return $scope;
		}
		list( $shows, $ids )    = $scope;
		list( $period, $since ) = self::period( $request, '30d' );
		$titles                 = array_map( static fn( array $show ): string => (string) $show['title'], $shows );
		return self::file( 'episodes-' . $period, Csv::build( Episodes::episodes( $since, $ids ), $titles ) );
	}

	/**
	 * A file for the browser to save.
	 *
	 * @param string $name Name without date and ending.
	 * @param string $csv  Content.
	 * @return array{name:string,csv:string}
	 */
	private static function file( string $name, string $csv ): array {
		return array(
			'name' => 'autonewshost-' . $name . '-' . wp_date( 'Y-m-d' ) . '.csv',
			'csv'  => $csv,
		);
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
	 * Newsrooms the evaluations of the sources cover.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request with an optional filter `newsroom`.
	 * @return int[]|\WP_Error|null Null for the whole website.
	 */
	private static function rooms( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		if ( $error ) {
			return $error;
		}
		$rooms  = self::newsrooms( $actor, Capabilities::VIEW_COSTS );
		$chosen = (int) self::filter( $request, 'newsroom' );
		if ( $chosen ) {
			return isset( $rooms[ $chosen ] ) ? array( $chosen ) : self::forbidden();
		}
		return user_can( $actor->user_id, 'manage_options' ) ? null : array_keys( $rooms );
	}

	/**
	 * Period of the evaluations.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private static function days( \WP_REST_Request $request ): int {
		return Evaluation::period( (int) self::filter( $request, 'days' ), time() )[2];
	}

	/**
	 * Answers with an evaluation of Views and the period it covers.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @param callable         $view    Takes days and newsrooms, returns the data.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function view( Actor $actor, \WP_REST_Request $request, callable $view ) {
		$rooms = self::rooms( $actor, $request );
		if ( is_wp_error( $rooms ) ) {
			return $rooms;
		}
		list( $from, $to, $days ) = Evaluation::period( self::days( $request ), time() );
		return array(
			'days'     => $days,
			'from'     => $from,
			'to'       => $to,
			'site'     => null === $rooms,
			'timezone' => wp_timezone_string(),
		) + $view( $days, $rooms );
	}

	/**
	 * Like view(), with one page of the list `events`. The sums count all events, the list leaves
	 * out sections the actor may not see.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @param callable         $view    Takes days and newsrooms, returns the data.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function events( Actor $actor, \WP_REST_Request $request, callable $view ) {
		$data = self::view( $actor, $request, $view );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$response = self::slice( $request, Scope::readable( $actor, $data['events'] ) );
		$response->set_data( array( 'events' => $response->get_data() ) + $data );
		return $response;
	}

	/**
	 * Breaking news and how many of them the check did not confirm.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function breaking( Actor $actor, \WP_REST_Request $request ) {
		return self::events( $actor, $request, array( Views::class, 'breaking' ) );
	}

	/**
	 * Events that rest on one source or on teasers.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function weak( Actor $actor, \WP_REST_Request $request ) {
		return self::events( $actor, $request, array( Views::class, 'weak' ) );
	}

	/**
	 * Reports per section and source.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function coverage( Actor $actor, \WP_REST_Request $request ) {
		return self::view( $actor, $request, array( Views::class, 'coverage' ) );
	}

	/**
	 * Reports by an attribute of the sources. `by`: country, owner, financing or genre.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function distribution( Actor $actor, \WP_REST_Request $request ) {
		$by = self::filter( $request, 'by' );
		return self::view( $actor, $request, static fn( int $days, ?array $rooms ): array => Views::distribution( $days, $rooms, $by ) );
	}

	/**
	 * Ratings per week and section.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function ratings( Actor $actor, \WP_REST_Request $request ) {
		return self::view( $actor, $request, array( Views::class, 'ratings' ) );
	}

	/**
	 * Where the images of the posts come from.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function pictures( Actor $actor, \WP_REST_Request $request ) {
		return self::view( $actor, $request, array( Views::class, 'pictures' ) );
	}

	/**
	 * Reliability of the sources in the test set. Has no period.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function reliability( Actor $actor, \WP_REST_Request $request ) {
		return self::view( $actor, $request, static fn( int $days, ?array $rooms ): array => Views::reliability( $rooms ) );
	}

	/**
	 * Table of the sources with the filters of a request: section, folder (id), language, country,
	 * genre; `sort` (column) and `order` (asc or desc).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param int[]|null       $rooms   Newsroom ids.
	 * @param bool             $domains One row per domain.
	 * @return array<string,mixed> See SourceFigures::table().
	 */
	private static function table( \WP_REST_Request $request, ?array $rooms, bool $domains = false ): array {
		$sort = self::filter( $request, 'sort' );
		$desc = 'desc' === self::filter( $request, 'order' );
		return SourceFigures::table(
			self::days( $request ),
			array(
				'ressort'  => self::filter( $request, 'section' ),
				'folder'   => self::filter( $request, 'folder' ),
				'language' => self::filter( $request, 'language' ),
				'country'  => self::filter( $request, 'country' ),
				'genre'    => self::filter( $request, 'genre' ),
			),
			'' === $sort ? 'name' : $sort,
			$desc,
			Scope::sources( $rooms ),
			$domains
		);
	}

	/**
	 * Quality of the sources, filtered and sorted as in table(). With `group=domain` the sources of
	 * a domain are one row, their own rows are in its `sources`. `options` holds the values of the
	 * filters, `genres` the names of the types and `folders` those of the folders.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error Page of sources.
	 */
	public static function sources( Actor $actor, \WP_REST_Request $request ) {
		$domains = 'domain' === self::filter( $request, 'group' );
		$data    = self::view( $actor, $request, static fn( int $days, ?array $rooms ): array => self::table( $request, $rooms, $domains ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$response = self::slice( $request, $data['rows'] );
		unset( $data['rows'] );
		$data['folders'] = (object) $data['folders'];
		$response->set_data(
			$data + array(
				'genres'    => SourcePostType::genre_options(),
				'counted'   => (string) ( ( (array) get_option( Nightly::STATE, array() ) )['last'] ?? '' ),
				'generated' => Evaluation::generated( $data['days'] ),
				'calculate' => user_can( $actor->user_id, 'manage_options' ),
				'sources'   => $response->get_data(),
			)
		);
		return $response;
	}

	/**
	 * The file with all rows of sources(), always one per source.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{name:string,csv:string}|\WP_Error
	 */
	public static function sources_csv( Actor $actor, \WP_REST_Request $request ) {
		$rooms = self::rooms( $actor, $request );
		// The byte order mark tells spreadsheets that the file is UTF-8.
		return is_wp_error( $rooms ) ? $rooms : self::file( 'sources-' . self::days( $request ) . 'd', "\xEF\xBB\xBF" . Figures::csv( self::table( $request, $rooms )['rows'] ) );
	}

	/**
	 * Everything about one source. Sources of newsrooms the actor does not belong to are not named.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function source( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		if ( $error ) {
			return $error;
		}
		$id    = self::id( $request );
		$admin = user_can( $actor->user_id, 'manage_options' );
		$rooms = self::newsrooms( $actor, Capabilities::VIEW_COSTS );
		$post  = SourcePostType::NAME === get_post_type( $id );
		if ( ! $admin && ! isset( $rooms[ Feeds::newsroom_of( $id ) ] ) ) {
			return $post ? self::forbidden() : self::missing();
		}
		$data = SourceFigures::detail( $id, self::days( $request ), Scope::sources( $admin ? null : array_keys( $rooms ) ) );
		// The counters of a deleted source stay.
		if ( ! $post && ! $data['figures'] ) {
			return self::missing();
		}
		$data['firsts'] = SourceFigures::firsts( Scope::readable( $actor, $data['firsts'], 'event_id' ) );
		return array(
			'id'       => $id,
			'name'     => $data['figures']['name'] ?? get_post_field( 'post_title', $id, 'raw' ),
			'timezone' => wp_timezone_string(),
		) + $data;
	}

	/**
	 * Counts the open days now instead of at night. It concerns the whole website.
	 *
	 * @param Actor $actor Who asks.
	 * @return array{generated:int}|\WP_Error
	 */
	public static function calculate( Actor $actor ) {
		if ( ! user_can( $actor->user_id, 'manage_options' ) ) {
			return self::forbidden();
		}
		$error = self::newsdesk_error();
		if ( $error ) {
			return $error;
		}
		Evaluation::calculate_now();
		return array( 'generated' => Evaluation::generated( Evaluation::DEFAULT_DAYS ) );
	}
}
