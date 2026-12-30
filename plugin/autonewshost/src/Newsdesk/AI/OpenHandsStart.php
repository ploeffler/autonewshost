<?php
/**
 * First session of OpenHands in short steps, so that a page can show how far it is.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\AI;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\StatusStore;

defined( 'ABSPATH' ) || exit;

/**
 * Sandbox, base session, first answer. Each call of advance() sends at most a few short requests
 * under a lock and stores what came of it, so reloading or clicking twice never starts a second
 * session. Never runs while there is a session: a rebuild needs its confirmation.
 */
final class OpenHandsStart {

	/** State: connection, step, busy, sandbox, task, conversation, until, tries, error. */
	public const OPTION = 'anh_nd_openhands_setup';

	private const LOCK     = 'anh_nd_openhands_setup';
	private const LOCK_FOR = 150;

	/** How long the first answer of the model may take before the page stops waiting for it. */
	private const ANSWER = 120;

	/**
	 * Plans the start, or another try after a failed one: the first one goes on with what is
	 * there, the next one starts afresh.
	 *
	 * @param Connection $c Connection with an accepted key.
	 */
	public static function begin( Connection $c ): void {
		if ( ! self::lock() ) {
			return; // It is being worked on.
		}
		$state = self::state();
		if ( ! self::has_session() && ( null === $state || 'failed' === $state['step'] || $state['connection'] !== $c->id ) ) {
			$same  = null !== $state && $state['connection'] === $c->id;
			$tries = $same ? $state['tries'] + 1 : 0;
			$keep  = 1 === $tries % 2;
			self::save(
				array(
					'connection' => $c->id,
					'step'       => $keep && '' !== $state['task'] ? 'task' : 'session',
					'sandbox'    => $keep ? $state['sandbox'] : '',
					'task'       => $keep ? $state['task'] : '',
					'until'      => OpenHands::now() + ( new OpenHands( $c ) )->start_timeout(),
					'tries'      => $tries,
				)
			);
		}
		self::unlock();
	}

	/**
	 * Does the next step.
	 *
	 * @return array{running:bool,failed:bool,step:int,text:string} See view().
	 */
	public static function advance(): array {
		if ( self::lock() ) {
			try {
				self::step();
			} finally {
				self::unlock();
			}
		}
		return self::view();
	}

	/**
	 * Does all steps and waits in between, for browsers without scripts.
	 *
	 * @return array{running:bool,failed:bool,step:int,text:string} See view().
	 */
	public static function run(): array {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 900 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged -- waits for an external agent.
		}
		$end  = OpenHands::now() + 840;
		$view = self::view();
		while ( $view['running'] && OpenHands::now() < $end ) {
			$view = self::advance();
			if ( $view['running'] ) {
				OpenHands::pause( 3 );
			}
		}
		return $view;
	}

	/**
	 * Builds a new session in place of the current one, after the confirmation.
	 *
	 * @param Connection $c Connection.
	 * @return array{sandbox_id:string,conversation_id:string}
	 * @throws AiException On failure, or if a start is already running.
	 */
	public static function rebuild( Connection $c ): array {
		$provider = new OpenHands( $c );
		if ( ! self::lock( $provider->start_timeout() + self::LOCK_FOR ) ) {
			throw new AiException( esc_html__( 'OpenHands: a start is already running. Please wait a moment.', 'autonewshost' ) );
		}
		try {
			$result = $provider->initialize();
			self::forget();
			return $result;
		} finally {
			self::unlock();
		}
	}

	/**
	 * How far the start is.
	 *
	 * @return array{running:bool,failed:bool,step:int,text:string} Step 1 to 3, 0 if none runs.
	 */
	public static function view(): array {
		$state = self::state();
		$step  = 0;
		$text  = self::has_session() ? '' : __( 'OpenHands is not prepared yet: press "Initialize".', 'autonewshost' );
		if ( $state && 'failed' === $state['step'] ) {
			$text = $state['error'];
		} elseif ( $state && 'answer' === $state['step'] ) {
			$step = 3;
			$text = __( 'OpenHands is being prepared, step 3 of 3: waiting for the first answer of the model.', 'autonewshost' );
		} elseif ( $state && '' !== $state['sandbox'] ) {
			$step = 2;
			$text = __( 'OpenHands is being prepared, step 2 of 3: the base session starts. This can take a few minutes.', 'autonewshost' );
		} elseif ( $state ) {
			$step = 1;
			$text = __( 'OpenHands is being prepared, step 1 of 3: creating the sandbox.', 'autonewshost' );
		}
		return array(
			'running' => $step > 0,
			'failed'  => $state && 'failed' === $state['step'],
			'step'    => $step,
			'text'    => $text,
		);
	}

	/**
	 * Forgets a start, for example with its connection.
	 *
	 * @param string $connection Only one of this connection; empty for any.
	 */
	public static function forget( string $connection = '' ): void {
		$state = self::state();
		if ( $state && ( '' === $connection || $state['connection'] === $connection ) ) {
			delete_option( self::OPTION );
		}
	}

	/**
	 * One step, under the lock.
	 */
	private static function step(): void {
		$state = self::state();
		if ( ! $state || 'failed' === $state['step'] ) {
			return;
		}
		$c = Repository::get( $state['connection'] );
		if ( ! $c || OpenHands::id() !== $c->driver || ( self::has_session() && 'answer' !== $state['step'] ) ) {
			delete_option( self::OPTION );
			return;
		}
		$provider = new OpenHands( $c );
		if ( 'answer' === $state['step'] ) {
			self::await_answer( $provider, $state );
			return;
		}
		try {
			if ( $state['busy'] ) { // The process that sent the request is gone, and nobody knows what came of it.
				throw new AiException( esc_html__( 'OpenHands: the start was interrupted. Please try again.', 'autonewshost' ) );
			}
			if ( '' !== $state['task'] ) {
				$start = $provider->read_start( $state['task'] );
			} else {
				self::save( array( 'busy' => true ) + $state );
				if ( '' === $state['sandbox'] ) {
					$state['sandbox'] = $provider->create_sandbox();
					self::save( $state );
					return;
				}
				$start          = $provider->start_anchor( $state['sandbox'] );
				$state['task']  = (string) ( $start['id'] ?? '' );
				$state['until'] = OpenHands::now() + $provider->start_timeout();
			}
			$conversation = OpenHands::conversation_id_from_start( $start );
			if ( '' === $conversation ) {
				try {
					OpenHands::check_start( $start, '' === $state['task'] );
				} catch ( AiException $e ) {
					$state['task'] = ''; // Nothing more comes of it.
					throw $e;
				}
				if ( OpenHands::now() > $state['until'] ) {
					OpenHands::check_start( array(), true );
				}
				self::save( $state );
				return;
			}
		} catch ( AiException $e ) {
			self::save(
				array(
					'step'  => 'failed',
					'busy'  => false,
					'error' => $e->getMessage(),
				) + $state
			);
			return;
		}
		self::save(
			array(
				'step'         => 'answer',
				'conversation' => $conversation,
				'until'        => OpenHands::now() + self::ANSWER,
			) + $state
		);
		try {
			$provider->adopt( $state['sandbox'], $conversation );
		} catch ( AiException $e ) {
			unset( $e ); // Only the address for the browser is missing.
		}
		StatusStore::forget( $c->id );
	}

	/**
	 * Waits for the first answer, which shows that the model works. The session is there already.
	 *
	 * @param OpenHands           $provider Provider.
	 * @param array<string,mixed> $state    State.
	 */
	private static function await_answer( OpenHands $provider, array $state ): void {
		$error = null;
		try {
			$error = $provider->anchor_error( $state['conversation'] );
		} catch ( AiException $e ) {
			unset( $e ); // Not reached: asked again until the time is over.
		}
		if ( null === $error && OpenHands::now() <= $state['until'] ) {
			return;
		}
		if ( $error ) {
			update_option( OpenHands::OPT_TROUBLE, $error, false );
		}
		delete_option( self::OPTION );
	}

	/**
	 * Whether there is a session.
	 */
	private static function has_session(): bool {
		return '' !== (string) get_option( OpenHands::OPT_CONVERSATION, '' );
	}

	/**
	 * Stored state with all fields.
	 *
	 * @return array{connection:string,step:string,busy:bool,sandbox:string,task:string,conversation:string,until:int,tries:int,error:string}|null
	 */
	private static function state(): ?array {
		$state = get_option( self::OPTION );
		return is_array( $state ) ? $state : null;
	}

	/**
	 * Stores the state.
	 *
	 * @param array<string,mixed> $state State.
	 */
	private static function save( array $state ): void {
		update_option(
			self::OPTION,
			$state + array(
				'connection'   => '',
				'step'         => 'session',
				'busy'         => false,
				'sandbox'      => '',
				'task'         => '',
				'conversation' => '',
				'until'        => 0,
				'tries'        => 0,
				'error'        => '',
			),
			false
		);
	}

	/**
	 * Takes the lock and drops what this request read before it.
	 *
	 * @param int $seconds After this time the lock of a dead process no longer counts.
	 */
	private static function lock( int $seconds = self::LOCK_FOR ): bool {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( ! \WP_Upgrader::create_lock( self::LOCK, $seconds ) ) {
			return false;
		}
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( OpenHands::OPT_CONVERSATION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return true;
	}

	/**
	 * Gives the lock back.
	 */
	private static function unlock(): void {
		\WP_Upgrader::release_lock( self::LOCK );
	}
}
