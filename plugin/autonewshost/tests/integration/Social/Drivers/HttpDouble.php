<?php
/**
 * Answers HTTP requests in the test process. Nothing leaves it.
 *
 * @package Autonewshost
 */

/**
 * Test double of the remote services.
 */
final class HttpDouble {

	/**
	 * Requests made.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public array $requests = array();

	/**
	 * Answers in the order of the requests.
	 *
	 * @var array<int,array<string,mixed>|\WP_Error>
	 */
	private array $answers = array();

	public function __construct() {
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	/**
	 * Queues an answer.
	 *
	 * @param int                  $code    Status.
	 * @param array<mixed>         $body    Body.
	 * @param array<string,string> $headers Headers.
	 */
	public function reply( int $code, array $body = array(), array $headers = array() ): self {
		$this->answers[] = array(
			'headers'  => $headers,
			'body'     => (string) wp_json_encode( $body ),
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
		);
		return $this;
	}

	public function timeout(): self {
		$this->answers[] = new \WP_Error( 'http_request_failed', 'Operation timed out' );
		return $this;
	}

	/**
	 * Filter pre_http_request. An unexpected request is a timeout and fails the count checks.
	 */
	public function answer( $pre, array $args, string $url ) {
		$this->requests[] = $args + array( 'url' => $url );
		return array_shift( $this->answers ) ?? new \WP_Error( 'http_request_failed', 'Unexpected request' );
	}
}
