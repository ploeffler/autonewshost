<?php
/**
 * AI test double.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Test double: answers from a list and keeps the requests.
 */
final class FakeAi implements Gateway {

	/**
	 * Requests in the order they came.
	 *
	 * @var Request[]
	 */
	public array $requests = array();

	/**
	 * Answers still to give.
	 *
	 * @var array<int,mixed>
	 */
	private array $answers;

	/**
	 * Constructor.
	 *
	 * @param mixed ...$answers Each one answers one request: a data array, a GatewayException
	 *                          to throw, or a callable(Request): array. The last one repeats.
	 */
	public function __construct( mixed ...$answers ) {
		$this->answers = $answers;
	}

	public function complete( Request $request ): Response {
		$this->requests[] = $request;
		$answer           = count( $this->answers ) > 1 ? array_shift( $this->answers ) : ( $this->answers[0] ?? null );
		if ( $answer instanceof GatewayException ) {
			throw $answer; // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- test double.
		}
		if ( is_callable( $answer ) ) {
			$answer = $answer( $request );
		}
		if ( ! is_array( $answer ) ) {
			throw new Unavailable( 'FakeAi has no answer.' );
		}
		return new Response( $answer, 'fake', 'fake' );
	}
}
