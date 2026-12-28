<?php
/**
 * Works off the reel jobs.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Reel;

use Autonewshost\Ai\FactcheckerAi;
use Autonewshost\Ai\Gateway;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Rules;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Render\Core\Renderer;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Runner as EpisodeRunner;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Core\UploadRenderer;
use Autonewshost\Show\Template;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Submits, polls and fetches, like the runner of the episodes: a job that is still being
 * worked on goes back to the queue, and every step needs a releasable episode.
 */
final class Runner {

	public const HOOK = 'anh_reel';

	private const STALE       = 6 * HOUR_IN_SECONDS;
	private const MAX_WAITING = 7 * DAY_IN_SECONDS;
	private const POLL        = 60;
	private const WAIT        = 900;
	private const RETRY       = 300;

	/**
	 * Constructor.
	 *
	 * @param EventSource $source  Events.
	 * @param Gateway     $gateway AI access of the approval engine.
	 */
	public function __construct( private readonly EventSource $source, private readonly Gateway $gateway ) {}

	/**
	 * With the event source of this site; null without a usable one.
	 */
	public static function create(): ?self {
		$source  = Provider::get();
		$gateway = apply_filters( 'anh_ai_gateway', new FactcheckerAi() );
		return $source && $gateway instanceof Gateway ? new self( $source, $gateway ) : null;
	}

	/**
	 * Asks for the reel of one story.
	 *
	 * @param int $episode_id Episode.
	 * @param int $event_id   Story.
	 * @return int|\WP_Error Job id.
	 */
	public function request( int $episode_id, int $event_id ): int|\WP_Error {
		$row     = Episodes::get( $episode_id );
		$episode = Episode::load( $episode_id );
		$show    = $episode ? Template::get( $episode->show_id ) : array();
		if ( ! $row || ! $show || ! $episode->script || ! $this->releasable( $episode_id ) ) {
			return new \WP_Error( 'anh_reel_not_released', __( 'This episode is not approved (any more).', 'autonewshost' ) );
		}
		try {
			( new Factory( $this->source ) )->build( 0, $episode, $show, $row['auto_approved'], $event_id );
		} catch ( RenderException $error ) {
			return new \WP_Error( 'anh_reel_no_story', __( 'There is no story that fits into a short video.', 'autonewshost' ) );
		}
		$job_id = Reels::add( $episode_id, $event_id );
		return $job_id ? $job_id : new \WP_Error( 'anh_reel_queue', __( 'The job could not be created.', 'autonewshost' ) );
	}

	/**
	 * Takes due jobs, one run at a time.
	 *
	 * @param int $max Most jobs in one run.
	 * @return int Jobs looked at.
	 */
	public function run( int $max = 5 ): int {
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! \WP_Upgrader::create_lock( self::HOOK, self::STALE ) ) {
			return 0;
		}
		$done = 0;
		try {
			Jobs::release_stale( self::STALE );
			while ( $done < $max ) {
				$job = Jobs::claim( array( Reels::JOB ) );
				if ( ! $job ) {
					break;
				}
				++$done;
				try {
					$this->process( $job );
				} catch ( RenderLimit $limit ) {
					$this->wait( $job, $limit->getMessage() );
				} catch ( \Throwable $error ) {
					$this->failed( $job, $error->getMessage() ? $error->getMessage() : get_class( $error ) );
				}
			}
		} finally {
			\WP_Upgrader::release_lock( self::HOOK );
		}
		return $done;
	}

	/**
	 * Renderers that run the render scripts and so can make a reel.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array<string,Renderer>
	 */
	public static function renderers( array $show ): array {
		/**
		 * Filters the ids of the renderers that make short videos. An UploadRenderer is
		 * never used, the upload route belongs to episodes.
		 *
		 * @param string[] $ids Default: OpenHands.
		 */
		$ids = (array) apply_filters( 'anh_reel_renderers', array( 'openhands' ) );
		return array_filter(
			Renderers::all( $show ),
			static fn( Renderer $r ): bool => in_array( $r->id(), $ids, true ) && ! $r instanceof UploadRenderer
		);
	}

	/**
	 * Whether the episode may still be shown.
	 *
	 * @param int $episode_id Episode.
	 */
	private function releasable( int $episode_id ): bool {
		return ( new Engine( $this->source, $this->gateway ) )->is_releasable( $episode_id );
	}

	/**
	 * One step of one claimed job.
	 *
	 * @param array<string,mixed> $job Result of Jobs::claim().
	 * @throws RenderException|RenderLimit If the attempt has failed or has to wait.
	 */
	private function process( array $job ): void {
		$episode_id = (int) $job['episode_id'];
		$event_id   = (int) ( $job['payload']['event_id'] ?? 0 );
		$row        = Episodes::get( $episode_id );
		$state      = Reels::state( $episode_id, $event_id );
		$key        = State::key( (string) ( $job['payload']['script_hash'] ?? '' ), (int) ( $job['payload']['approved_at'] ?? 0 ) );
		$current    = $row && State::key( $row['script_hash'], $row['approved_at'] ) === $key
			&& ( $state['key'] ?? '' ) === $key && (int) $state['job_id'] === $job['id'];
		$episode    = $current ? Episode::load( $episode_id ) : null;
		$show       = $episode ? Template::get( $episode->show_id ) : array();
		$remote     = (string) $job['remote_id'];
		if ( ! $show || ! $this->releasable( $episode_id ) ) {
			if ( '' !== $remote ) {
				( Renderers::all()[ (string) $job['renderer'] ] ?? null )?->cancel( $remote );
			}
			Jobs::cancel( $job['id'] );
			if ( $current ) {
				Reels::update( $episode_id, $event_id, array( 'status' => State::CANCELLED ) );
			}
			return;
		}

		$renderers = self::renderers( $show );
		$prepared  = ( new Factory( $this->source ) )->build( $job['id'], $episode, $show, $row['auto_approved'], $event_id );
		if ( '' === $remote ) {
			foreach ( Rules::limits( $episode->show_id ) as $limit ) {
				if ( 'cost' === $limit->rule && ! $limit->ok ) {
					$this->wait( $job, 'limit: cost' );
					return;
				}
			}
			$renderer = null;
			foreach ( $renderers as $candidate ) {
				if ( $candidate->available()->ok ) {
					$renderer = $candidate;
					break;
				}
			}
			if ( ! $renderer ) {
				$this->wait( $job, 'No renderer for short videos is set up.' );
				return;
			}
			$remote = $renderer->submit( $prepared );
			if ( '' === $remote || ! Jobs::set_remote( $job['id'], $job['claim_token'], $renderer->id(), $remote ) ) {
				throw new RenderException( 'The renderer returned no id.' );
			}
			$state = array( 'submitted_at' => time() );
			Reels::update(
				$episode_id,
				$event_id,
				$state + array(
					'status'        => State::RUNNING,
					'waiting_since' => 0,
					'error'         => '',
				)
			);
		} else {
			$renderer = $renderers[ (string) $job['renderer'] ] ?? null;
			if ( ! $renderer ) {
				throw new RenderException( 'The renderer is not available any more.' );
			}
		}

		$status = $renderer->poll( $remote );
		if ( Status::DONE === $status->state ) {
			$old   = (array) ( Reels::state( $episode_id, $event_id )['media'] ?? array() );
			$media = Storage::store( $renderer->fetch( $remote ), $episode, $prepared );
			foreach ( array( 'attachment_id', 'subtitles_id' ) as $part ) {
				if ( ! empty( $old[ $part ] ) ) {
					wp_delete_attachment( (int) $old[ $part ], true );
				}
			}
			Reels::update(
				$episode_id,
				$event_id,
				array(
					'status'  => State::DONE,
					'media'   => $media,
					'error'   => '',
					'done_at' => time(),
				)
			);
			Jobs::complete( $job['id'], $job['claim_token'] );
			Log::add( 'episode', $episode_id, 'reel_rendered', Log::VIRTUAL, 0, array( 'event_id' => $event_id ) );
			/**
			 * Fires when a short video is in the library.
			 *
			 * @param int                 $episode_id Episode.
			 * @param int                 $event_id   Story.
			 * @param array<string,mixed> $media      attachment_id, subtitles_id, checksum.
			 */
			do_action( 'anh_reel_rendered', $episode_id, $event_id, $media );
			return;
		}
		if ( Status::FAILED === $status->state ) {
			throw new RenderException( $status->message ? $status->message : 'The renderer reports a failure.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output.
		}
		if ( Status::WAITING === $status->state ) {
			// The time limit counts working time only.
			Reels::update( $episode_id, $event_id, array( 'submitted_at' => time() ) );
			if ( ! $this->wait( $job, $status->message, false ) ) {
				$renderer->cancel( $remote );
			}
			return;
		}
		if ( time() - (int) ( $state['submitted_at'] ?? 0 ) > EpisodeRunner::timeout() ) {
			$renderer->cancel( $remote );
			throw new RenderException( 'The time limit is over.' );
		}
		Reels::update( $episode_id, $event_id, array( 'waiting_since' => 0 ) );
		Jobs::defer( $job['id'], $job['claim_token'], time() + self::POLL, $status->message );
	}

	/**
	 * Waiting without an attempt, but not for ever.
	 *
	 * @param array<string,mixed> $job    Job.
	 * @param string              $reason Why.
	 * @param bool                $queued Whether nothing has been submitted yet.
	 * @return bool False if it has waited too long and was given up.
	 */
	private function wait( array $job, string $reason, bool $queued = true ): bool {
		$episode_id = (int) $job['episode_id'];
		$event_id   = (int) ( $job['payload']['event_id'] ?? 0 );
		$since      = (int) ( Reels::state( $episode_id, $event_id )['waiting_since'] ?? 0 );
		if ( $since && time() - $since > self::MAX_WAITING ) {
			$this->failed( $job, 'Waited too long. ' . $reason, true );
			return false;
		}
		Reels::update(
			$episode_id,
			$event_id,
			array(
				'waiting_since' => $since ? $since : time(),
				// Shown on the reels page, so nobody waits for a video that cannot be made.
				'error'         => mb_substr( sanitize_text_field( $reason ), 0, 300 ),
			) + ( $queued ? array( 'status' => State::QUEUED ) : array() )
		);
		Jobs::defer( $job['id'], $job['claim_token'], time() + self::WAIT, mb_substr( sanitize_text_field( $reason ), 0, 300 ) );
		return true;
	}

	/**
	 * Counts a failed attempt.
	 *
	 * @param array<string,mixed> $job    Job.
	 * @param string              $reason Why.
	 * @param bool                $give_up No further attempt.
	 */
	private function failed( array $job, string $reason, bool $give_up = false ): void {
		$episode_id = (int) $job['episode_id'];
		$event_id   = (int) ( $job['payload']['event_id'] ?? 0 );
		$reason     = mb_substr( sanitize_text_field( $reason ), 0, 300 );
		$give_up    = $give_up || $job['attempts'] >= $job['max_attempts'];
		Jobs::fail( $job['id'], $job['claim_token'], $reason, self::RETRY, $give_up );
		Reels::update(
			$episode_id,
			$event_id,
			array(
				'status' => $give_up ? State::FAILED : State::QUEUED,
				'error'  => $reason,
			)
		);
		if ( $give_up ) {
			Log::add( 'episode', $episode_id, 'reel_failed', Log::VIRTUAL, 0, array( 'event_id' => $event_id, 'error' => $reason ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		}
	}
}
