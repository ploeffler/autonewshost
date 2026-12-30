<?php
/**
 * REST routes of the setup: what is done, and the few steps no other route has.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Redaktion;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Approval\Store;
use Autonewshost\Coverage\Archive;
use Autonewshost\Coverage\Summary;
use Autonewshost\I18n\Voices;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Newsdesk\Run\RunLog;
use Autonewshost\Newsdesk\Run\Runner;
use Autonewshost\Newsdesk\Run\Triggers;
use Autonewshost\Newsdesk\Sources\Catalog;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Rest\Controller;
use Autonewshost\Rest\SendungenFolgen;
use Autonewshost\Selection\Selection;
use Autonewshost\Selection\Selector;
use Autonewshost\Show\Template;
use Autonewshost\Source\Provider;
use Autonewshost\Usage\Report;

defined( 'ABSPATH' ) || exit;

/**
 * Sources, presenters, shows and episodes are written through the routes of their own areas,
 * connections in wp-admin. Nothing here calls an AI or returns credentials.
 */
final class SetupRest {

	/**
	 * Path, method, callback.
	 */
	public const ROUTES = array(
		array( '/einrichtung', 'GET', 'show' ),
		array( '/einrichtung/video', 'GET', 'video' ),
		array( '/einrichtung/ki', 'POST', 'open_provider' ),
		array( '/einrichtung/land', 'POST', 'country' ),
		array( '/einrichtung/stil', 'POST', 'style' ),
		array( '/einrichtung/lauf', 'POST', 'run' ),
		array( '/einrichtung/ende', 'POST', 'close' ),
	);

	/**
	 * Registers the routes.
	 */
	public static function register_routes(): void {
		foreach ( self::ROUTES as list( $path, $method, $callback ) ) {
			register_rest_route(
				Controller::BASE,
				$path,
				array(
					'methods'             => $method,
					'permission_callback' => array( self::class, 'allowed' ),
					'callback'            => static function ( \WP_REST_Request $request ) use ( $callback ) {
						if ( Newsdesk::running() ) {
							return self::$callback( $request );
						}
						return 'show' === $callback ? array( 'takeover' => Setup::takeover_url() ) : self::resting();
					},
				)
			);
		}
	}

	/**
	 * Administrators only, as for the connections the setup leads to.
	 */
	public static function allowed(): bool {
		return current_user_can( Setup::CAPABILITY );
	}

	/**
	 * State of every step. Query: `newsroom`, and `show` for the progress of its first episode;
	 * without it the newest active show counts for `show` and `episode`. While the newsdesk rests,
	 * the answer has only `takeover`, the address where the data of Cross-Source Fact Check is taken over.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function show( \WP_REST_Request $request ) {
		$newsroom = Repository::find( absint( $request->get_param( 'newsroom' ) ) );
		if ( ! $newsroom ) {
			return self::missing();
		}
		$chosen = absint( $request->get_param( 'show' ) );
		$shows  = array_filter( Repository::shows( $newsroom->id ), static fn( int $id ): bool => 'publish' === get_post_status( $id ) );
		if ( $chosen && ! in_array( $chosen, $shows, true ) ) {
			return self::missing();
		}
		$show = $shows ? Template::get( $chosen ? $chosen : max( $shows ) ) : array();
		return array(
			'connection'  => self::connection() + array( 'url' => Setup::manages_connections() ? Setup::connections_url() : '' ),
			'providers'   => ProviderCards::all( Setup::manages_connections() ),
			'preparation' => array(
				'texts'  => Preparation::texts(),
				'groups' => Preparation::groups( $newsroom, Setup::manages_connections() ),
			),
			'newsroom'    => SetupSteps::newsroom( $newsroom ),
			'website'     => SetupSteps::website( $newsroom->id ),
			'style'       => SetupSteps::style(),
			'sources'     => self::active_sources( $newsroom->id ),
			'presenter'   => array() !== array_filter( Repository::staff( $newsroom->id, Roles::PRESENTER ), array( SetupSteps::class, 'own' ) ),
			'fal'         => SetupSteps::has_fal(),
			'choices'     => array(
				'voices'   => Voices::all(),
				'language' => $newsroom->language,
				'formats'  => SetupSteps::formats( $newsroom ),
				'cast'     => SetupSteps::presenters( $newsroom->id ),
				'sources'  => SetupSteps::sources( $newsroom ),
				'terms'    => Catalog::license_notice(),
			),
			'show'        => $show ? array(
				'id'    => (int) $show['id'],
				'title' => (string) $show['title'],
			) : null,
			'episode'     => $show ? SendungenFolgen::summaries( Store::recent( array( (int) $show['id'] ), 1 ), array( (int) $show['id'] => $show ) )[0] ?? null : null,
			'progress'    => $chosen ? self::progress( $show ) : null,
		);
	}

	/**
	 * The connection the newsdesk asks first, and why it cannot be used yet.
	 *
	 * @return array{id:string,ready:bool,problem:string}
	 */
	public static function connection(): array {
		if ( ! Registry::connections() ) {
			return array(
				'id'      => '',
				'ready'   => false,
				'problem' => '',
			);
		}
		$active  = Registry::active_connection();
		$problem = ProviderCards::problem( $active );
		return array(
			'id'      => $active->id,
			'ready'   => '' === $problem,
			'problem' => $problem,
		);
	}

	/**
	 * Number of sources of a newsroom that are fetched.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	private static function active_sources( int $newsroom ): int {
		$ids = Feeds::sources_of( $newsroom );
		update_meta_cache( 'post', $ids );
		return count( array_filter( $ids, static fn( int $id ): bool => 'publish' === get_post_status( $id ) && get_post_meta( $id, 'anh_nd_active', true ) ) );
	}

	/**
	 * What makes videos on this site. A route of its own, because it asks the programs of the server.
	 *
	 * @param \WP_REST_Request $request Request with `newsroom`.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function video( \WP_REST_Request $request ) {
		$newsroom = Repository::find( absint( $request->get_param( 'newsroom' ) ) );
		return $newsroom ? SetupSteps::video( $newsroom->id ) : self::missing();
	}

	/**
	 * Address of the connection of an AI provider in wp-admin, which is created if there is none:
	 * `provider`. The key is only entered there.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array{url:string}|\WP_Error
	 */
	private static function open_provider( \WP_REST_Request $request ) {
		if ( ! Setup::manages_connections() ) {
			return new \WP_Error( 'rest_forbidden', __( 'You may not change connections.', 'autonewshost' ), array( 'status' => 403 ) );
		}
		$url = ProviderCards::open( NewsroomGuard::text( $request->get_param( 'provider' ) ) );
		return '' === $url ? self::missing() : array( 'url' => $url );
	}

	/**
	 * Stores the country of a newsroom: `newsroom`, `country` (two letters, empty for one
	 * without source lists).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array{country:string}|\WP_Error
	 */
	private static function country( \WP_REST_Request $request ) {
		$newsroom = Repository::find( absint( $request->get_param( 'newsroom' ) ) );
		if ( ! $newsroom ) {
			return self::missing();
		}
		$country = NewsroomGuard::text( $request->get_param( 'country' ) );
		if ( ! SetupSteps::save_country( $newsroom->id, $country ) ) {
			return new \WP_Error( NewsroomGuard::INVALID, __( 'There are no source lists for this country.', 'autonewshost' ), array( 'status' => 400 ) );
		}
		return array( 'country' => $country );
	}

	/**
	 * Switches the style "Autonewshost" on (`active`) or brings the former look back.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array{active:bool}|\WP_Error
	 */
	private static function style( \WP_REST_Request $request ) {
		if ( null === SetupSteps::style() ) {
			return self::missing();
		}
		SetupSteps::save_style( rest_sanitize_boolean( $request->get_param( 'active' ) ) );
		return SetupSteps::style() ?? array( 'active' => false );
	}

	/**
	 * What the newsdesk has done lately and what a show could use of it.
	 *
	 * @param array<string,mixed> $show Template.
	 * @return array<string,mixed> `suitable`: stories an episode could have now; `selection`: why it
	 *                             would have none, null if it has some.
	 */
	private static function progress( array $show ): array {
		$source    = Provider::get();
		$labels    = RunLog::types();
		$selection = $source ? ( new Selector( $source ) )->select( $show, new \DateTimeImmutable() ) : new Selection();
		return array(
			'now'       => time(),
			'running'   => (string) ( $labels[ (string) get_option( Runner::CURRENT, '' ) ] ?? '' ),
			'steps'     => array_map(
				static function ( array $row ) use ( $labels ): array {
					$fields = RunLog::fields()[ $row['type'] ] ?? array();
					$counts = array();
					foreach ( array_intersect_key( $row['counts'], $fields ) as $key => $count ) {
						$counts[] = $count . ' ' . $fields[ $key ];
					}
					return array(
						'at'    => $row['at'],
						'type'  => $row['type'],
						'label' => $labels[ $row['type'] ] ?? $row['type'],
						'text'  => implode( ', ', $counts ),
						'error' => $row['error'],
					);
				},
				array_slice( RunLog::all(), 0, 10 )
			),
			'suitable'  => count( $selection->items ),
			'selection' => $selection->items ? null : Summary::of_record( Archive::record( $selection ), $show ),
			'problems'  => array_column( Report::problems( array( (int) $show['id'] ), 3 ), 'error' ),
		);
	}

	/**
	 * Starts a run in the background: fetch, group, check, publish. The limits of the
	 * connections apply.
	 *
	 * @return array{started:bool}
	 */
	private static function run(): array {
		Triggers::spawn( 'manual' );
		return array( 'started' => true );
	}

	/**
	 * The site no longer opens the setup by itself. With `later` the area "Today" still offers it.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array{closed:bool}
	 */
	private static function close( \WP_REST_Request $request ): array {
		$later = rest_sanitize_boolean( $request->get_param( 'later' ) );
		if ( ! $later || '1' !== (string) get_option( Setup::CLOSED ) ) {
			update_option( Setup::CLOSED, $later ? Setup::LATER : '1' );
		}
		return array( 'closed' => ! $later );
	}

	/**
	 * Error for an unknown newsroom or show.
	 */
	private static function missing(): \WP_Error {
		return new \WP_Error( Controller::MISSING, __( 'Not found.', 'autonewshost' ), array( 'status' => 404 ) );
	}

	/**
	 * Error while Cross-Source Fact Check is active or its data waits for the takeover.
	 */
	private static function resting(): \WP_Error {
		return new \WP_Error( Controller::UNAVAILABLE, __( 'The newsdesk is not running on this site.', 'autonewshost' ), array( 'status' => 503 ) );
	}
}
