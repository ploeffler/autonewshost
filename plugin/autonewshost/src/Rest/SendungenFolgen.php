<?php
/**
 * REST routes for the area "Sendungen": episodes, their release and their reels.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\PreviewActions;
use Autonewshost\Ai\Provider as Ai;
use Autonewshost\Ai\Writing as WritingModel;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Policy;
use Autonewshost\Approval\Rules;
use Autonewshost\Approval\Status;
use Autonewshost\Approval\Store;
use Autonewshost\Approval\Videos as OwnVideos;
use Autonewshost\Coverage\Summary;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Episode\Record;
use Autonewshost\Newsdesk\Check\CounterResearch;
use Autonewshost\Newsdesk\Connections\Currency;
use Autonewshost\Newsdesk\Data\Store as NewsStore;
use Autonewshost\Newsdesk\Publish\Desk;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Publish\Distribution;
use Autonewshost\Reel\Order as ReelOrder;
use Autonewshost\Reel\Reels;
use Autonewshost\Reel\Runner;
use Autonewshost\Render\Avatar\Missing;
use Autonewshost\Render\Avatar\Production as AvatarProduction;
use Autonewshost\Render\Core\Models;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Core\State;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Script\Commentary;
use Autonewshost\Script\Editor;
use Autonewshost\Script\Segment;
use Autonewshost\Show\Breaking;
use Autonewshost\Show\Formats;
use Autonewshost\Show\Scenes;
use Autonewshost\Show\Template;
use Autonewshost\Show\Videos as ShowVideos;
use Autonewshost\Studio\Cut;
use Autonewshost\Source\Provider;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Speaker;
use Autonewshost\Startbild\Batch;
use Autonewshost\Startbild\Production as StartPictures;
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
			array( 'POST', $episode . '/video-neu', Capabilities::APPROVE_EPISODES, 'retry_video' ),
			array( 'DELETE', $episode, Capabilities::DELETE_EPISODES, 'delete' ),
			array( 'POST', $episode . '/sprechtext', Capabilities::EDIT_SCRIPTS, 'edit' ),
			array( 'POST', $episode . '/videos', Capabilities::EDIT_SCRIPTS, 'videos' ),
			array( 'POST', $episode . '/schnitt', Capabilities::EDIT_SCRIPTS, 'cut' ),
			array( 'GET', $episode . '/versand', Capabilities::MANAGE_DISTRIBUTION, 'distribution' ),
			array( 'POST', $episode . '/versand', Capabilities::MANAGE_DISTRIBUTION, 'distribute' ),
			array( 'POST', $episode . '/gegenpositionen', Capabilities::EDIT_SCRIPTS, 'counter' ),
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
	 * One episode with script, rules and log. `needs`: how many people it cannot do without;
	 * `why`: why it was skipped, null for any other episode; `eilmeldung`: whether it is out as
	 * text and how long everything took, null for shows that do not stay ready for breaking news;
	 * `videos`: see own_videos().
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
			'newsroom_id' => $newsroom,
			'hash'        => $episode->script_hash,
			'breaking'    => $episode->breaking,
			'seconds'     => $episode->seconds + ( $episode->script ? (int) ceil( $episode->script->video_seconds() ) : 0 ),
			'media'       => self::media( $episode->id ),
			'voice_note'  => (string) ( State::read( $episode->id )['piper'] ?? '' ),
			// Who writes the text with which model, and who produces the video over which way (issues #563, #564).
			'writing'     => WritingModel::state( $show ) + array( 'fallback' => self::writing_fallback( $episode->id ) ),
			'production'  => self::production( $episode, $show ),
			'work'        => Matrix::allowed( $actor, Capabilities::VIEW_LOG, $newsroom ) ? self::work( $actor, $episode, $show ) : null,
			'videos'      => self::own_videos( $episode, $show ),
			'needs'       => Presenters::needed( $show, $episode->script ),
			'why'         => Status::SKIPPED === $episode->status ? Summary::of_skipped( $episode->id, $show ) : null,
			'level'       => Policy::level( $show, $episode->breaking ),
			'counter'     => self::counter_data( $actor, $episode, $newsroom ),
			'cut'         => $episode->script ? self::cut_data( $actor, $episode, $show ) : null,
			// Own start pictures of this episode: outfit, pictures, costs and a fallback with its reason (#561).
			'startbilder' => Batch::describe( (int) $episode->id, $show ),
			'eilmeldung'  => Breaking::applies( $show ) ? self::breaking( $episode ) : null,
			'script'      => $episode->script ? array(
				'language' => $episode->script->language,
				'segments' => self::segments( $episode ),
				'skipped'  => $episode->script->skipped,
				'notes'    => $episode->script->notes,
			) : null,
			'rules'       => $source && $episode->script ? array_map(
				static fn( object $check ): array => array(
					'rule'   => $check->rule,
					'label'  => $labels[ $check->rule ] ?? $check->rule,
					'ok'     => $check->ok,
					'detail' => $check->detail,
				),
				( new Rules( $source ) )->check( $episode, $show )
			) : array(),
			'log'         => Matrix::allowed( $actor, Capabilities::VIEW_LOG, $newsroom ) ? array_map(
				static fn( array $row ): array => array(
					'at'         => (int) $row['created_at'],
					'action'     => (string) $row['action'],
					'actor_type' => (string) $row['actor_type'],
					'actor_id'   => (int) $row['actor_id'],
					'details'    => $row['details'],
				),
				Log::of( 'episode', $episode->id )
			) : null,
			'can'         => array(
				'approve'  => $approve && $episode->script && in_array( $episode->status, array( Status::DRAFT, Status::PENDING, Status::REJECTED ), true ),
				'reject'   => $approve && in_array( $episode->status, array( Status::PLANNED, Status::DRAFT, Status::PENDING, Status::APPROVED ), true ),
				'withdraw' => $approve && Status::APPROVED === $episode->status,
				'retry'    => $approve && self::video_failed( $episode ),
				'delete'   => Status::DISCARDED !== $episode->status && Matrix::allowed( $actor, Capabilities::DELETE_EPISODES, $newsroom ),
				'edit'     => $episode->script && in_array( $episode->status, Status::EDITABLE, true ) && Matrix::allowed( $actor, Capabilities::EDIT_SCRIPTS, $newsroom ),
				'send'     => Matrix::allowed( $actor, Capabilities::MANAGE_DISTRIBUTION, $newsroom ),
				'reel'     => Status::APPROVED === $episode->status && '' === Commentary::kind( $episode->script ) && Matrix::allowed( $actor, Capabilities::MANAGE_MEDIA, $newsroom ),
			),
		);
	}

	/**
	 * Breaking news: whether the episode is out as text, and the times that matter.
	 *
	 * @param Episode $episode Episode.
	 * @return array{text:bool,times:array{triggered:int,approved:int,published:int,video:int}} 0 for what has not happened.
	 */
	private static function breaking( Episode $episode ): array {
		$row   = Episodes::get( $episode->id );
		$times = array(
			'triggered' => 0,
			'approved'  => Status::APPROVED === $row['status'] ? $row['approved_at'] : 0,
			'published' => 0,
			'video'     => 0,
		);
		foreach ( Log::of( 'episode', $episode->id ) as $entry ) {
			$at = (int) $entry['created_at'];
			if ( 'triggered' === $entry['action'] ) {
				$times['triggered'] = (int) ( $entry['details']['at'] ?? $at );
			} elseif ( $times['approved'] && $at >= $times['approved'] && in_array( $entry['action'], array( 'published', 'telegram_sent', 'social_published' ), true ) ) {
				$times['published'] = $times['published'] ? $times['published'] : $at;
			} elseif ( $times['approved'] && $at >= $times['approved'] && 'rendered' === $entry['action'] ) {
				$times['video'] = $times['video'] ? $times['video'] : $at;
			}
		}
		return array(
			'text'  => Record::is_text( Record::get( $row['post_id'] ) ),
			'times' => $times,
		);
	}

	/**
	 * Blocks of a script, each with its speaker (empty if the episode has one presenter), the
	 * claims it rests on (only in a discussion) and the sentences that must stay when it is changed.
	 *
	 * @param Episode $episode Episode with script.
	 * @return array<int,array<string,mixed>>
	 */
	private static function segments( Episode $episode ): array {
		$list  = array();
		$names = Speaker::names( $episode );
		$texts = array();
		foreach ( $episode->script->segments as $index => $segment ) {
			if ( $segment->claims && ! isset( $texts[ $segment->event_id ] ) ) {
				$texts[ $segment->event_id ] = array();
				foreach ( Provider::get()?->claims( $segment->event_id ) ?? array() as $claim ) {
					$texts[ $segment->event_id ][ Segment::claim_key( $claim ) ] = $claim->text;
				}
			}
			$claims = array_values( array_intersect_key( $texts[ $segment->event_id ] ?? array(), array_flip( $segment->claims ) ) );
			$list[] = array(
				'claims' => $claims,
				'video'  => $segment->is_video() ? $segment->video : null,
			) + get_object_vars( $segment ) + array(
				'speaker_name' => $names[ $segment->speaker ] ?? '',
				'fixed'        => array_values( array_filter( Editor::fixed( $episode->script, $index ) ) ),
			);
		}
		return $list;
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
	 * @param Actor               $actor   Who asks.
	 * @param Episode             $episode Episode.
	 * @param array<string,mixed> $show    Its show.
	 * @return array<string,mixed>|null Status and error, for a job that waits also waits_for(). Null if there is nothing to tell.
	 */
	private static function work( Actor $actor, Episode $episode, array $show ): ?array {
		$work = array();
		$type = array(
			Status::PLANNED  => Schedule::JOB,
			Status::APPROVED => Queue::JOB,
		)[ $episode->status ] ?? '';
		$jobs = array_filter(
			'' === $type ? array() : Report::problems( array( $episode->show_id ), 100 ),
			static fn( array $job ): bool => $episode->id === $job['episode_id'] && $type === $job['type'] && ( Schedule::JOB === $type || Jobs::QUEUED === $job['status'] )
		);
		if ( $jobs ) {
			$work = current( $jobs );
		} elseif ( Status::APPROVED === $episode->status ) {
			$row   = Episodes::get( $episode->id );
			$state = State::read( $episode->id );
			$work  = State::key( $row['script_hash'], $row['approved_at'] ) === ( $state['key'] ?? '' ) ? $state : array();
		}
		return $work ? array(
			'status' => (string) ( $work['status'] ?? '' ),
			'error'  => self::for_viewer( (string) ( $work['error'] ?? '' ) ),
		) + ( $jobs ? self::waits_for( $actor, $work, $show ) : array() ) : null;
	}

	/**
	 * Why the AI did not write, names only for others than administrators: what the service
	 * answered may name accounts, models or addresses.
	 *
	 * @param string $error Error of a job, for the AI "ai not available: Name: answer | Name: answer".
	 */
	private static function for_viewer( string $error ): string {
		$start = 'ai not available: ';
		if ( ! str_starts_with( $error, $start ) || current_user_can( 'manage_options' ) ) {
			return $error;
		}
		$names = array_map( static fn( string $one ): string => trim( (string) strtok( $one, ':' ) ), explode( ' | ', substr( $error, strlen( $start ) ) ) );
		return $start . implode( ', ', array_unique( $names ) );
	}

	/**
	 * What a job waits for, as far as somebody can do something about it: `start` with the
	 * missing start pictures and `can`, `videos` with the own videos that cannot be used and `refused`
	 * with the reason of a renderer that cannot take them, `avatar` with what the avatar service
	 * lacks (`what`: voice, picture or price) and for whom (`name`), or `needs`, the number of people.
	 *
	 * @param Actor               $actor Who asks.
	 * @param array<string,mixed> $job   Entry of Report::problems().
	 * @param array<string,mixed> $show  Its show, may be empty.
	 * @return array<string,mixed>
	 */
	public static function waits_for( Actor $actor, array $job, array $show ): array {
		$queued = $show && Jobs::QUEUED === $job['status'];
		if ( $queued && str_starts_with( $job['error'], StartPictures::WAITS ) ) {
			return array(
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
		if ( str_starts_with( $job['error'], OwnVideos::WAITS ) ) {
			$episode  = $queued ? Episode::load( $job['episode_id'] ) : null;
			$problems = $episode ? ( $episode->script ? OwnVideos::problems( $episode, $show ) : OwnVideos::before( $show ) ) : array();
			$waiting  = array_values( OwnVideos::waiting( $problems ) );
			$by       = strtok( substr( $job['error'], strlen( OwnVideos::WAITS . ': ' ) ), ':' );
			return array(
				'videos'  => $waiting,
				// Renderers put their name in front of the reason.
				'refused' => ! $waiting && isset( Renderers::all( $show )[ $by ] ) ? substr( $job['error'], strlen( OwnVideos::WAITS . ': ' ) ) : '',
			);
		}
		if ( str_starts_with( $job['error'], Missing::WAITS ) ) {
			$missing = AvatarProduction::read( $job['episode_id'] )['missing'] ?? array();
			return $queued && $missing ? array( 'avatar' => $missing ) : array();
		}
		return str_starts_with( $job['error'], 'missing: ' ) ? array( 'needs' => Presenters::needed( $show, Episode::load( $job['episode_id'] )?->script ) ) : array();
	}

	/**
	 * What the page of an episode says about own videos.
	 *
	 * @param Episode             $episode Episode.
	 * @param array<string,mixed> $show    Its show.
	 * @return array<string,mixed> Show\Videos::options(), `problems` of videos that cannot be used now, with their block
	 *                             (`segment`), and `left_out`: blocks that are not in the finished media, with the reason.
	 */
	private static function own_videos( Episode $episode, array $show ): array {
		$problems = array();
		if ( ! in_array( $episode->status, array( Status::DISCARDED, Status::SKIPPED ), true ) && ! Queue::media( $episode->id ) ) {
			foreach ( $episode->script ? OwnVideos::problems( $episode, $show ) : OwnVideos::before( $show ) as $at => $problem ) {
				$problems[] = $problem + array( 'segment' => $episode->script ? $at : null );
			}
		}
		$left_out = array_filter( (array) ( Queue::media( $episode->id )['videos'] ?? array() ), static fn( array $entry ): bool => isset( $entry['left_out'] ) );
		return ShowVideos::options( $show ) + array(
			'problems' => $problems,
			'left_out' => array_values( $left_out ),
		);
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
		$found  = self::find( $actor, self::id( $request ), Capabilities::DELETE_EPISODES );
		$result = self::decide( $actor, $request, 'delete', Capabilities::DELETE_EPISODES );
		if ( ! is_wp_error( $result ) && ! is_wp_error( $found ) ) {
			Cut::forget( (int) $found[0]->show_id, $found[0]->id );
		}
		return $result;
	}

	/**
	 * Tries a video again that could not be made: `hash`. Every way is asked anew.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function retry_video( Actor $actor, \WP_REST_Request $request ) {
		$found = self::find( $actor, self::id( $request ), Capabilities::APPROVE_EPISODES );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$episode = $found[0];
		if ( (string) ( self::input( $request )['hash'] ?? '' ) !== $episode->script_hash || ! self::video_failed( $episode ) || ! Queue::retry( $episode->id ) ) {
			return new \WP_Error( self::UNAVAILABLE, __( 'There is no failed video to try again. Load the page again.', 'autonewshost' ) );
		}
		return self::show( $actor, $request );
	}

	/**
	 * Whether the video of the current approval could not be made.
	 *
	 * @param Episode $episode Episode.
	 */
	private static function video_failed( Episode $episode ): bool {
		$row   = Episodes::get( $episode->id );
		$state = State::read( $episode->id );
		return Status::APPROVED === $episode->status && $row && State::FAILED === ( $state['status'] ?? '' )
			&& State::key( $row['script_hash'], $row['approved_at'] ) === ( $state['key'] ?? '' );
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
		if ( ! is_wp_error( $result ) && 'approve' === $decision ) {
			$production = self::production( $found[0], $found[1] );
			NewsroomGuard::log(
				$actor,
				'episode',
				$found[0]->id,
				'production',
				array(
					'name' => $production['name'],
					'way'  => $production['way'],
				)
			);
		}
		return is_wp_error( $result ) ? $result : self::show( $actor, $request );
	}

	/**
	 * Changes the text of one block: `hash`, `segment` (position from 0) and `text`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function edit( Actor $actor, \WP_REST_Request $request ) {
		$found = self::find( $actor, self::id( $request ), Capabilities::EDIT_SCRIPTS );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$source  = Provider::get();
		$gateway = Ai::get();
		if ( ! $source || ! $gateway ) {
			return new \WP_Error( self::UNAVAILABLE, __( 'There is no source of stories on this site.', 'autonewshost' ) );
		}
		$input   = self::input( $request );
		$segment = $input['segment'] ?? null;
		if ( ! is_int( $segment ) || ! is_string( $input['text'] ?? null ) ) {
			return NewsroomGuard::invalid( array( __( 'The position and the new text are required.', 'autonewshost' ) ) );
		}
		$result = ( new Engine( $source, $gateway ) )->edit( $actor, $found[0]->id, sanitize_text_field( NewsroomGuard::text( $input['hash'] ?? '' ) ), $segment, $input['text'] );
		return is_wp_error( $result ) ? $result : self::show( $actor, $request );
	}

	/**
	 * Adds, moves, changes or removes own videos: `hash` and `order`, the whole episode as a list. A number is
	 * a block at its present position. An object is a video: fields as in Sendungen::videos() without
	 * `place`, and `segment` if it changes a block that is there.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function videos( Actor $actor, \WP_REST_Request $request ) {
		$found = self::find( $actor, self::id( $request ), Capabilities::EDIT_SCRIPTS );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$source  = Provider::get();
		$gateway = Ai::get();
		if ( ! $source || ! $gateway ) {
			return new \WP_Error( self::UNAVAILABLE, __( 'There is no source of stories on this site.', 'autonewshost' ) );
		}
		$input  = self::input( $request );
		$result = ( new Engine( $source, $gateway ) )->arrange( $actor, $found[0]->id, sanitize_text_field( NewsroomGuard::text( $input['hash'] ?? '' ) ), $input['order'] ?? null );
		return is_wp_error( $result ) ? $result : self::show( $actor, $request );
	}

	/**
	 * The cut of an episode: its rules, its blocks with the camera each one shows, and the cameras
	 * the studio of the show offers. Only the cameras that the studio has a picture for are offered.
	 *
	 * @param Actor               $actor   Who asks.
	 * @param Episode             $episode Episode with script.
	 * @param array<string,mixed> $show    Result of Template::get().
	 * @return array<string,mixed>
	 */
	private static function cut_data( Actor $actor, Episode $episode, array $show ): array {
		$own     = Cut::settings( (int) $episode->show_id, $episode->id );
		$labels  = Cut::camera_labels();
		$offered = array();
		foreach ( Cut::cameras( (int) ( $show['studio_id'] ?? 0 ) ) as $camera ) {
			$offered[ $camera ] = (string) ( $labels[ $camera ] ?? $camera );
		}
		return array(
			'can'         => self::may_cut( $actor, $episode, $show ),
			'cameras'     => $offered,
			'rules'       => Cut::rules( $own['rules'] ),
			'list'        => Cut::list( $own['rules'] ),
			'labels'      => Cut::camera_labels(),
			'own'         => $own,
			'blocks'      => Cut::blocks( self::cut_blocks( $episode, $show ), $own['rules'], $own['cameras'] ),
			'insert'      => Cut::INSERT,
			'limits'      => array(
				'shortest' => Cut::SHORTEST,
				'longest'  => Cut::LONGEST,
			),
			'transitions' => Cut::TRANSITIONS,
		);
	}

	/**
	 * Whether this person may change the cut of this episode: a script that can still be changed, and
	 * the right to change scripts in the newsroom of the show.
	 *
	 * @param Actor               $actor   Who asks.
	 * @param Episode             $episode Episode.
	 * @param array<string,mixed> $show    Result of Template::get().
	 */
	private static function may_cut( Actor $actor, Episode $episode, array $show ): bool {
		return (bool) $episode->script
			&& in_array( $episode->status, Status::EDITABLE, true )
			&& Matrix::allowed( $actor, Capabilities::EDIT_SCRIPTS, (int) ( $show['newsroom_id'] ?? 0 ) );
	}

	/**
	 * The blocks of an episode with the scene and the establishing shot the renderer would give them,
	 * built the same way as Render\Core\JobFactory does, so that the workspace shows the real cut.
	 *
	 * @param Episode             $episode Episode with script.
	 * @param array<string,mixed> $show    Result of Template::get().
	 * @return array<int,array{type:string,role:string,scene:string,insert:string}>
	 */
	private static function cut_blocks( Episode $episode, array $show ): array {
		$script   = $episode->script;
		$format   = Formats::load()[ (string) ( $show['format'] ?? '' ) ] ?? array();
		$cast     = Speaker::cast( $episode );
		$source   = Provider::get();
		$inserts  = Scenes::inserts( $script->segments, $format );
		$breaking = 'breaking' === ( $format['kind'] ?? '' );
		$two      = 1 < count( $cast );
		$blocks   = array();
		foreach ( $script->segments as $index => $segment ) {
			$post     = $segment->event_id && $source ? $source->post_for( $segment->event_id ) : null;
			$held     = (bool) ( $post && has_post_thumbnail( $post ) );
			$blocks[] = array(
				'type'   => $segment->type,
				'role'   => $segment->role,
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- no query, only the held picture of the story.
				'scene'  => Scenes::of( $segment, $breaking, $script->is_talk(), $two, $held, $script->is_discussion() ),
				'insert' => (string) ( $inserts[ $index ] ?? '' ),
			);
		}
		return $blocks;
	}

	/**
	 * The cut of one episode: `hash`, `rules` (section kind => camera, shortest hold and transition) and
	 * `cameras` (block => camera). Sending neither sets the standard cut back.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function cut( Actor $actor, \WP_REST_Request $request ) {
		$found = self::find( $actor, self::id( $request ), Capabilities::EDIT_SCRIPTS );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $episode, $show ) = $found;
		if ( ! $episode->script ) {
			return new \WP_Error( 'anh_cut_script', __( 'This episode has no script yet.', 'autonewshost' ) );
		}
		if ( ! self::may_cut( $actor, $episode, $show ) ) {
			return self::forbidden();
		}
		$input = self::input( $request );
		$hash  = sanitize_text_field( (string) ( $input['hash'] ?? '' ) );
		if ( '' !== $hash && $hash !== $episode->script_hash ) {
			return new \WP_Error( 'anh_cut_hash', __( 'The script has changed since. Open the episode again.', 'autonewshost' ) );
		}
		$cameras = Cut::cameras( (int) ( $show['studio_id'] ?? 0 ) );
		$wrong   = Cut::check( $input, $cameras, count( $episode->script->segments ) );
		if ( $wrong ) {
			return $wrong;
		}
		$rules  = array();
		$manual = array();
		foreach ( (array) ( $input['rules'] ?? array() ) as $kind => $rule ) {
			$rules[ sanitize_key( (string) $kind ) ] = array(
				'shot'       => sanitize_key( (string) ( $rule['shot'] ?? '' ) ),
				'min'        => (float) ( $rule['min'] ?? 0 ),
				'transition' => sanitize_key( (string) ( $rule['transition'] ?? Cut::CUT ) ),
			);
		}
		foreach ( (array) ( $input['cameras'] ?? array() ) as $block => $camera ) {
			$name = sanitize_key( (string) $camera );
			if ( '' !== $name ) {
				$manual[ (int) $block ] = $name;
			}
		}
		Cut::save(
			(int) $episode->show_id,
			$episode->id,
			array(
				'rules'   => $rules,
				'cameras' => $manual,
			)
		);
		NewsroomGuard::log( $actor, 'episode', $episode->id, 'cut', array( 'cameras' => $manual ) );
		return self::show( $actor, $request );
	}

	/**
	 * Telegram message and social posts of an episode.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<int,array<string,mixed>>|\WP_Error
	 */
	public static function distribution( Actor $actor, \WP_REST_Request $request ) {
		$found = self::find( $actor, self::id( $request ), Capabilities::MANAGE_DISTRIBUTION );
		return is_wp_error( $found ) ? $found : Distribution::of( $found[0]->id );
	}

	/**
	 * Sends one of them again, releases, rejects or deletes it: `id`, `action`, `digest`, `confirmed`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<int,array<string,mixed>>|\WP_Error
	 */
	public static function distribute( Actor $actor, \WP_REST_Request $request ) {
		$found  = self::find( $actor, self::id( $request ), Capabilities::MANAGE_DISTRIBUTION );
		$result = is_wp_error( $found ) ? $found : Distribution::act( $actor, $found[0]->id, self::input( $request ) );
		return is_wp_error( $result ) ? $result : Distribution::of( $found[0]->id );
	}

	/**
	 * Searches the web for counter positions to one story of an analysis: `hash`, `event_id`. Costs
	 * money and stays within the limits of the counter research of the newsroom.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function counter( Actor $actor, \WP_REST_Request $request ) {
		$found   = self::find( $actor, self::id( $request ), Capabilities::EDIT_SCRIPTS );
		$source  = Provider::get();
		$gateway = Ai::get();
		$error   = self::newsdesk_error();
		if ( is_wp_error( $found ) || $error ) {
			return is_wp_error( $found ) ? $found : $error;
		}
		if ( ! $source || ! $gateway ) {
			return new \WP_Error( self::UNAVAILABLE, __( 'The counter research needs the newsdesk of this site.', 'autonewshost' ) );
		}
		$input  = self::input( $request );
		$event  = is_scalar( $input['event_id'] ?? null ) ? absint( $input['event_id'] ) : 0;
		$result = ( new Engine( $source, $gateway ) )->counter(
			$actor,
			$found[0]->id,
			is_scalar( $input['hash'] ?? null ) ? sanitize_text_field( (string) $input['hash'] ) : '',
			$event,
			static fn() => Desk::research( $actor, $event )
		);
		return is_wp_error( $result ) ? $result : self::show( $actor, $request );
	}

	/**
	 * The model that had to stand in for the text of this episode, with the reason, empty if none did.
	 *
	 * @param int $episode_id Episode.
	 * @return array{model:string,reason:string}
	 */
	private static function writing_fallback( int $episode_id ): array {
		$found = array(
			'model'  => '',
			'reason' => '',
		);
		foreach ( Log::of( 'episode', $episode_id ) as $row ) {
			if ( 'writing_fallback' === ( $row['action'] ?? '' ) && is_array( $row['details'] ?? null ) ) {
				$found = array(
					'model'  => (string) ( $row['details']['model'] ?? '' ),
					'reason' => (string) ( $row['details']['reason'] ?? '' ),
				);
			}
		}
		return $found;
	}

	/**
	 * The virtual member "Producer" of the newsroom and the way its episode was made, so that the
	 * episode names the same person as its log.
	 *
	 * @param Episode             $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 * @return array{name:string,virtual:bool,way:string,model:string,reason:string}
	 */
	private static function production( Episode $episode, array $show ): array {
		$members = Repository::staff( (int) $show['newsroom_id'], Roles::PRODUCER );
		$state   = State::read( $episode->id );
		$way     = (string) ( $state['renderer'] ?? '' );
		$made    = (string) ( $state['models'][ $way ]['model'] ?? '' );
		return array(
			'name'    => $members ? (string) $members[0]->name : '',
			'virtual' => true,
			'way'     => '' === $way ? '' : Sendungen::way_label( $way ),
			// What the order was made with; a job that is still running keeps it (issue #589, points 7, 8).
			'model'   => '' === $way ? '' : ( '' !== $made ? $made : Models::effective( $show, $way ) ),
			'reason'  => '' === $way ? '' : (string) ( $state['passed'][ $way ] ?? '' ),
		);
	}

	/**
	 * What a person needs to search for counter positions: the stories they may search and the
	 * price of one search. Null if there is nothing to search.
	 *
	 * @param Actor   $actor    Who asks.
	 * @param Episode $episode  Episode.
	 * @param int     $newsroom Newsroom of its show.
	 * @return array{estimate:string,events:int[]}|null
	 */
	private static function counter_data( Actor $actor, Episode $episode, int $newsroom ): ?array {
		if ( self::newsdesk_error() || ! $episode->script || ! in_array( $episode->status, Status::EDITABLE, true )
			|| ! Matrix::allowed( $actor, Capabilities::EDIT_SCRIPTS, $newsroom ) ) {
			return null;
		}
		$events = array();
		foreach ( $episode->script->segments as $segment ) {
			$event = Commentary::COUNTER === $segment->role ? NewsStore::event( $segment->event_id ) : null;
			if ( $event && Desk::may_research( $actor, $event ) ) {
				$events[] = $segment->event_id;
			}
		}
		return $events ? array(
			'estimate' => Currency::format_usd( CounterResearch::estimate_usd() ),
			'events'   => $events,
		) : null;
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
		$event = is_scalar( $event ) ? absint( $event ) : 0;
		// A short video of the commentary section would lose its label in the picture.
		if ( $found[0]->script && Commentary::only_in_section( $found[0]->script, $event ) ) {
			return new \WP_Error( self::UNAVAILABLE, __( 'There is no short video of a commentary section: the picture would lose the label.', 'autonewshost' ) );
		}
		$job = ReelOrder::request( $actor, $runner, $found[0]->id, $event );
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
		// An analysis or a commentary has no short videos, which would lose its label.
		$segments = $episode->script && '' === Commentary::kind( $episode->script ) ? $episode->script->segments : array();
		foreach ( $segments as $segment ) {
			// The reel of a talk has the answer; the section has none.
			if ( ! $segment->event_id || $segment->section || 'question' === $segment->role || isset( $list[ $segment->event_id ] ) ) {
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
