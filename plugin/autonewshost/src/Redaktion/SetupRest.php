<?php
/**
 * REST routes of the setup: what is done, and the few steps no other route has.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Redaktion;

use Autonewshost\Approval\Store;
use Autonewshost\Coverage\Archive;
use Autonewshost\Coverage\Summary;
use Autonewshost\I18n\Voices;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\StatusStore;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Newsdesk\Run\RunLog;
use Autonewshost\Newsdesk\Run\Runner;
use Autonewshost\Newsdesk\Run\Triggers;
use Autonewshost\Newsdesk\Sources\Catalog;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Rest\Controller;
use Autonewshost\Rest\SendungenFolgen;
use Autonewshost\Selection\Selection;
use Autonewshost\Selection\Selector;
use Autonewshost\Show\Formats;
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
					'callback'            => static fn( \WP_REST_Request $request ) => Newsdesk::running() ? self::$callback( $request ) : self::resting(),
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
	 * without it the newest active show counts for `show` and `episode`.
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
			'connection'  => self::connection() + array( 'url' => Setup::connections_url() ),
			'preparation' => array(
				'texts'  => Preparation::texts(),
				'groups' => Preparation::groups( $newsroom, Setup::manages_connections() ),
			),
			'sources'     => self::active_sources( $newsroom->id ),
			'presenter'   => self::has_presenter( $newsroom->id ),
			'choices'     => array(
				'voices'   => Voices::all(),
				'language' => $newsroom->language,
				'formats'  => self::formats(),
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
		$code    = Gate::check( $active );
		$status  = StatusStore::get( $active->id );
		$problem = null !== $code ? Gate::reason_text( $code, $active ) : '';
		if ( '' === $problem && $status && Status::ERROR === $status->state ) {
			$problem = (string) $status->error;
		}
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
	 * Whether somebody has set up a presenter. The one a new site comes with has only the name
	 * of the role.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	private static function has_presenter( int $newsroom ): bool {
		$seeded = (string) ( Seeder::definition()['staff'][ Roles::PRESENTER ]['name'] ?? '' );
		return array() !== array_filter(
			Repository::staff( $newsroom, Roles::PRESENTER ),
			static fn( StaffMember $member ): bool => $member->name !== $seeded || '' !== $member->voice
		);
	}

	/**
	 * Formats for a daily show that work with what the setup asks for: one presenter, no focus topic.
	 *
	 * @return array<int,array{id:string,title:string,seconds:int}>
	 */
	private static function formats(): array {
		$formats = array();
		foreach ( Formats::load() as $id => $format ) {
			if ( 'regular' === $format['kind'] && 'weekly' !== $id && empty( $format['focus'] ) && Formats::presenters( $format )['min'] < 2 ) {
				$formats[] = array(
					'id'      => (string) $id,
					'title'   => Formats::label( $format ),
					'seconds' => (int) $format['duration']['target'],
				);
			}
		}
		return $formats;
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
	 * The site no longer offers the setup by itself.
	 *
	 * @return array{closed:bool}
	 */
	private static function close(): array {
		update_option( Setup::CLOSED, '1' );
		return array( 'closed' => true );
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
