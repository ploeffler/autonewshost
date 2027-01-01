<?php
/**
 * Sets up the lasting part of a sandbox provider in short steps.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;

defined( 'ABSPATH' ) || exit;

/**
 * One step per request under a lock, the state in an option per provider. Clicking twice or
 * reloading never sets up two, and a page never waits for more than one step. The steps are
 * the ones of the driver; this class only keeps track and words the state.
 */
final class Prepare {

	public const PREFIX = 'anh_sandbox_prepare_';

	private const LOCK_FOR = 150;

	/** Longest all steps together may take before the run counts as failed. */
	private const TOTAL = 900;

	/**
	 * Name of the option of a provider.
	 *
	 * @param string $driver Id of the driver.
	 */
	public static function option( string $driver ): string {
		return self::PREFIX . $driver;
	}

	/**
	 * Plans a run: creates what is missing, or builds everything anew. Does nothing while
	 * something is prepared, unless $rebuild says so.
	 *
	 * @param Preparable $driver  Provider.
	 * @param bool       $rebuild Whether to remove what is there and build it anew.
	 */
	public static function begin( Preparable $driver, bool $rebuild = false ): void {
		if ( ! self::lock( $driver->id() ) ) {
			return; // Another request works on it.
		}
		try {
			$state = self::state( $driver->id() );
			if ( $state && 'run' === $state['step'] ) {
				return; // Already planned.
			}
			if ( ! $rebuild && Prep::READY === $driver->prepared()->state ) {
				return;
			}
			if ( $rebuild ) {
				$driver->discard();
			}
			self::save(
				$driver->id(),
				array(
					'step'  => 'run',
					'tries' => (int) ( $state['tries'] ?? 0 ) + 1,
					'until' => time() + self::TOTAL,
				)
			);
		} catch ( \Throwable $error ) {
			self::save(
				$driver->id(),
				array(
					'step'  => 'failed',
					'error' => $error instanceof RenderException ? $error->getMessage() : __( 'The provider did not answer.', 'autonewshost' ),
				)
			);
		} finally {
			self::unlock( $driver->id() );
		}
	}

	/**
	 * Does the next step, if nobody else does.
	 *
	 * @param Preparable $driver Provider.
	 * @return array{state:string,since:int,note:string,text:string,running:bool,failed:bool,until:int} See view().
	 */
	public static function advance( Preparable $driver ): array {
		if ( self::lock( $driver->id() ) ) {
			try {
				self::step( $driver );
			} finally {
				self::unlock( $driver->id() );
			}
		}
		return self::view( $driver );
	}

	/**
	 * Does all steps and waits in between, for browsers without scripts.
	 *
	 * @param Preparable $driver Provider.
	 * @return array{state:string,since:int,note:string,text:string,running:bool,failed:bool,until:int} See view().
	 */
	public static function run( Preparable $driver ): array {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( self::TOTAL + 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged -- waits for a provider.
		}
		self::begin( $driver );
		$view = self::view( $driver );
		while ( Prep::PREPARING === $view['state'] && time() < $view['until'] ) {
			sleep( 3 );
			$view = self::advance( $driver );
		}
		return $view;
	}

	/**
	 * Builds a template that is out of date anew, before the next order uses it. One that is
	 * missing costs nothing: the order sets it up as before.
	 *
	 * @param Preparable $driver Provider.
	 * @throws RenderException If it stays out of date.
	 */
	public static function refresh( Preparable $driver ): void {
		if ( Prep::STALE !== $driver->prepared()->state ) {
			return;
		}
		self::begin( $driver, true );
		$view = self::run( $driver );
		if ( Prep::READY !== $view['state'] ) {
			/* translators: %s: reason */
			throw new RenderException( esc_html( sprintf( __( 'The sandbox could not be built anew: %s', 'autonewshost' ), $view['text'] ) ) );
		}
	}

	/**
	 * How far it is, in words for the page.
	 *
	 * @param Preparable $driver Provider.
	 * @return array{state:string,since:int,note:string,text:string,running:bool,failed:bool,until:int}
	 */
	public static function view( Preparable $driver ): array {
		$state = self::state( $driver->id() );
		if ( $state && 'failed' === $state['step'] ) {
			return self::answer( Prep::FAILED, 0, (string) $state['error'], (int) $state['until'] );
		}
		if ( $state && 'run' === $state['step'] ) {
			$note = '' === $state['note'] ? __( 'Starting.', 'autonewshost' ) : (string) $state['note'];
			return self::answer( Prep::PREPARING, 0, $note, (int) $state['until'] );
		}
		$prep = $driver->prepared();
		return self::answer( $prep->state, $prep->since, $prep->note, 0 );
	}

	/**
	 * Forgets the run of a provider, for example with its connection.
	 *
	 * @param string $driver Id of the driver.
	 */
	public static function forget( string $driver ): void {
		delete_option( self::option( $driver ) );
	}

	/**
	 * One step under the lock.
	 *
	 * @param Preparable $driver Provider.
	 */
	private static function step( Preparable $driver ): void {
		$state = self::state( $driver->id() );
		if ( ! $state || 'run' !== $state['step'] ) {
			return;
		}
		if ( $state['busy'] ) {
			// The request that sent the last call is gone; nobody knows what came of it.
			self::save(
				$driver->id(),
				array(
					'step'  => 'failed',
					'error' => __( 'Setting up was interrupted. Press "Try again".', 'autonewshost' ),
				)
			);
			return;
		}
		if ( time() > (int) $state['until'] ) {
			self::save(
				$driver->id(),
				array(
					'step'  => 'failed',
					'error' => __( 'Setting up takes too long. Press "Try again".', 'autonewshost' ),
				)
			);
			return;
		}
		self::save( $driver->id(), array( 'busy' => true ) + $state );
		try {
			$prep = $driver->prepare_step();
		} catch ( RenderLimit $limit ) {
			self::save(
				$driver->id(),
				array(
					'step'  => 'failed',
					'error' => $limit->getMessage(),
				)
			);
			return;
		} catch ( \Throwable $error ) {
			self::save(
				$driver->id(),
				array(
					'step'  => 'failed',
					'error' => $error instanceof RenderException ? $error->getMessage() : __( 'The provider did not answer.', 'autonewshost' ),
				)
			);
			return;
		}
		$ready = Prep::READY === $prep->state;
		self::save(
			$driver->id(),
			array(
				'step'  => $ready ? 'done' : 'run',
				'busy'  => false,
				'note'  => $prep->note,
				'until' => $ready ? time() : (int) $state['until'],
			)
		);
	}

	/**
	 * Words for a state.
	 *
	 * @param string $state State.
	 * @param int    $since Unix time it became ready.
	 * @param string $note  Note.
	 * @param int    $until End of a run.
	 * @return array{state:string,since:int,note:string,text:string,running:bool,failed:bool,until:int}
	 */
	private static function answer( string $state, int $since, string $note, int $until ): array {
		switch ( $state ) {
			case Prep::READY:
				/* translators: %s: date and time (UTC) */
				$text = '' !== $note ? $note : sprintf( __( 'Prepared since %s UTC.', 'autonewshost' ), gmdate( 'd.m.Y H:i', $since ) );
				break;
			case Prep::PREPARING:
				$text = $note;
				break;
			case Prep::STALE:
				/* translators: %s: date and time (UTC) */
				$text = sprintf( __( 'Out of date: the key, the model, the packages or the render scripts changed. It is built anew before the next order. Prepared since %s UTC.', 'autonewshost' ), $since > 0 ? gmdate( 'd.m.Y H:i', $since ) : __( 'unknown', 'autonewshost' ) );
				break;
			case Prep::FAILED:
				/* translators: %s: reason */
				$text = sprintf( __( 'Failed: %s', 'autonewshost' ), $note );
				break;
			default:
				$text = __( 'Not prepared yet. An order sets it up by itself, or press "Initialize" now.', 'autonewshost' );
		}
		return array(
			'state'   => $state,
			'since'   => $since,
			'note'    => $note,
			'text'    => $text,
			'running' => Prep::PREPARING === $state,
			'failed'  => Prep::FAILED === $state,
			'until'   => $until,
		);
	}

	/**
	 * Stored state with all fields.
	 *
	 * @param string $driver Id of the driver.
	 * @return array{step:string,busy:bool,note:string,error:string,tries:int,until:int}|null
	 */
	private static function state( string $driver ): ?array {
		$state = get_option( self::option( $driver ) );
		if ( ! is_array( $state ) ) {
			return null;
		}
		return $state + array(
			'step'  => 'done',
			'busy'  => false,
			'note'  => '',
			'error' => '',
			'tries' => 0,
			'until' => 0,
		);
	}

	/**
	 * Stores the state.
	 *
	 * @param string              $driver Id of the driver.
	 * @param array<string,mixed> $state  Fields to change.
	 */
	private static function save( string $driver, array $state ): void {
		$old = self::state( $driver ) ?? array();
		update_option(
			self::option( $driver ),
			array( 'busy' => false ) + $state + $old + array(
				'step'  => 'run',
				'busy'  => false,
				'note'  => '',
				'error' => '',
				'tries' => 0,
				'until' => 0,
			),
			false
		);
	}

	/**
	 * Takes the lock of one provider and drops what this request read before it.
	 *
	 * @param string $driver Id of the driver.
	 */
	private static function lock( string $driver ): bool {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( ! \WP_Upgrader::create_lock( self::option( $driver ), self::LOCK_FOR ) ) {
			return false;
		}
		wp_cache_delete( self::option( $driver ), 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return true;
	}

	/**
	 * Gives the lock back.
	 *
	 * @param string $driver Id of the driver.
	 */
	private static function unlock( string $driver ): void {
		\WP_Upgrader::release_lock( self::option( $driver ) );
	}
}
