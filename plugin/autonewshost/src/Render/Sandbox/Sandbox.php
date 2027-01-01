<?php
/**
 * Orders at sandbox providers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Data\Schema;
use Autonewshost\Data\Usage;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Status;

defined( 'ABSPATH' ) || exit;

/**
 * The one way to a sandbox: start(), state() until done, fetch(), then close(). cancel()
 * ends an order that is not wanted any more. It checks the limits, counts the costs and
 * keeps one option per open order, so that nothing stays at a provider: whatever nobody
 * has asked about for a day is stopped and removed by sweep().
 */
final class Sandbox {

	private const PREFIX     = 'anh_sandbox_order_';
	private const LOCK       = 'anh_sandbox_lock';
	private const LOCK_STALE = 60;
	private const ABANDONED  = DAY_IN_SECONDS;
	private const FORGET     = 30 * DAY_IN_SECONDS;

	/**
	 * Starts a task.
	 *
	 * @param Driver $driver Provider.
	 * @param Task   $task   Task.
	 * @return string Handle of the order.
	 * @throws RenderLimit     If it has to wait.
	 * @throws RenderException If it cannot be started.
	 */
	public function start( Driver $driver, Task $task ): string {
		$ceiling = max( 0, $driver->ceiling( $task ) );
		$handle  = wp_generate_uuid4();
		$order   = $this->reserve( $driver, $task, $ceiling, $handle );
		try {
			$order['session'] = $driver->start( $task, $ceiling );
			if ( '' === $order['session'] ) {
				throw new \UnexpectedValueException( 'The sandbox returned no id.' );
			}
		} catch ( RenderException $error ) {
			// Nothing runs and nothing is billed, see Driver::start().
			self::count( $order['usage_id'], 0 );
			delete_option( self::PREFIX . $handle );
			throw $error;
		}
		self::store( $handle, $order );
		return $handle;
	}

	/**
	 * State of an order. A failed one is closed at once.
	 *
	 * @param string $handle Result of start().
	 */
	public function state( string $handle ): Status {
		$order  = self::order( $handle );
		$driver = self::driver( $order );
		if ( ! $order || '' === $order['session'] || $order['closing'] ) {
			return new Status( Status::FAILED, 0, 'The sandbox order is gone.' );
		}
		if ( ! $driver ) {
			return new Status( Status::FAILED, 0, 'The sandbox provider is not available any more.' );
		}
		try {
			$status = $driver->state( $order['session'], self::task( $order ) );
		} catch ( RenderLimit $limit ) {
			throw $limit;
		} catch ( \Throwable $error ) {
			// No answer is no failure: another attempt would be paid again, while this one may
			// still finish. The time limit of the caller ends it.
			return new Status( Status::RUNNING, $order['percent'], 'The sandbox does not answer.' );
		}
		if ( Status::FAILED === $status->state ) {
			$this->close( $handle );
		} else {
			self::store(
				$handle,
				array(
					'seen'    => time(),
					'percent' => $status->progress,
				) + $order
			);
		}
		return $status;
	}

	/**
	 * The result of a finished order as a local file, which the caller deletes. The order stays
	 * open, so that the file can be fetched again if storing it fails.
	 *
	 * @param string $handle Result of start().
	 * @throws RenderException If there is no usable result.
	 */
	public function fetch( string $handle ): string {
		$order  = self::order( $handle );
		$driver = self::driver( $order );
		if ( ! $driver || '' === $order['session'] || $order['closing'] ) {
			throw new RenderException( 'The sandbox order is gone.' );
		}
		$target = tempnam( get_temp_dir(), 'anh' );
		if ( false === $target ) {
			throw new RenderException( 'No temporary file can be created.' );
		}
		$ok = false;
		try {
			$driver->download( $order['session'], $order['result'], $target, $order['max_bytes'] );
			clearstatcache( true, $target );
			$size = (int) filesize( $target );
			if ( $size < 1 || $size > $order['max_bytes'] ) {
				throw new RenderException( 'The sandbox delivered no usable file.' );
			}
			$ok = true;
		} finally {
			if ( ! $ok ) {
				wp_delete_file( $target );
			}
		}
		return $target;
	}

	/**
	 * Stops an order that is not wanted any more. Unknown handles are ignored.
	 *
	 * @param string $handle Result of start().
	 */
	public function cancel( string $handle ): void {
		$order  = self::order( $handle );
		$driver = self::driver( $order );
		if ( $driver && '' !== $order['session'] && ! $order['closing'] ) {
			try {
				$driver->stop( $order['session'] );
			} catch ( \Throwable $error ) {
				unset( $error ); // Removing the session ends it too.
			}
		}
		$this->close( $handle );
	}

	/**
	 * Counts what the order has cost and removes it at the provider. If that fails, sweep()
	 * tries again.
	 *
	 * @param string $handle Result of start().
	 */
	public function close( string $handle ): void {
		$order = self::order( $handle );
		if ( ! $order ) {
			return;
		}
		$driver = self::driver( $order );
		if ( '' !== $order['session'] ) {
			$order['closing'] = true;
			self::store( $handle, $order );
			if ( ! $driver ) {
				return;
			}
			try {
				$cost = $driver->cost( $order['session'] );
				if ( null !== $cost ) {
					self::count( $order['usage_id'], $cost );
				}
				$driver->remove( $order['session'] );
			} catch ( \Throwable $error ) {
				return;
			}
		}
		delete_option( self::PREFIX . $handle );
	}

	/**
	 * How many orders are still open, of one provider or of all.
	 *
	 * @param string $driver Id of the driver, empty for all.
	 */
	public function open( string $driver = '' ): int {
		$count = 0;
		foreach ( self::orders() as $order ) {
			if ( '' === $driver || (string) ( $order['driver'] ?? '' ) === $driver ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Closes the orders of an episode whose media are stored.
	 *
	 * @param int $episode_id Episode.
	 */
	public function delivered( int $episode_id ): void {
		foreach ( self::orders() as $handle => $order ) {
			if ( $episode_id === $order['episode_id'] ) {
				$this->close( $handle );
			}
		}
	}

	/**
	 * Tries again to remove closed orders and ends abandoned ones.
	 */
	public function sweep(): void {
		foreach ( self::orders() as $handle => $order ) {
			$idle = time() - $order['seen'];
			if ( $idle > self::FORGET && ! self::driver( $order ) ) {
				delete_option( self::PREFIX . $handle ); // Its driver is gone for good.
			} elseif ( $order['closing'] ) {
				$this->close( $handle );
			} elseif ( $idle > self::ABANDONED ) {
				$this->cancel( $handle );
			}
		}
	}

	/**
	 * Checks the limits and counts the ceiling, one order at a time.
	 *
	 * @param Driver $driver  Provider.
	 * @param Task   $task    Task.
	 * @param int    $ceiling Millionths of a US dollar.
	 * @param string $handle  New handle.
	 * @return array<string,mixed> The order.
	 * @throws RenderLimit|RenderException See Limits::check().
	 */
	private function reserve( Driver $driver, Task $task, int $ceiling, string $handle ): array {
		if ( ! add_option( self::LOCK, time(), '', false ) ) {
			if ( time() - (int) get_option( self::LOCK, 0 ) < self::LOCK_STALE ) {
				throw new RenderLimit( 'Another sandbox order is being started.' );
			}
			update_option( self::LOCK, time(), false );
		}
		try {
			Limits::check( $ceiling, $task->show_id, $task->episode_id );
			$usage_id = Usage::add(
				Limits::CALL,
				array(
					// Work for something else than an episode needs its own name in the evaluation.
					'purpose'    => $task->purpose,
					'connection' => Limits::CALL . '-' . $driver->id(),
					'cost_micro' => $ceiling,
					'currency'   => 'USD',
					'show_id'    => $task->show_id,
					'episode_id' => $task->episode_id,
					'job_id'     => $task->job_id,
				)
			);
			if ( ! $usage_id ) {
				throw new RenderException( 'The costs of the sandbox cannot be recorded.' );
			}
			$order = array(
				'driver'     => $driver->id(),
				'session'    => '',
				'usage_id'   => $usage_id,
				'result'     => $task->result,
				'progress'   => $task->progress,
				'max_bytes'  => $task->max_bytes,
				'timeout'    => $task->timeout,
				'show_id'    => $task->show_id,
				'episode_id' => $task->episode_id,
				'job_id'     => $task->job_id,
				'seen'       => time(),
				'percent'    => 0,
				'closing'    => false,
			);
			self::store( $handle, $order );
			return $order;
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * Changes what a usage record counts.
	 *
	 * @param int $usage_id Record.
	 * @param int $cost     Millionths of a US dollar.
	 */
	private static function count( int $usage_id, int $cost ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'usage' ), array( 'cost_micro' => max( 0, $cost ) ), array( 'id' => $usage_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
	}

	/**
	 * What a driver needs to know of a task that runs already.
	 *
	 * @param array<string,mixed> $order Order.
	 */
	private static function task( array $order ): Task {
		return new Task( array(), 'true', $order['result'], $order['max_bytes'], $order['timeout'], array(), $order['progress'], $order['show_id'], $order['episode_id'], $order['job_id'] );
	}

	/**
	 * The driver of an order.
	 *
	 * @param array<string,mixed> $order Order, may be empty.
	 */
	private static function driver( array $order ): ?Driver {
		return $order ? Drivers::all()[ $order['driver'] ] ?? null : null;
	}

	/**
	 * One stored order.
	 *
	 * @param string $handle Handle.
	 * @return array<string,mixed> Empty if there is none.
	 */
	private static function order( string $handle ): array {
		$order = wp_is_uuid( $handle ) ? get_option( self::PREFIX . $handle, array() ) : array();
		return is_array( $order ) ? $order : array();
	}

	/**
	 * All stored orders by handle.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function orders(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the options are read one by one below.
		$names  = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) );
		$orders = array();
		foreach ( $names as $name ) {
			$handle = substr( $name, strlen( self::PREFIX ) );
			$order  = self::order( $handle );
			if ( $order ) {
				$orders[ $handle ] = $order;
			}
		}
		return $orders;
	}

	/**
	 * Stores an order.
	 *
	 * @param string              $handle Handle.
	 * @param array<string,mixed> $order  Order.
	 */
	private static function store( string $handle, array $order ): void {
		update_option( self::PREFIX . $handle, $order, false );
	}
}
