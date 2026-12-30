<?php
/**
 * Works off the render jobs.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

use Autonewshost\Ai\Gateway;
use Autonewshost\Ai\Provider as Ai;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Rules;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Show\Template;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Submits, polls and fetches. A job that is still being worked on goes back to the queue
 * for a minute (without counting an attempt), so a lost worker never blocks it.
 *
 * Right before every step the episode has to be releasable: a deactivated show or
 * newsroom, a withdrawn approval or a later "false" verdict cancels the work.
 */
final class Runner {

	public const HOOK = 'anh_render';

	/**
	 * Failed attempts after which a renderer is not used again for this approval.
	 */
	public const ATTEMPTS_PER_RENDERER = 2;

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
		$gateway = Ai::get();
		return $source && $gateway ? new self( $source, $gateway ) : null;
	}

	/**
	 * Whether an episode may still be produced, see Approval\Engine::is_releasable().
	 *
	 * @param int $episode_id Episode.
	 */
	public function releasable( int $episode_id ): bool {
		return ( new Engine( $this->source, $this->gateway ) )->is_releasable( $episode_id );
	}

	/**
	 * Takes due jobs, one run at a time.
	 *
	 * @param int $max Most jobs in one run.
	 * @return int Jobs looked at.
	 */
	public function run( int $max = 10 ): int {
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! \WP_Upgrader::create_lock( self::HOOK, self::STALE ) ) {
			return 0;
		}
		$done = 0;
		try {
			Jobs::release_stale( self::STALE );
			Queue::catch_up();
			while ( $done < $max ) {
				$job = Jobs::claim( array( Queue::JOB ) );
				if ( ! $job ) {
					break;
				}
				++$done;
				try {
					$this->process( $job );
				} catch ( RenderLimit $limit ) {
					$this->wait( $job, $limit->getMessage() );
				} catch ( \Throwable $error ) {
					$this->failed_attempt( $job, $error->getMessage() ? $error->getMessage() : get_class( $error ) );
				}
			}
			/**
			 * Fires at the end of a run, while no other run can work on an episode.
			 *
			 * @param Runner $runner Runner.
			 */
			do_action( 'anh_render_run', $this );
		} finally {
			\WP_Upgrader::release_lock( self::HOOK );
		}
		return $done;
	}

	/**
	 * One step of one claimed job.
	 *
	 * @param array<string,mixed> $job Result of Jobs::claim().
	 */
	private function process( array $job ): void {
		$episode_id = (int) $job['episode_id'];
		$token      = (string) $job['claim_token'];
		$row        = Episodes::get( $episode_id );
		$state      = State::read( $episode_id );
		$key        = State::key( (string) ( $job['payload']['script_hash'] ?? '' ), (int) ( $job['payload']['approved_at'] ?? 0 ) );
		$current    = $row && State::key( $row['script_hash'], $row['approved_at'] ) === $key && ( $state['key'] ?? '' ) === $key;

		if ( $current && State::DONE === $state['status'] ) {
			Jobs::complete( $job['id'], $token );
			return;
		}
		$episode = $current ? Episode::load( $episode_id ) : null;
		$show    = $episode ? Template::get( $episode->show_id ) : array();
		if ( ! $show || ! $this->releasable( $episode_id ) ) {
			$this->cancel( $job, $current );
			return;
		}

		$renderers = Renderers::all( $show );
		$remote    = (string) $job['remote_id'];
		if ( '' === $remote ) {
			$submitted = $this->submit( $job, $episode, $show, $row['auto_approved'], $renderers );
			if ( ! $submitted ) {
				return;
			}
			list( $renderer, $remote ) = $submitted;
		} else {
			$renderer = $renderers[ (string) $job['renderer'] ] ?? null;
			if ( ! $renderer ) {
				throw new RenderException( 'The renderer is not available any more.' );
			}
		}
		$this->follow( $job, $renderer, $remote, $key );
	}

	/**
	 * Hands a job to the first renderer that can take it.
	 *
	 * @param array<string,mixed>    $job       Job.
	 * @param Episode                $episode   Episode.
	 * @param array<string,mixed>    $show      Show.
	 * @param bool                   $auto      Whether no person approved it.
	 * @param array<string,Renderer> $renderers Renderers.
	 * @return array{0:Renderer,1:string}|null Null if nothing was submitted.
	 * @throws RenderException If the renderer refuses the job.
	 */
	private function submit( array $job, Episode $episode, array $show, bool $auto, array $renderers ): ?array {
		foreach ( Rules::limits( $episode->show_id ) as $limit ) {
			// The number of episodes was already checked at the approval.
			if ( 'cost' === $limit->rule && ! $limit->ok ) {
				if ( time() - (int) $job['created_at'] > self::MAX_WAITING ) {
					$this->give_up( $job, 'Waited too long. limit: cost' );
					return null;
				}
				$tomorrow = ( new \DateTimeImmutable( 'tomorrow', wp_timezone() ) )->getTimestamp();
				Jobs::defer( $job['id'], $job['claim_token'], $tomorrow, 'limit: cost' );
				return null;
			}
		}
		$tries    = (array) ( State::read( $episode->id )['tries'] ?? array() );
		$renderer = null;
		$usable   = 0;
		$failed   = 0;
		$reasons  = array();
		foreach ( $renderers as $id => $candidate ) {
			if ( ( $tries[ $id ] ?? 0 ) >= self::ATTEMPTS_PER_RENDERER ) {
				++$failed;
				continue;
			}
			if ( ! self::suits( $candidate, $episode ) ) {
				$reasons[] = $id . ': only makes episodes with one speaker';
				continue;
			}
			++$usable;
			$available = $candidate->available();
			if ( $available->ok ) {
				$renderer = $candidate;
				break;
			}
			$reasons[] = $id . ': ' . $available->reason;
		}
		if ( ! $renderer ) {
			if ( $failed && ! $usable ) {
				$this->give_up( $job, 'All renderers have failed.' );
			} else {
				$this->wait( $job, $reasons ? implode( '; ', $reasons ) : 'No renderer is set up.' );
			}
			return null;
		}

		$now     = time();
		$upload  = $renderer instanceof UploadRenderer;
		$secret  = $upload ? wp_generate_password( 48, false ) : '';
		$url     = $upload ? rest_url( Upload::NAMESPACE . '/job/' . $job['id'] . '/result' ) : '';
		$prepare = ( new JobFactory( $this->source ) )->build( $job['id'], $episode, $show, $auto, $url, $secret );
		if ( $prepare->co_presenters && count( array_unique( array_column( $prepare->people(), 'voice' ) ) ) < 2 ) {
			Log::add( 'episode', $episode->id, 'render_one_voice', Log::VIRTUAL, 0, array( 'speakers' => count( $prepare->people() ) ) );
		}
		// Stored before the work starts, so that a fast upload finds its token.
		State::update(
			$episode->id,
			array(
				'status'        => State::RUNNING,
				'renderer'      => $renderer->id(),
				'submitted_at'  => $now,
				'waiting_since' => 0,
				'token_hash'    => $secret ? hash( 'sha256', $secret ) : '',
				'token_expires' => $secret ? $now + self::timeout() : 0,
				'progress'      => 0,
			)
		);
		try {
			$remote = $renderer->submit( $prepare );
			if ( '' === $remote ) {
				throw new RenderException( 'The renderer returned no id.' );
			}
		} catch ( RenderLimit $limit ) {
			State::update( $episode->id, array( 'token_hash' => '' ) );
			throw $limit;
		} catch ( \Throwable $error ) {
			State::update( $episode->id, array( 'token_hash' => '' ) );
			// It turned out to be missing, which is not a failure: the next renderer takes the job now.
			if ( ! $renderer->available()->ok ) {
				return $this->submit( $job, $episode, $show, $auto, $renderers );
			}
			$this->failed_attempt( $job, $error->getMessage() ? $error->getMessage() : get_class( $error ) );
			return null;
		}
		if ( ! Jobs::set_remote( $job['id'], $job['claim_token'], $renderer->id(), $remote ) ) {
			$renderer->cancel( $remote );
			return null;
		}
		return array( $renderer, $remote );
	}

	/**
	 * Whether a renderer can make this episode: several speakers need SeveralSpeakers.
	 *
	 * @param Renderer     $renderer Renderer.
	 * @param Episode|null $episode  Episode.
	 */
	private static function suits( Renderer $renderer, ?Episode $episode ): bool {
		return $renderer instanceof SeveralSpeakers || count( $episode?->script?->speakers() ?? array() ) < 2;
	}

	/**
	 * Asks for the state of submitted work and takes the result.
	 *
	 * @param array<string,mixed> $job      Job.
	 * @param Renderer            $renderer Renderer of the job.
	 * @param string              $remote   Id there.
	 * @param string              $key      Approval of the job.
	 * @throws RenderException|RenderLimit If the attempt has failed or has to wait.
	 */
	private function follow( array $job, Renderer $renderer, string $remote, string $key ): void {
		$episode_id = (int) $job['episode_id'];
		// An upload may have arrived in the meantime.
		if ( State::DONE === ( State::read( $episode_id )['status'] ?? '' ) ) {
			Jobs::complete( $job['id'], $job['claim_token'] );
			return;
		}
		$status = $renderer->poll( $remote );
		if ( Status::DONE === $status->state ) {
			Delivery::accept( $renderer->fetch( $remote ), $episode_id, $key );
			if ( State::DONE === ( State::read( $episode_id )['status'] ?? '' ) ) {
				Jobs::complete( $job['id'], $job['claim_token'] );
			} else {
				Jobs::defer( $job['id'], $job['claim_token'], time() + self::POLL, 'storing' );
			}
			return;
		}
		if ( Status::FAILED === $status->state ) {
			throw new RenderException( $status->message ? $status->message : 'The renderer reports a failure.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output.
		}
		$state = State::read( $episode_id );
		$now   = time();
		if ( Status::WAITING === $status->state ) {
			$since = (int) ( $state['waiting_since'] ?? 0 );
			if ( $since && $now - $since > self::MAX_WAITING ) {
				$renderer->cancel( $remote );
				$this->give_up( $job, 'Waited too long. ' . $status->message );
				return;
			}
			// The time limit counts working time only.
			State::update(
				$episode_id,
				array(
					'waiting_since' => $since ? $since : $now,
					'submitted_at'  => $now,
					'token_expires' => empty( $state['token_hash'] ) ? 0 : $now + self::timeout(),
				)
			);
			Jobs::defer( $job['id'], $job['claim_token'], $now + self::WAIT, $status->message );
			return;
		}
		$progress = min( 100, max( 0, $status->progress ) );
		// Work that gets on may take longer. An upload keeps its limit, as its token does.
		$grown = $progress > (int) ( $state['progress'] ?? 0 ) && ! $renderer instanceof UploadRenderer;
		if ( ! $grown && $now - (int) ( $state['submitted_at'] ?? 0 ) > self::timeout() ) {
			$renderer->cancel( $remote );
			throw new RenderException( 'The time limit is over.' );
		}
		State::update(
			$episode_id,
			array(
				'progress'      => $progress,
				'waiting_since' => 0,
			) + ( $grown ? array( 'submitted_at' => $now ) : array() )
		);
		Jobs::defer( $job['id'], $job['claim_token'], $now + self::POLL, $status->message );
	}

	/**
	 * Waiting without an attempt, but not for ever.
	 *
	 * @param array<string,mixed> $job    Job.
	 * @param string              $reason Why.
	 */
	private function wait( array $job, string $reason ): void {
		$episode_id = (int) $job['episode_id'];
		$since      = (int) ( State::read( $episode_id )['waiting_since'] ?? 0 );
		if ( $since && time() - $since > self::MAX_WAITING ) {
			$this->give_up( $job, 'Waited too long. ' . $reason );
			return;
		}
		State::update( $episode_id, array( 'waiting_since' => $since ? $since : time() ) );
		Jobs::defer( $job['id'], $job['claim_token'], time() + self::WAIT, self::short( $reason ) );
	}

	/**
	 * Counts a failure against the renderer; gives up when none is left.
	 *
	 * @param array<string,mixed> $job    Job.
	 * @param string              $reason Why.
	 */
	private function failed_attempt( array $job, string $reason ): void {
		$episode_id = (int) $job['episode_id'];
		$state      = State::read( $episode_id );
		if ( State::DONE === ( $state['status'] ?? '' ) ) {
			Jobs::complete( $job['id'], $job['claim_token'] );
			return;
		}
		$renderer = (string) ( $state['renderer'] ?? $job['renderer'] );
		$tries    = (array) ( $state['tries'] ?? array() );
		if ( '' !== $renderer ) {
			$tries[ $renderer ] = ( $tries[ $renderer ] ?? 0 ) + 1;
		}
		$show    = Template::get( (int) ( Episodes::get( $episode_id )['show_id'] ?? 0 ) );
		$episode = Episode::load( $episode_id );
		$left    = array_filter(
			Renderers::all( $show ),
			static fn( Renderer $r ): bool => ( $tries[ $r->id() ] ?? 0 ) < self::ATTEMPTS_PER_RENDERER && self::suits( $r, $episode )
		);
		State::update(
			$episode_id,
			array(
				'status'     => State::QUEUED,
				'tries'      => $tries,
				'token_hash' => '',
				'error'      => self::short( $reason ),
			)
		);
		if ( ! $left || $job['attempts'] >= $job['max_attempts'] ) {
			$this->give_up( $job, $reason );
			return;
		}
		Jobs::fail( $job['id'], $job['claim_token'], self::short( $reason ), self::RETRY );
	}

	/**
	 * No further attempt. A new approval starts over.
	 *
	 * @param array<string,mixed> $job    Job.
	 * @param string              $reason Why.
	 */
	private function give_up( array $job, string $reason ): void {
		$episode_id = (int) $job['episode_id'];
		$reason     = self::short( $reason );
		Jobs::fail( $job['id'], $job['claim_token'], $reason, 0, true );
		State::update(
			$episode_id,
			array(
				'status'     => State::FAILED,
				'token_hash' => '',
				'error'      => $reason,
			)
		);
		Log::add( 'episode', $episode_id, 'render_failed', Log::VIRTUAL, 0, array( 'error' => $reason ) );
		/**
		 * Fires when an approved episode cannot be rendered.
		 *
		 * @param int    $episode_id Episode.
		 * @param string $reason     Last error.
		 */
		do_action( 'anh_episode_render_failed', $episode_id, $reason );
	}

	/**
	 * The work is not wanted any more.
	 *
	 * @param array<string,mixed> $job     Job.
	 * @param bool                $current Whether the state belongs to this job.
	 */
	private function cancel( array $job, bool $current ): void {
		$remote = (string) $job['remote_id'];
		if ( '' !== $remote ) {
			$renderer = Renderers::all()[ (string) $job['renderer'] ] ?? null;
			try {
				$renderer?->cancel( $remote );
			} catch ( \Throwable $error ) {
				unset( $error ); // Best effort; the job is closed either way.
			}
		}
		Jobs::cancel( $job['id'] );
		if ( $current ) {
			State::update(
				(int) $job['episode_id'],
				array(
					'status'     => State::CANCELLED,
					'token_hash' => '',
				)
			);
		}
		Log::add( 'episode', (int) $job['episode_id'], 'render_cancelled', Log::VIRTUAL );
	}

	/**
	 * Seconds one attempt may take.
	 */
	public static function timeout(): int {
		/**
		 * Filters the time limit of one render attempt.
		 *
		 * @param int $seconds Default two hours.
		 */
		return max( 60, (int) apply_filters( 'anh_render_timeout', 2 * HOUR_IN_SECONDS ) );
	}

	/**
	 * A message of reasonable length.
	 *
	 * @param string $text Message.
	 */
	private static function short( string $text ): string {
		return mb_substr( sanitize_text_field( $text ), 0, 300 );
	}
}
