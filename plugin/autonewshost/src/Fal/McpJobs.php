<?php
/**
 * Orders at fal over MCP: price, order, state, result and cancel.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Publish\Image\Fal;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.

/**
 * Until this way has proven itself with a real account, the queue and the public API stay behind
 * it, as for the library (Shelf\McpShelf):
 *
 * - Price, state, result, history and cancel cost nothing: whatever MCP does not answer clearly
 *   is asked the old way.
 * - An order goes the old way only if fal has certainly not taken it over MCP. If nobody knows,
 *   the journal of fal is read under the key of the order, and nothing is ever ordered again.
 *
 * Every order has this form: endpoint_id, request_id, status_url, response_url, cancel_url.
 */
final class McpJobs {

	/**
	 * States in which fal still works on an order.
	 */
	private const WAITING = array( 'pending', 'queued', 'in_queue', 'processing', 'in_progress', 'running' );

	/**
	 * States with which fal says that it has not taken an order.
	 */
	private const REFUSED = array( 'rejected', 'invalid', 'invalid_input', 'validation_error', 'blocked', 'billing_blocked', 'cost_confirmation_required', 'free_limit_exceeded' );

	/**
	 * Highest price fal orders without being told that somebody has agreed to it.
	 */
	private const ASKS_FROM = 5.0;

	/**
	 * Way to the server.
	 *
	 * @var Relay
	 */
	private Relay $relay;

	/**
	 * Creates the client.
	 *
	 * @param Connection $connection Connection with a key.
	 */
	public function __construct( Connection $connection ) {
		$this->relay = new Relay( $connection );
	}

	/**
	 * The client for a key on its own.
	 *
	 * @param string $key Key.
	 */
	public static function with_key( string $key ): self {
		return new self( new Connection( '', 'fal', 'fal.ai', true, array(), array( 'key' => $key ) ) );
	}

	/**
	 * Whether orders can go over MCP. Free.
	 */
	public function ready(): bool {
		try {
			$this->relay->offers( 'submit_jobs', array( 'requests' ) );
			return true;
		} catch ( RelayError $e ) {
			return false;
		}
	}

	/**
	 * Price of one request for this account. Free.
	 *
	 * @param string              $endpoint Endpoint.
	 * @param array<string,mixed> $input    Input.
	 * @return array{usd:float,free:bool}|null Null if fal does not tell it clearly over MCP. `free`
	 *         says that fal will probably not charge it; the price stays what it would cost.
	 */
	public function price( string $endpoint, array $input ): ?array {
		try {
			$data = $this->relay->tool(
				'estimate_cost',
				array(
					'endpoint_id' => $endpoint,
					'input'       => $input,
				)
			);
		} catch ( RelayError $e ) {
			return null;
		}
		$usd = $data['estimated_cost_usd'] ?? null;
		if ( ! is_numeric( $usd ) || $usd < 0 || in_array( $data['status'] ?? '', array( 'partial', 'unavailable', 'not_found', 'error' ), true ) || 'USD' !== ( $data['currency'] ?? 'USD' ) ) {
			return null;
		}
		$free = $data['free_use'] ?? null;
		return array(
			'usd'  => (float) $usd,
			'free' => ! empty( $free ) && ! in_array( false, array( $free['eligible'] ?? true, $free['applies'] ?? true, $free['covered'] ?? true ), true ),
		);
	}

	/**
	 * Orders, once.
	 *
	 * @param string              $endpoint Endpoint.
	 * @param array<string,mixed> $input    Input.
	 * @param string              $key      Number of this order, never used for another one.
	 * @param float               $usd      Price the person has agreed to.
	 * @return array{endpoint_id:string,request_id:string,status_url:string,response_url:string,cancel_url:string}
	 * @throws RelayError `unclear`: fal may have taken it, never order again. Else it has not.
	 */
	public function submit( string $endpoint, array $input, string $key, float $usd ): array {
		$fields = array(
			'requests' => array(
				array(
					'index'          => 0,
					'endpoint_id'    => $endpoint,
					'input'          => $input,
					'submission_key' => $key,
				),
			),
		) + ( $usd >= self::ASKS_FROM ? array( 'max_cost_usd' => round( $usd, 4 ) ) : array() );
		try {
			return self::order( $this->relay->tool( 'submit_jobs', $fields ), $endpoint );
		} catch ( RelayError $e ) {
			if ( ! $e->unclear ) {
				throw $e;
			}
			// Reads only: the answer may have been lost.
			try {
				$journal = $this->relay->tool( 'get_submission', array( 'submission_key' => $key ) );
			} catch ( RelayError $again ) {
				throw $e; // A lookup that fails says nothing about the order.
			}
			try {
				return self::order( $journal, $endpoint );
			} catch ( RelayError $again ) {
				throw $again->unclear ? $e : $again;
			}
		}
	}

	/**
	 * The order in an answer of submit_jobs or get_submission.
	 *
	 * @param array<int|string,mixed> $data     Answer.
	 * @param string                  $endpoint Endpoint.
	 * @return array{endpoint_id:string,request_id:string,status_url:string,response_url:string,cancel_url:string}
	 * @throws RelayError If there is none.
	 */
	private static function order( array $data, string $endpoint ): array {
		$item = self::item( $data );
		foreach ( array( $item, (array) ( $item['job'] ?? array() ) ) as $row ) {
			$id = is_string( $row['request_id'] ?? null ) ? $row['request_id'] : '';
			if ( preg_match( '/^[A-Za-z0-9_-]{1,128}$/', $id ) ) {
				return self::handles( $endpoint, $id, $row );
			}
		}
		$status  = self::status( $item );
		$status  = '' === $status ? self::status( $data ) : $status;
		$refusal = (int) ( $item['http_status'] ?? 0 );
		if ( in_array( $status, self::REFUSED, true ) || ( $refusal >= 400 && $refusal < 500 && 408 !== $refusal ) ) {
			throw new RelayError( __( 'fal has not taken the order.', 'autonewshost' ), $refusal );
		}
		throw Relay::unexpected( true );
	}

	/**
	 * Addresses of an order. Those of the answer count if they are of the queue of fal, else the
	 * usual ones of the queue.
	 *
	 * @param string              $endpoint Endpoint.
	 * @param string              $id       Request.
	 * @param array<string,mixed> $row      Row of the answer.
	 * @return array{endpoint_id:string,request_id:string,status_url:string,response_url:string,cancel_url:string}
	 */
	private static function handles( string $endpoint, string $id, array $row ): array {
		$base  = Fal::QUEUE . implode( '/', array_slice( explode( '/', $endpoint ), 0, 2 ) ) . '/requests/' . $id;
		$order = array(
			'endpoint_id' => $endpoint,
			'request_id'  => $id,
		);
		foreach ( array(
			'status_url'   => "$base/status",
			'response_url' => $base,
			'cancel_url'   => "$base/cancel",
		) as $name => $usual ) {
			try {
				$order[ $name ] = Fal::own_url( is_string( $row[ $name ] ?? null ) ? $row[ $name ] : '' );
			} catch ( \RuntimeException $e ) {
				$order[ $name ] = $usual;
			}
		}
		return $order;
	}

	/**
	 * State of an order, and its result once it is there. Free.
	 *
	 * @param array<string,mixed> $order Order.
	 * @return array{result:array<string,mixed>|null,free:bool}|null `result` is null while fal
	 *         works on it. Null if MCP does not say clearly; then the queue must be asked.
	 */
	public function read( array $order ): ?array {
		if ( '' === (string) ( $order['request_id'] ?? '' ) ) {
			return null;
		}
		$job = array( 'index' => 0 ) + array_intersect_key( $order, array_flip( array( 'endpoint_id', 'request_id', 'status_url', 'response_url' ) ) );
		try {
			$item = self::item(
				$this->relay->tool(
					'wait_for_jobs',
					array(
						'jobs'            => array( $job ),
						'timeout_seconds' => 0,
					)
				)
			);
		} catch ( RelayError $e ) {
			return null;
		}
		$status = self::status( $item );
		if ( in_array( $status, self::WAITING, true ) ) {
			return array(
				'result' => null,
				'free'   => false,
			);
		}
		$result = $item['result'] ?? $item['data'] ?? $item['output'] ?? null;
		if ( 'completed' !== $status || ! is_array( $result ) || ! empty( $item['error'] ) || ! array_intersect_key( $result, array_flip( array( 'images', 'video', 'audio' ) ) ) ) {
			return null;
		}
		return array(
			'result' => $result,
			'free'   => true === ( $item['free'] ?? null ) || true === ( $result['free'] ?? null ),
		);
	}

	/**
	 * Stops an order.
	 *
	 * @param array<string,mixed> $order Order.
	 * @return bool False if the queue must be told.
	 */
	public function cancel( array $order ): bool {
		if ( '' === (string) ( $order['request_id'] ?? '' ) ) {
			return false;
		}
		try {
			$this->relay->tool( 'cancel_job', array_intersect_key( $order, array_flip( array( 'endpoint_id', 'request_id', 'cancel_url' ) ) ) );
			return true;
		} catch ( RelayError $e ) {
			return false;
		}
	}

	/**
	 * Earlier requests of an endpoint with their input and output. Free.
	 *
	 * @param string $endpoint Endpoint.
	 * @param int    $limit    Rows of a page.
	 * @param string $cursor   Where to go on.
	 * @return array{items:array<int,array<string,mixed>>,cursor:string}|null Null if MCP does not
	 *         answer in a known form.
	 */
	public function history( string $endpoint, int $limit, string $cursor ): ?array {
		try {
			$data = $this->relay->tool(
				'search_request_history',
				array(
					'endpoint_ids'     => array( $endpoint ),
					'include_payloads' => true,
					'limit'            => $limit,
				) + ( '' === $cursor ? array() : array( 'cursor' => $cursor ) )
			);
		} catch ( RelayError $e ) {
			return null;
		}
		$rows = $data['requests'] ?? $data['items'] ?? $data['results'] ?? null;
		if ( ! is_array( $rows ) || array_filter( $rows, static fn( $row ): bool => ! is_array( $row ) || ! is_string( $row['request_id'] ?? null ) || ! is_array( $row['json_input'] ?? null ) ) ) {
			return null;
		}
		// Only requests that succeeded.
		$rows = array_filter( $rows, static fn( array $row ): bool => 200 === (int) ( $row['status_code'] ?? 200 ) );
		return array(
			'items'  => array_values( $rows ),
			'cursor' => is_string( $data['next_cursor'] ?? null ) ? $data['next_cursor'] : '',
		);
	}

	/**
	 * The one job of an answer.
	 *
	 * @param array<int|string,mixed> $data Answer.
	 * @return array<int|string,mixed>
	 */
	private static function item( array $data ): array {
		$rows = $data['jobs'] ?? $data['results'] ?? $data['items'] ?? null;
		return is_array( $rows ) && is_array( $rows[0] ?? null ) ? $rows[0] : $data;
	}

	/**
	 * Its state in small letters.
	 *
	 * @param array<int|string,mixed> $item Job.
	 */
	private static function status( array $item ): string {
		return is_string( $item['status'] ?? null ) ? strtolower( $item['status'] ) : '';
	}
}
