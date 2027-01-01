<?php
/**
 * An AI that can look at pictures, unlike the stand-in of the other tests.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\Gateway;
use Autonewshost\Ai\Request;
use Autonewshost\Ai\Response;

/**
 * Answers from a list and says that the pictures of the task were looked at.
 */
final class WardrobeAi implements Gateway {

	/**
	 * Requests in the order they came.
	 *
	 * @var Request[]
	 */
	public array $requests = array();

	/**
	 * Answers still to give; the last one repeats.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $answers;

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> ...$answers Answers.
	 */
	public function __construct( array ...$answers ) {
		$this->answers = $answers;
	}

	/**
	 * Answers one request as a connection that saw the pictures.
	 *
	 * @param Request $request Task.
	 */
	public function complete( Request $request ): Response {
		$this->requests[] = $request;
		$answer           = count( $this->answers ) > 1 ? array_shift( $this->answers ) : ( $this->answers[0] ?? array() );
		return new Response( $answer, 'test', 'test', 0.0, true );
	}
}
