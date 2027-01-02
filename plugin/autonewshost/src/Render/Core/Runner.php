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
use Autonewshost\Approval\Videos;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Local\LocalRenderer;
use Autonewshost\Render\OpenHands\Renderer as OpenHandsRenderer;
use Autonewshost\Show\Breaking;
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
					if ( ! $this->pass_on( $job, $limit->getMessage() ) ) {
						$this->wait( $job, $limit->getMessage(), $limit->delay() );
					}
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

		$renderers = self::order( $episode, $show );
		$remote    = (string) $job['remote_id'];
		if ( '' === $remote ) {
			if ( ! $this->videos_ready( $job, $episode, $show ) ) {
				return;
			}
			$submitted = $this->submit( $job, $episode, $show, $row['auto_approved'], $renderers );
			if ( ! $submitted ) {
				return;
			}
			list( $renderer, $remote ) = $submitted;
		} else {
			// A job that runs is finished on its way, even if the way was deselected meanwhile.
			$renderer = Renderers::all()[ (string) $job['renderer'] ] ?? null;
			if ( ! $renderer ) {
				throw new RenderException( 'The renderer is not available any more.' );
			}
		}
		$this->follow( $job, $renderer, $remote, $key );
	}

	/**
	 * The last look at the own videos before anything is ordered. An episode without them passes.
	 *
	 * @param array<string,mixed> $job     Job.
	 * @param Episode             $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 * @return bool False if the job waits, or ended because the episode has a new version.
	 */
	private function videos_ready( array $job, Episode $episode, array $show ): bool {
		if ( ! $episode->script?->videos() ) {
			return true;
		}
		if ( ( new Engine( $this->source, $this->gateway ) )->renew_videos( $episode->id ) ) {
			// Its approval, by the rules or by a person, adds a job of its own.
			$this->cancel( $job, false );
			return false;
		}
		$wait = Videos::waiting( Videos::problems( $episode, $show, true ) );
		if ( $wait ) {
			$this->wait( $job, Videos::reason( $wait ) );
			return false;
		}
		return true;
	}

	/**
	 * Hands a job to the first renderer that can take it.
	 *
	 * Breaking news never waits here: whoever cannot take the job now is passed over.
	 *
	 * @param array<string,mixed>    $job       Job.
	 * @param Episode                $episode   Episode.
	 * @param array<string,mixed>    $show      Show.
	 * @param bool                   $auto      Whether no person approved it.
	 * @param array<string,Renderer> $renderers Renderers.
	 * @return array{0:Renderer,1:string}|null Null if nothing was submitted.
	 * @throws RenderException If the renderer refuses the job.
	 * @throws RenderLimit     If the job has to wait.
	 */
	private function submit( array $job, Episode $episode, array $show, bool $auto, array $renderers ): ?array {
		$breaking = Breaking::applies( $show );
		foreach ( Rules::limits( $episode->show_id ) as $limit ) {
			// The number of episodes was already checked at the approval.
			if ( 'cost' === $limit->rule && ! $limit->ok ) {
				if ( $breaking && ( $renderers[ LocalRenderer::ID ] ?? null )?->available()->ok ) {
					// This server costs nothing.
					$renderers = array( LocalRenderer::ID => $renderers[ LocalRenderer::ID ] );
					continue;
				}
				if ( time() - (int) $job['created_at'] > self::patience( $breaking ) ) {
					$this->give_up( $job, 'Waited too long. limit: cost' );
					return null;
				}
				if ( $breaking ) {
					Fallback::now( $episode->id, 'limit: cost' );
				}
				$tomorrow = ( new \DateTimeImmutable( 'tomorrow', wp_timezone() ) )->getTimestamp();
				Jobs::defer( $job['id'], $job['claim_token'], $tomorrow, 'limit: cost' );
				return null;
			}
		}
		$state    = State::read( $episode->id );
		$tries    = (array) ( $state['tries'] ?? array() );
		$passed   = (array) ( $state['passed'] ?? array() );
		$renderer = null;
		$waitable = false; // Somebody who has not failed may still do it.
		$failed   = 0;
		$reasons  = array();
		// For breaking news anybody takes over, else only who may do so for missing credit.
		$next = $breaking || ! $passed ? $renderers : self::behind( (string) array_key_first( $passed ), $show );
		foreach ( $renderers as $id => $candidate ) {
			if ( ( $tries[ $id ] ?? 0 ) >= self::ATTEMPTS_PER_RENDERER ) {
				++$failed;
				continue;
			}
			if ( ! self::suits( $candidate, $episode ) ) {
				$reasons[] = $id . ( self::speaks( $candidate, $episode ) ? ': cannot show own videos' : ': only makes episodes with one speaker' );
				continue;
			}
			$refused = self::refuses( $candidate, $episode );
			if ( '' !== $refused ) {
				$waitable = true;
				array_unshift( $reasons, Videos::WAITS . ': ' . $id . ': ' . $refused );
				continue;
			}
			if ( isset( $passed[ $id ] ) ) {
				$waitable = true;
				// First, as Startbild\Production finds waiting episodes by the beginning.
				array_unshift( $reasons, $passed[ $id ] );
				continue;
			}
			if ( ! isset( $next[ $id ] ) ) {
				continue;
			}
			$available = $candidate->available();
			if ( $available->ok ) {
				$renderer = $candidate;
				break;
			}
			$reasons[] = $id . ': ' . $available->reason;
		}
		if ( ! $renderer ) {
			// After a failure nobody waits days for a way that is not there.
			if ( $failed && ! $waitable ) {
				$this->give_up( $job, trim( 'All renderers have failed. ' . ( $state['error'] ?? '' ) ) );
			} else {
				$this->wait( $job, $reasons ? implode( '; ', $reasons ) : 'No renderer is set up.' );
			}
			return null;
		}

		$now    = time();
		$upload = $renderer instanceof UploadRenderer;
		$secret = $upload ? wp_generate_password( 48, false ) : '';
		$url    = $upload ? rest_url( Upload::NAMESPACE . '/job/' . $job['id'] . '/result' ) : '';
		try {
			// Breaking news: only the avatar service needs start pictures, the others do without.
			$prepare = ( new JobFactory( $this->source ) )->build( $job['id'], $episode, $show, $auto, $url, $secret, ! $breaking || $renderer instanceof TalkRenderer );
		} catch ( RenderLimit $limit ) {
			if ( ! $breaking ) {
				throw $limit;
			}
			self::pass_over( $episode->id, $renderer, $limit->getMessage() );
			return $this->submit( $job, $episode, $show, $auto, $renderers );
		}
		if ( $prepare->co_presenters && count( array_unique( array_column( $prepare->people(), 'voice' ) ) ) < 2 ) {
			Log::add( 'episode', $episode->id, 'render_one_voice', Log::VIRTUAL, 0, array( 'speakers' => count( $prepare->people() ) ) );
		}
		// Stored before the work starts, so that a fast upload finds its token.
		State::update(
			$episode->id,
			array(
				'status'        => State::RUNNING,
				'renderer'      => $renderer->id(),
				// The models of this order, so that the episode can name them (issue #589, point 8).
				'models'        => $prepare->models,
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
			State::update(
				$episode->id,
				array(
					'token_hash'    => '',
					'waiting_since' => (int) ( $state['waiting_since'] ?? 0 ), // It goes on waiting, but not for ever.
				)
			);
			if ( $breaking ) {
				self::pass_over( $episode->id, $renderer, $limit->getMessage() );
				return $this->submit( $job, $episode, $show, $auto, $renderers );
			}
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
	 * The renderers for an episode, the preferred one first. For breaking news those who have
	 * failed already come last, so that every way is tried once before one is tried again.
	 *
	 * @param Episode|null        $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 * @return array<string,Renderer>
	 */
	public static function order( ?Episode $episode, array $show ): array {
		$renderers = Renderers::all( $show );
		if ( $episode && Breaking::applies( $show ) ) {
			$tries = (array) ( State::read( $episode->id )['tries'] ?? array() );
			uksort( $renderers, static fn( string $a, string $b ): int => ( $tries[ $a ] ?? 0 ) <=> ( $tries[ $b ] ?? 0 ) );
		}
		return $renderers;
	}

	/**
	 * Whether a renderer that has not been tried yet could take an episode right now.
	 *
	 * @param Episode|null        $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 * @param string              $but     Renderer that does not count.
	 * @param bool                $behind  Whether only those behind it count, see behind().
	 */
	private static function another( ?Episode $episode, array $show, string $but = '', bool $behind = false ): bool {
		$state = $episode ? State::read( $episode->id ) : array();
		foreach ( $behind ? self::behind( $but, $show ) : Renderers::all( $show ) as $id => $renderer ) {
			if ( $id !== $but && empty( $state['tries'][ $id ] ) && ! isset( $state['passed'][ $id ] ) && self::suits( $renderer, $episode ) && '' === self::refuses( $renderer, $episode ) && $renderer->available()->ok ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Who may take over from a renderer without credit: whoever comes after it and makes the
	 * wanted format. Those before it, such as the avatar service, were passed over for a reason
	 * and might cost money, so they do not get a second chance through this.
	 *
	 * @param string              $id   Renderer without credit.
	 * @param array<string,mixed> $show Show.
	 * @return array<string,Renderer>
	 */
	private static function behind( string $id, array $show ): array {
		$renderers = Renderers::all( $show );
		$place     = array_search( $id, array_keys( $renderers ), true );
		$format    = JobFactory::format( $show );
		return array_filter(
			false === $place ? array() : array_slice( $renderers, $place + 1, null, true ),
			static fn( Renderer $renderer ): bool => in_array( $format, $renderer->available()->formats, true )
		);
	}

	/**
	 * Notes that a renderer has to wait and another one makes the episode.
	 *
	 * @param int      $episode_id Episode.
	 * @param Renderer $renderer   Renderer.
	 * @param string   $reason     What it waits for.
	 */
	private static function pass_over( int $episode_id, Renderer $renderer, string $reason ): void {
		$passed = (array) ( State::read( $episode_id )['passed'] ?? array() );
		State::update(
			$episode_id,
			array(
				'status' => State::QUEUED,
				'passed' => array( $renderer->id() => self::short( $reason ) ) + $passed,
			)
		);
		Log::add( 'episode', $episode_id, 'render_passed_on', Log::VIRTUAL, 0, array( 'renderer' => $renderer->id(), 'reason' => self::short( $reason ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	}

	/**
	 * Takes the job away from a renderer that has to wait, if another one can make the episode
	 * right now: for breaking news always, else only if the renderer has no credit, see behind().
	 * What was paid is not ordered again (Avatar\Production::refuse()).
	 *
	 * @param array<string,mixed> $job       Job.
	 * @param string              $reason    What it waits for.
	 * @param bool                $no_credit Whether it waits for credit.
	 * @return bool False if the job has to wait.
	 */
	private function pass_on( array $job, string $reason, bool $no_credit = false ): bool {
		$episode_id = (int) $job['episode_id'];
		$state      = State::read( $episode_id );
		$breaking   = Fallback::applies( $episode_id );
		$episode    = $breaking || $no_credit ? Episode::load( $episode_id ) : null;
		$show       = $episode ? Template::get( $episode->show_id ) : array();
		$renderer   = $show ? Renderers::all( $show )[ (string) ( $state['renderer'] ?? '' ) ] ?? null : null;
		if ( ! $renderer || ! self::another( $episode, $show, $renderer->id(), ! $breaking ) ) {
			return false;
		}
		$remote = (string) ( Jobs::get( (int) $job['id'] )['remote_id'] ?? '' );
		if ( '' !== $remote ) {
			$renderer->cancel( $remote );
		}
		self::pass_over( $episode_id, $renderer, $reason );
		State::update( $episode_id, array( 'token_hash' => '' ) );
		Jobs::fail( $job['id'], $job['claim_token'], self::short( $reason ), 0 );
		return true;
	}

	/**
	 * Seconds after which waiting ends.
	 *
	 * @param bool $breaking Whether it is breaking news, which gets stale sooner.
	 */
	private static function patience( bool $breaking ): int {
		return $breaking ? DAY_IN_SECONDS : self::MAX_WAITING;
	}

	/**
	 * Whether a renderer can make this episode: several speakers need SeveralSpeakers, own
	 * videos ShowsVideos.
	 *
	 * @param Renderer     $renderer Renderer.
	 * @param Episode|null $episode  Episode.
	 */
	public static function suits( Renderer $renderer, ?Episode $episode ): bool {
		return self::speaks( $renderer, $episode ) && ( $renderer instanceof ShowsVideos || ! $episode?->script?->videos() );
	}

	/**
	 * Why a renderer cannot take the own videos of an episode now.
	 *
	 * @param Renderer     $renderer Renderer that suits().
	 * @param Episode|null $episode  Episode.
	 * @return string Reason, empty if it can.
	 */
	public static function refuses( Renderer $renderer, ?Episode $episode ): string {
		$videos = $episode?->script?->videos() ?? array();
		return $videos && $renderer instanceof ShowsVideos ? $renderer->refuses_videos( array_column( $videos, 'video' ) ) : '';
	}

	/**
	 * Whether a renderer has voices enough for an episode.
	 *
	 * @param Renderer     $renderer Renderer.
	 * @param Episode|null $episode  Episode.
	 */
	private static function speaks( Renderer $renderer, ?Episode $episode ): bool {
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
			if ( Status::NO_CREDIT === $status->cause && ! Fallback::applies( $episode_id ) && $this->pass_on( $job, $status->message, true ) ) {
				return;
			}
			$reason = $status->message ? $status->message : 'The renderer reports a failure.';
			if ( Status::NO_ANSWER === $status->cause ) {
				$this->failed_attempt( $job, $reason, true );
				return;
			}
			throw new RenderException( $reason ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output.
		}
		$state = State::read( $episode_id );
		$now   = time();
		if ( Status::WAITING === $status->state ) {
			if ( $this->pass_on( $job, $status->message, Status::NO_CREDIT === $status->cause ) ) {
				return;
			}
			$breaking = Fallback::applies( $episode_id );
			if ( $breaking ) {
				Fallback::now( $episode_id, self::short( $status->message ) );
			}
			$since = (int) ( $state['waiting_since'] ?? 0 );
			if ( $since && $now - $since > self::patience( $breaking ) ) {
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
			$this->failed_attempt( $job, 'The time limit is over.', OpenHandsRenderer::ID === $renderer->id() );
			return;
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
	 * @param int                 $delay  Seconds until the next attempt, 0 for the usual waiting time.
	 */
	private function wait( array $job, string $reason, int $delay = 0 ): void {
		$episode_id = (int) $job['episode_id'];
		$since      = (int) ( State::read( $episode_id )['waiting_since'] ?? 0 );
		$breaking   = Fallback::applies( $episode_id );
		if ( $since && time() - $since > self::patience( $breaking ) ) {
			$this->give_up( $job, 'Waited too long. ' . $reason );
			return;
		}
		if ( $breaking ) {
			Fallback::now( $episode_id, self::short( $reason ) );
		}
		State::update(
			$episode_id,
			array(
				'passed'        => array(), // The next attempt asks everybody again.
				'waiting_since' => $since ? $since : time(),
			)
		);
		Jobs::defer( $job['id'], $job['claim_token'], time() + ( $delay > 0 ? $delay : self::WAIT ), self::short( $reason ) );
	}

	/**
	 * Counts a failure against the renderer; gives up when none is left that could work now.
	 *
	 * @param array<string,mixed> $job       Job.
	 * @param string              $reason    Why.
	 * @param bool                $no_answer Whether the renderer never answered: it is not asked again
	 *                                       if this server can make the episode instead, which costs nothing.
	 */
	private function failed_attempt( array $job, string $reason, bool $no_answer = false ): void {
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
		$handed  = $no_answer && '' !== $renderer && self::free_way( $episode, $show, $renderer, $tries );
		if ( $handed ) {
			$tries[ $renderer ] = self::ATTEMPTS_PER_RENDERER;
			Log::add( 'episode', $episode_id, 'render_passed_on', Log::VIRTUAL, 0, array( 'renderer' => $renderer, 'reason' => self::short( $reason ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		}
		$left = array_filter(
			Renderers::all( $show ),
			static fn( Renderer $r ): bool => ( $tries[ $r->id() ] ?? 0 ) < self::ATTEMPTS_PER_RENDERER && self::suits( $r, $episode ) && $r->available()->ok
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
		$retry = $handed ? 0 : self::RETRY;
		if ( Breaking::applies( $show ) ) {
			if ( self::another( $episode, $show ) ) {
				$retry = 0;
			} else {
				Fallback::now( $episode_id, self::short( $reason ) );
			}
		}
		Jobs::fail( $job['id'], $job['claim_token'], self::short( $reason ), $retry );
	}

	/**
	 * Whether this server, which costs nothing, can take over from a renderer in the wanted format.
	 *
	 * @param Episode|null        $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 * @param string              $from    Renderer that does not answer.
	 * @param array<string,int>   $tries   Failures by renderer.
	 */
	private static function free_way( ?Episode $episode, array $show, string $from, array $tries ): bool {
		$local = Renderers::all( $show )[ LocalRenderer::ID ] ?? null;
		if ( ! $local || LocalRenderer::ID === $from || ( $tries[ LocalRenderer::ID ] ?? 0 ) >= self::ATTEMPTS_PER_RENDERER
			|| ! self::suits( $local, $episode ) || '' !== self::refuses( $local, $episode ) ) {
			return false;
		}
		$available = $local->available();
		return $available->ok && in_array( JobFactory::format( $show ), $available->formats, true );
	}

	/**
	 * No further attempt. A new approval or Queue::retry() starts over.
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
		if ( Fallback::applies( $episode_id ) ) {
			Fallback::now( $episode_id, $reason );
		}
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
