<?php
/**
 * Stands in for the tools of fal for orders. The shapes of the answers are not confirmed by a real
 * account.
 *
 * @package Autonewshost
 */

/**
 * Needs FalAnswers.
 */
trait JobAnswers {

	/**
	 * Names of the tools called, in order.
	 *
	 * @var string[]
	 */
	protected array $tools_called = array();

	/**
	 * Orders of submit_jobs.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	protected array $submitted = array();

	/**
	 * Tools the server offers.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	protected array $job_tools = array();

	/**
	 * What happens instead, by tool: "never", "lost", "rejected", "not_found", "partial" or "refused"
	 * (the tool itself fails with HTTP 404).
	 *
	 * @var array<string,string>
	 */
	protected array $job_trouble = array();

	/**
	 * Headers of the requests that ask for a place for a file.
	 *
	 * @var array<int,array<string,string>>
	 */
	protected array $places = array();

	/**
	 * Result of a finished order.
	 *
	 * @var array<string,mixed>
	 */
	protected array $result = array( 'images' => array( array( 'url' => 'https://v3.fal.media/files/mcp.png' ) ) );

	protected bool $free_result = false;

	/**
	 * What wait_for_jobs says of the job instead of a result.
	 *
	 * @var array<string,mixed>|null
	 */
	protected ?array $job_state = null;

	/**
	 * What estimate_cost says about free use.
	 *
	 * @var array<string,mixed>|null
	 */
	protected ?array $free_use = null;

	protected function connect_jobs(): void {
		$tool  = static fn( string $name, array $fields, array $required, array $more = array() ): array => array(
			'name'        => $name,
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => $more + array_fill_keys( $fields, array( 'type' => 'string' ) ),
				'required'   => $required,
			),
		);
		$order = array(
			'items' => array(
				'properties' => array_fill_keys( array( 'index', 'endpoint_id', 'input', 'submission_key', 'decision_id' ), array() ),
				'required'   => array( 'index', 'endpoint_id', 'input' ),
			),
		);

		$this->job_tools = array(
			$tool( 'estimate_cost', array( 'endpoint_id', 'input', 'count' ), array() ),
			$tool( 'submit_jobs', array( 'free_only', 'max_cost_usd' ), array( 'requests' ), array( 'requests' => $order ) ),
			$tool( 'get_submission', array( 'submission_key' ), array( 'submission_key' ) ),
			$tool( 'wait_for_jobs', array( 'jobs', 'timeout_seconds' ), array( 'jobs' ) ),
			$tool( 'cancel_job', array( 'endpoint_id', 'request_id', 'cancel_url' ), array( 'endpoint_id', 'request_id' ) ),
			$tool( 'search_request_history', array( 'endpoint_ids', 'include_payloads', 'limit', 'cursor' ), array() ),
		);
		add_filter( 'pre_http_request', array( $this, 'answer_jobs' ), 30, 3 );
	}

	/**
	 * Filter `pre_http_request`.
	 *
	 * @param mixed               $response Answer so far.
	 * @param array<string,mixed> $args     Request.
	 * @param string              $url      Address.
	 * @return mixed
	 */
	public function answer_jobs( $response, $args, $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( 'rest.fal.ai' === $host ) {
			$this->places[] = $args['headers'];
			$file           = 'https://v3b.fal.media/files/up' . count( $this->places ) . '.jpg';
			return self::http(
				array(
					200,
					array(
						'upload_url' => "$file?token=geheim",
						'file_url'   => $file,
					),
				)
			);
		}
		if ( 'PUT' === $args['method'] && 'v3b.fal.media' === $host ) {
			return self::http( array( 200, '' ) );
		}
		if ( 'mcp.fal.ai' !== $host ) {
			return $response;
		}
		$message = json_decode( $args['body'], true );
		if ( ! isset( $message['id'] ) ) {
			return self::http( array( 202, '' ) );
		}
		if ( 'tools/call' !== $message['method'] ) {
			$result = 'tools/list' === $message['method'] ? array( 'tools' => $this->job_tools ) : array( 'protocolVersion' => '2025-06-18' );
		} else {
			$name                 = $message['params']['name'];
			$this->tools_called[] = $name;
			$trouble              = $this->job_trouble[ $name ] ?? '';
			if ( 'submit_jobs' === $name && 'rejected' !== $trouble && 'never' !== $trouble ) {
				$this->submitted[] = $message['params']['arguments']['requests'][0];
			}
			if ( 'never' === $trouble || 'lost' === $trouble ) {
				return new WP_Error( 'http_request_failed', 'cURL error 28: timed out' );
			}
			$result = array(
				'isError' => 'refused' === $trouble,
				'content' => array(
					array(
						'type' => 'text',
						'text' => (string) wp_json_encode( $this->said_by( $name, $trouble ) ),
					),
				),
			);
		}
		return self::http(
			array(
				200,
				array(
					'jsonrpc' => '2.0',
					'id'      => $message['id'],
					'result'  => $result,
				),
			)
		);
	}

	/**
	 * Data a tool answers with.
	 *
	 * @return array<string,mixed>
	 */
	private function said_by( string $name, string $trouble ): array {
		if ( 'refused' === $trouble ) {
			return array(
				'error'       => 'Refused by fal',
				'http_status' => 404,
			);
		}
		if ( 'rejected' === $trouble ) {
			return array( 'jobs' => array( array( 'status' => 'rejected' ) ) );
		}
		if ( 'not_found' === $trouble ) {
			return array( 'status' => 'not_found' );
		}
		return match ( $name ) {
			'estimate_cost'          => array(
				'status'             => 'partial' === $trouble ? 'partial' : 'complete',
				'estimated_cost_usd' => 0.04,
				'currency'           => 'USD',
			) + ( $this->free_use ? array( 'free_use' => $this->free_use ) : array() ),
			'submit_jobs', 'get_submission' => array(
				'jobs' => array(
					array(
						'index'      => 0,
						'request_id' => 'r-1',
						'status_url' => 'https://queue.fal.run/fal-ai/x/requests/r-1/status',
					),
				),
			),
			'wait_for_jobs'          => array(
				'jobs' => array(
					$this->job_state ?? array(
						'index'  => 0,
						'status' => 'completed',
						'free'   => $this->free_result,
						'result' => $this->result,
					),
				),
			),
			'search_request_history' => array(
				'requests'    => array(
					array(
						'request_id' => 'r-old',
						'json_input' => array( 'prompt' => 'Alt' ),
					),
				),
				'next_cursor' => 'next',
			),
			default                  => array( 'status' => 'ok' ),
		};
	}
}
