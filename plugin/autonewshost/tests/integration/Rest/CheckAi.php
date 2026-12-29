<?php
/**
 * A test AI that checks the story of RestCase.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;

/**
 * Counts its requests; the answer has one statement with a quote from the only report.
 */
trait CheckAi {

	/**
	 * Requests to the test AI.
	 */
	protected int $asked = 0;

	/**
	 * Quote in the answer; one that no report has holds the story.
	 */
	protected string $quote = 'Die Brücke in Salzburg ist wieder offen';

	/**
	 * Whether the test AI fails.
	 */
	protected bool $broken = false;

	/**
	 * Connects the test AI.
	 *
	 * @param int|null $limit Calls a day; null for none, then the connection may not run.
	 */
	protected function connect_ai( ?int $limit = 50 ): void {
		$c = Repository::save(
			new Connection(
				'',
				'openai_compatible',
				'Secret connection',
				true,
				array( 'check' ),
				array(
					'base_url' => 'https://ai.example.org/v1',
					'api_key'  => 'geheimer-schluessel-123',
					'model'    => 'secret-model',
				),
				$limit
			)
		);
		Registry::set_active( $c->id );
		add_filter( 'pre_http_request', array( $this, 'ai' ), 20, 3 );
	}

	/**
	 * Answers requests to the test AI.
	 *
	 * @param mixed               $response Response so far.
	 * @param array<string,mixed> $args     Request.
	 * @param string              $url      Address.
	 * @return mixed
	 */
	public function ai( $response, $args, $url ) {
		if ( 'https://ai.example.org/v1/chat/completions' !== $url ) {
			return $response;
		}
		++$this->asked;
		if ( $this->broken ) {
			return new WP_Error( 'down', 'secret-model is down, key geheimer-schluessel-123' );
		}
		$fields = array_keys( json_decode( (string) $args['body'], true )['response_format']['json_schema']['schema']['properties'] );
		$answer = in_array( 'claims', $fields, true ) ? array(
			'title'         => 'New headline about the bridge',
			'headline_long' => 'The bridge in Salzburg is open again.',
			'summary'       => 'The bridge is open again.',
			'claims'        => array(
				array(
					'claim'    => 'The bridge is open to all traffic.',
					'kind'     => 'fact',
					'evidence' => array(
						array(
							'source' => 'Q1',
							'stance' => 'supports',
							'quote'  => $this->quote,
						),
					),
				),
			),
			'body'          => 'The bridge is open again. [Q1]',
			'place'         => 'Salzburg',
			'image_ok'      => false,
			'image_reason'  => 'Only a bridge',
		) : array( 'findings' => array() );
		return array(
			'headers'  => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( array( 'content-type' => 'application/json' ) ),
			'body'     => wp_json_encode(
				array(
					'choices' => array( array( 'message' => array( 'content' => wp_json_encode( $answer ) ) ) ),
					'usage'   => array(
						'prompt_tokens'     => 100,
						'completion_tokens' => 50,
					),
				)
			),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}
}
