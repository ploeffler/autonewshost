<?php
/**
 * REST routes for the area "Sendungen": episodes, their release and their reels.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\PreviewActions;
use Autonewshost\Ai\Provider as Ai;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Policy;
use Autonewshost\Approval\Rules;
use Autonewshost\Approval\Status;
use Autonewshost\Approval\Store;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Log;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Reel\Page as ReelPage;
use Autonewshost\Reel\Reels;
use Autonewshost\Reel\Runner;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\State;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Source\Provider;
use Autonewshost\Usage\Report;

defined( 'ABSPATH' ) || exit;

/**
 * A decision names the script it is about (`hash`); if the text has changed since, it is refused.
 */
final class SendungenFolgen extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$episode = '/sendungen/folgen/(?P<id>\d+)';
		return array(
			array( 'GET', '/sendungen/folgen', Capabilities::VIEW, 'index' ),
			array( 'GET', $episode, Capabilities::VIEW, 'show' ),
			array( 'POST', $episode . '/freigeben', Capabilities::APPROVE_EPISODES, 'approve' ),
			array( 'POST', $episode . '/ablehnen', Capabilities::APPROVE_EPISODES, 'reject' ),
			array( 'POST', $episode . '/zuruecknehmen', Capabilities::APPROVE_EPISODES, 'withdraw' ),
			array( 'DELETE', $episode, Capabilities::DELETE_EPISODES, 'delete' ),
			array( 'GET', $episode . '/reels', Capabilities::VIEW, 'reels' ),
			array( 'POST', $episode . '/reels', Capabilities::MANAGE_MEDIA, 'request_reel' ),
		);
	}

	/**
	 * List of episodes, newest first. Filters: show, newsroom, status (several with commas).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function index( Actor $actor, \WP_REST_Request $request ) {
		$shows    = self::shows( $actor );
		$show     = (int) self::filter( $request, 'show' );
		$newsroom = (int) self::filter( $request, 'newsroom' );
		if ( ( $show && ! isset( $shows[ $show ] ) ) || ( $newsroom && ! isset( self::newsrooms( $actor )[ $newsroom ] ) ) ) {
			return self::forbidden();
		}
		$ids = array_keys(
			array_filter(
				$shows,
				static fn( array $row ): bool => ( ! $show || (int) $row['id'] === $show ) && ( ! $newsroom || (int) $row['newsroom_id'] === $newsroom )
			)
		);

		list( $limit, $offset ) = self::paging( $request );
		$found                  = Store::find( $ids, wp_parse_list( self::filter( $request, 'status' ) ), $limit, $offset );
		return self::page( $request, self::summaries( $found['ids'], $shows ), $found['total'] );
	}

	/**
	 * Main data of some episodes.
	 *
	 * @param int[]                          $ids   Episode ids.
	 * @param array<int,array<string,mixed>> $shows Templates by id.
	 * @return array<int,array<string,mixed>>
	 */
	public static function summaries( array $ids, array $shows ): array {
		$rows   = array();
		$labels = Status::labels();
		foreach ( $ids as $id ) {
			$row = Episodes::get( $id );
			if ( ! $row ) {
				continue;
			}
			$rows[] = array(
				'id'            => $id,
				'show_id'       => $row['show_id'],
				'show'          => (string) ( $shows[ $row['show_id'] ]['title'] ?? '' ),
				'status'        => (string) $row['status'],
				'status_label'  => (string) ( $labels[ $row['status'] ] ?? $row['status'] ),
				'planned_at'    => (int) $row['planned_at'],
				'created_at'    => $row['created_at'],
				'approved_at'   => $row['approved_at'],
				'auto_approved' => $row['auto_approved'],
				'url'           => $row['post_id'] && 'publish' === get_post_status( $row['post_id'] ) ? (string) get_permalink( $row['post_id'] ) : '',
			);
		}
		return $rows;
	}

	/**
	 * An episode in a newsroom where the actor holds a right.
	 *
	 * @param Actor  $actor Who asks.
	 * @param int    $id    Episode id.
	 * @param string $cap   Capability.
	 * @return array{0:Episode,1:array<string,mixed>}|\WP_Error Episode and show.
	 */
	private static function find( Actor $actor, int $id, string $cap ) {
		$episode = Episode::load( $id );
		if ( ! $episode ) {
			return self::missing();
		}
		$show = self::show_for( $actor, $episode->show_id, $cap );
		return is_wp_error( $show ) ? $show : array( $episode, $show );
	}

	/**
	 * One episode with script, rules and log.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		$found = self::find( $actor, self::id( $request ), Capabilities::VIEW );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $episode, $show ) = $found;
		$source                 = Provider::get();
		$labels                 = Rules::labels();
		$newsroom               = (int) $show['newsroom_id'];
		$approve                = Matrix::allowed( $actor, Capabilities::APPROVE_EPISODES, $newsroom );
		return self::summaries( array( $episode->id ), array( $episode->show_id => $show ) )[0] + array(
			'hash'     => $episode->script_hash,
			'breaking' => $episode->breaking,
			'seconds'  => $episode->seconds,
			'media'    => self::media( $episode->id ),
			'work'     => Matrix::allowed( $actor, Capabilities::VIEW_LOG, $newsroom ) ? self::work( $episode ) : null,
			'level'    => Policy::level( $show, $episode->breaking ),
			'script'   => $episode->script ? array(
				'language' => $episode->script->language,
				'segments' => array_map( 'get_object_vars', $episode->script->segments ),
				'skipped'  => $episode->script->skipped,
				'notes'    => $episode->script->notes,
			) : null,
			'rules'    => $source && $episode->script ? array_map(
				static fn( object $check ): array => array(
					'rule'   => $check->rule,
					'label'  => $labels[ $check->rule ] ?? $check->rule,
					'ok'     => $check->ok,
					'detail' => $check->detail,
				),
				( new Rules( $source ) )->check( $episode, $show )
			) : array(),
			'log'      => Matrix::allowed( $actor, Capabilities::VIEW_LOG, $newsroom ) ? array_map(
				static fn( array $row ): array => array(
					'at'         => (int) $row['created_at'],
					'action'     => (string) $row['action'],
					'actor_type' => (string) $row['actor_type'],
					'actor_id'   => (int) $row['actor_id'],
					'details'    => $row['details'],
				),
				Log::of( 'episode', $episode->id )
			) : null,
			'can'      => array(
				'approve'  => $approve && $episode->script && in_array( $episode->status, array( Status::DRAFT, Status::PENDING, Status::REJECTED ), true ),
				'reject'   => $approve && in_array( $episode->status, array( Status::PLANNED, Status::DRAFT, Status::PENDING, Status::APPROVED ), true ),
				'withdraw' => $approve && Status::APPROVED === $episode->status,
				'delete'   => Status::DISCARDED !== $episode->status && Matrix::allowed( $actor, Capabilities::DELETE_EPISODES, $newsroom ),
				'reel'     => Status::APPROVED === $episode->status && Matrix::allowed( $actor, Capabilities::MANAGE_MEDIA, $newsroom ),
			),
		);
	}

	/**
	 * Finished video or sound of an approved episode.
	 *
	 * @param int $id Episode id.
	 * @return array{url:string,mime:string}|null
	 */
	private static function media( int $id ): ?array {
		$media = Queue::media( $id );
		$url   = $media ? (string) wp_get_attachment_url( (int) $media['attachment_id'] ) : '';
		return '' === $url ? null : array(
			'url'  => $url,
			'mime' => (string) $media['mime'],
		);
	}

	/**
	 * State of the work on an episode: writing while it is planned, rendering once it is approved.
	 *
	 * @param Episode $episode Episode.
	 * @return array{status:string,error:string}|null Null if there is nothing to tell.
	 */
	private static function work( Episode $episode ): ?array {
		$work = array();
		if ( Status::PLANNED === $episode->status ) {
			foreach ( Report::problems( array( $episode->show_id ), 100 ) as $problem ) {
				if ( $episode->id === $problem['episode_id'] && Schedule::JOB === $problem['type'] ) {
					$work = $problem;
					break;
				}
			}
		} elseif ( Status::APPROVED === $episode->status ) {
			$row   = Episodes::get( $episode->id );
			$state = State::read( $episode->id );
			$work  = State::key( $row['script_hash'], $row['approved_at'] ) === ( $state['key'] ?? '' ) ? $state : array();
		}
		return $work ? array(
			'status' => (string) ( $work['status'] ?? '' ),
			'error'  => (string) ( $work['error'] ?? '' ),
		) : null;
	}

	/**
	 * Approves an episode: `hash`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function approve( Actor $actor, \WP_REST_Request $request ) {
		return self::decide( $actor, $request, 'approve', Capabilities::APPROVE_EPISODES );
	}

	/**
	 * Rejects an episode: `hash`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function reject( Actor $actor, \WP_REST_Request $request ) {
		return self::decide( $actor, $request, 'reject', Capabilities::APPROVE_EPISODES );
	}

	/**
	 * Withdraws an approval: `hash`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function withdraw( Actor $actor, \WP_REST_Request $request ) {
		return self::decide( $actor, $request, 'withdraw', Capabilities::APPROVE_EPISODES );
	}

	/**
	 * Discards an episode: `hash`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function delete( Actor $actor, \WP_REST_Request $request ) {
		return self::decide( $actor, $request, 'delete', Capabilities::DELETE_EPISODES );
	}

	/**
	 * Hands a decision to the approval engine.
	 *
	 * @param Actor            $actor    Who asks.
	 * @param \WP_REST_Request $request  Request.
	 * @param string           $decision approve, reject, withdraw or delete.
	 * @param string           $cap      Capability.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function decide( Actor $actor, \WP_REST_Request $request, string $decision, string $cap ) {
		$found = self::find( $actor, self::id( $request ), $cap );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( ! Provider::get() || ! Ai::get() ) {
			return new \WP_Error( self::UNAVAILABLE, __( 'There is no source of stories on this site.', 'autonewshost' ) );
		}
		// A DELETE request may carry the hash in the address.
		$input  = self::input( $request ) + array( 'hash' => self::filter( $request, 'hash' ) );
		$result = PreviewActions::run( $actor, 'anh_episode_' . $decision, $found[0]->id, $input );
		return is_wp_error( $result ) ? $result : self::show( $actor, $request );
	}

	/**
	 * Stories of an episode with the state of their reels.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<int,array<string,mixed>>|\WP_Error
	 */
	public static function reels( Actor $actor, \WP_REST_Request $request ) {
		$found = self::find( $actor, self::id( $request ), Capabilities::VIEW );
		return is_wp_error( $found ) ? $found : self::reel_list( $found[0] );
	}

	/**
	 * Asks for the reel of one story: `event_id`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<int,array<string,mixed>>|\WP_Error
	 */
	public static function request_reel( Actor $actor, \WP_REST_Request $request ) {
		$found  = self::find( $actor, self::id( $request ), Capabilities::MANAGE_MEDIA );
		$runner = Runner::create();
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( ! $runner ) {
			return new \WP_Error( self::UNAVAILABLE, __( 'There is no source of stories on this site.', 'autonewshost' ) );
		}
		$event = self::input( $request )['event_id'] ?? 0;
		$job   = ReelPage::request( $actor, $runner, $found[0]->id, is_scalar( $event ) ? absint( $event ) : 0 );
		return is_wp_error( $job ) ? $job : self::reel_list( $found[0] );
	}

	/**
	 * Data of reels().
	 *
	 * @param Episode $episode Episode.
	 * @return array<int,array<string,mixed>>
	 */
	private static function reel_list( Episode $episode ): array {
		$list   = array();
		$source = Provider::get();
		foreach ( $episode->script ? $episode->script->segments : array() as $segment ) {
			if ( ! $segment->event_id || isset( $list[ $segment->event_id ] ) ) {
				continue;
			}
			$state                      = Reels::state( $episode->id, $segment->event_id );
			$media                      = Reels::media( $episode->id, $segment->event_id );
			$list[ $segment->event_id ] = array(
				'event_id' => $segment->event_id,
				'title'    => (string) $source?->event( $segment->event_id )?->heading(),
				'text'     => $segment->text,
				'status'   => (string) ( $state['status'] ?? '' ),
				'error'    => (string) ( $state['error'] ?? '' ),
				'video'    => $media ? (string) wp_get_attachment_url( $media['attachment_id'] ) : '',
			);
		}
		return array_values( $list );
	}
}
