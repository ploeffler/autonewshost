<?php
/**
 * Any server speaking the OpenAI Chat Completions API (LM Studio, vLLM,
 * llama.cpp server, OpenRouter, Mistral, …).
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\AI;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Mcp\Loop;
use Autonewshost\Newsdesk\Mcp\ToolChat;

defined( 'ABSPATH' ) || exit;

/**
 * OpenAI-compatible provider with configurable base URL.
 */
class OpenAICompatible extends Base implements ToolCapable, ToolChat {

	/** {@inheritDoc} */
	public static function id(): string {
		return 'openai_compatible';
	}

	/** {@inheritDoc} */
	public static function label(): string {
		return __( 'OpenAI-compatible', 'autonewshost' );
	}

	/** {@inheritDoc} */
	public static function fields(): array {
		return array(
			'base_url'      => array( __( 'Base URL (ends with /v1)', 'autonewshost' ), 'url', 'http://localhost:1234/v1' ),
			'api_key'       => array( __( 'API key (if needed)', 'autonewshost' ), 'password', '' ),
			'model'         => array( __( 'Model for checks', 'autonewshost' ), 'text', '' ),
			'model_routine' => array( __( 'Model for routine tasks (empty = same as checks)', 'autonewshost' ), 'text', '' ),
			'model_hard'    => array( __( 'Model for hard cases (empty = same as checks)', 'autonewshost' ), 'text', '' ),
			'free'          => array(
				__( 'Free of charge (own server): runs without a limit', 'autonewshost' ),
				'select',
				'0',
				array(
					'0' => __( 'No, it costs money', 'autonewshost' ),
					'1' => __( 'Yes, free or local', 'autonewshost' ),
				),
			),
		);
	}

	/** {@inheritDoc} */
	public static function external_service(): array {
		return array(
			'name'        => __( 'OpenAI-compatible server at the address you enter', 'autonewshost' ),
			'purpose'     => __( 'Checks and grouping decisions.', 'autonewshost' ),
			'data'        => __( 'Titles and texts of the reports of an event and the check instructions.', 'autonewshost' ),
			'terms_url'   => '',
			'privacy_url' => '',
		);
	}

	/** {@inheritDoc} */
	public static function legacy(): ?Connection {
		return self::legacy_connection();
	}

	/** {@inheritDoc} */
	public function status( Connection $c ): Status {
		$self = new static( $c );
		return $self->run_status(
			function () use ( $self ): array {
				if ( 'openai' === static::id() && 'empty' === self::key_kind( $self->setting( 'api_key' ) ) ) {
					throw new AiException( esc_html__( 'No key entered.', 'autonewshost' ) );
				}
				$model = $self->setting( 'model' );
				$data  = Http::ok( 'GET', $self->base() . '/models' . ( static::id() === 'openai' && '' !== $model ? '/' . rawurlencode( $model ) : '' ), $self->headers(), null, 8 );
				$found = null;
				if ( is_array( $data ) && isset( $data['data'] ) && '' !== $model ) {
					$found = in_array( $model, array_column( (array) $data['data'], 'id' ), true );
					if ( false === $found && static::id() === 'openai_compatible' && count( (array) $data['data'] ) > 0 ) {
						/* translators: %s: model name */
						throw new AiException( esc_html( sprintf( __( 'Server reachable, but model %s is not offered.', 'autonewshost' ), $model ) ) );
					}
				}
				return array(
					'model' => '' !== $model ? $model : null,
					'quota' => $self->own_quota( '1' === $self->setting( 'free' ) ),
				);
			},
			static::paid() && '1' !== $self->setting( 'free' )
		);
	}

	/**
	 * Request headers.
	 *
	 * @return array<string,string>
	 */
	protected function headers(): array {
		$key = $this->setting( 'api_key' );
		return '' === $key ? array() : array( 'Authorization' => 'Bearer ' . $key );
	}

	/**
	 * Base URL without trailing slash.
	 */
	protected function base(): string {
		return untrailingslashit( $this->setting( 'base_url' ) );
	}

	/** {@inheritDoc} */
	public function complete( string $system, string $user, array $schema ): array {
		return $this->ask( $system, $user, $schema );
	}

	/**
	 * One call without tools.
	 *
	 * @param string                                    $system System prompt.
	 * @param string                                    $user   User prompt.
	 * @param array<string,mixed>                       $schema JSON schema.
	 * @param array<int,array{type:string,data:string}> $images Pictures, only for servers that take them.
	 * @return array<mixed>
	 * @throws AiException On failure.
	 */
	protected function ask( string $system, string $user, array $schema, array $images = array() ): array {
		return $this->guarded(
			function () use ( $system, $user, $schema, $images ): array {
				$data = $this->chat( $system, $user, $schema, $images );
				$use  = is_array( $data ) ? (array) ( $data['usage'] ?? array() ) : array();
				return array(
					self::parse( $data ),
					$this->cost( (int) ( $use['prompt_tokens'] ?? 0 ), (int) ( $use['completion_tokens'] ?? 0 ) ),
					array( (int) ( $use['prompt_tokens'] ?? 0 ), (int) ( $use['completion_tokens'] ?? 0 ), (int) ( $use['completion_tokens_details']['reasoning_tokens'] ?? 0 ) ),
				);
			},
			$this->estimate( $system, $user, count( $images ) )
		);
	}

	/** {@inheritDoc} */
	public function tools_ready(): bool {
		return Tools::ready( $this->connection );
	}

	/** {@inheritDoc} */
	public function complete_with_tools( string $system, string $user, array $schema ): array {
		$out = $this->guarded(
			function () use ( $system, $user, $schema ): array {
				$run = Loop::run( $this, $this->connection, $system, $user, $schema );
				return array( $run, $this->cost( $run['tokens'][0], $run['tokens'][1] ), array( $run['tokens'][0], $run['tokens'][1], 0 ) );
			},
			$this->estimate( $system, $user )
		);
		return array(
			'answer' => $out['answer'],
			'tools'  => $out['tools'],
		);
	}

	/** {@inheritDoc} */
	public function tool_round( array $messages, array $functions ): array {
		$body    = array(
			'model'    => $this->model(),
			'messages' => $messages,
			'tools'    => array_map(
				static fn( array $f ): array => array(
					'type'     => 'function',
					'function' => $f,
				),
				$functions
			),
		);
		$data    = Http::ok( 'POST', $this->base() . '/chat/completions', $this->headers(), $body, 600 );
		$message = is_array( $data ) && is_array( $data['choices'][0]['message'] ?? null ) ? $data['choices'][0]['message'] : array();
		$calls   = array();
		foreach ( (array) ( $message['tool_calls'] ?? array() ) as $i => $call ) {
			$fn   = is_array( $call ) ? (array) ( $call['function'] ?? array() ) : array();
			$args = $fn['arguments'] ?? array();
			if ( is_string( $args ) ) {
				$args = json_decode( $args, true );
			}
			if ( '' !== (string) ( $fn['name'] ?? '' ) ) {
				$calls[] = array(
					'id'   => (string) ( $call['id'] ?? 'call_' . $i ),
					'name' => (string) $fn['name'],
					'args' => is_array( $args ) ? $args : array(),
				);
			}
		}
		$use = is_array( $data ) ? (array) ( $data['usage'] ?? array() ) : array();
		return array(
			'message' => $message,
			'content' => is_string( $message['content'] ?? null ) ? $message['content'] : '',
			'calls'   => $calls,
			'tokens'  => array( (int) ( $use['prompt_tokens'] ?? 0 ), (int) ( $use['completion_tokens'] ?? 0 ) ),
		);
	}

	/** {@inheritDoc} */
	public function tool_result( string $id, string $name, string $text ): array {
		return array(
			'role'         => 'tool',
			'tool_call_id' => $id,
			'content'      => $text,
		);
	}

	/** {@inheritDoc} */
	public function tool_final( array $messages, array $schema ): array {
		$data = $this->chat_messages( $messages, $schema );
		$use  = is_array( $data ) ? (array) ( $data['usage'] ?? array() ) : array();
		return array(
			'answer' => self::parse( $data ),
			'tokens' => array( (int) ( $use['prompt_tokens'] ?? 0 ), (int) ( $use['completion_tokens'] ?? 0 ) ),
		);
	}

	/**
	 * Sends the chat completion request.
	 *
	 * @param string              $system System prompt.
	 * @param string              $user   User prompt.
	 * @param array<string,mixed> $schema JSON schema.
	 * @param array<int,array{type:string,data:string}> $images Pictures.
	 * @return mixed Decoded response.
	 * @throws AiException On failure.
	 */
	private function chat( string $system, string $user, array $schema, array $images = array() ) {
		$content = $user;
		if ( $images ) {
			$content = array(
				array(
					'type' => 'text',
					'text' => $user,
				),
			);
			foreach ( $images as $image ) {
				$content[] = array(
					'type'      => 'image_url',
					'image_url' => array( 'url' => 'data:' . $image['type'] . ';base64,' . $image['data'] ),
				);
			}
		}
		return $this->chat_messages(
			array(
				array(
					'role'    => 'system',
					'content' => $system,
				),
				array(
					'role'    => 'user',
					'content' => $content,
				),
			),
			$schema
		);
	}

	/**
	 * Sends a chat completion request for messages, the answer in the schema.
	 *
	 * @param array<int,array<string,mixed>> $messages Messages.
	 * @param array<string,mixed>            $schema   JSON schema.
	 * @return mixed Decoded response.
	 * @throws AiException On failure.
	 */
	private function chat_messages( array $messages, array $schema ) {
		$body                  = array(
			'model'           => $this->model(),
			'messages'        => $messages,
			'response_format' => array(
				'type'        => 'json_schema',
				'json_schema' => array(
					'name'   => 'autonewshost',
					'strict' => true,
					'schema' => $schema,
				),
			),
		);
		list( $status, $data ) = Http::request( 'POST', $this->base() . '/chat/completions', $this->headers(), $body, 600 );
		if ( 400 === $status ) {
			// Some compatible servers know only plain JSON mode.
			$body['response_format']         = array( 'type' => 'json_object' );
			$body['messages'][0]['content'] .= "\n\nAnswer only with JSON following this schema:\n" . wp_json_encode( $schema );
			$data                            = Http::ok( 'POST', $this->base() . '/chat/completions', $this->headers(), $body, 600 );
		} elseif ( $status < 200 || $status >= 300 ) {
			throw new AiException( esc_html( sprintf( 'HTTP %d', $status ) ) );
		}
		return $data;
	}

	/**
	 * Extracts the JSON answer from a chat completion.
	 *
	 * @param mixed $data Decoded response.
	 * @return array<mixed>
	 * @throws AiException When the answer is missing or refused.
	 */
	public static function parse( $data ): array {
		$message = is_array( $data ) ? ( $data['choices'][0]['message'] ?? null ) : null;
		if ( ! is_array( $message ) && is_array( $data['error'] ?? null ) ) { // OpenRouter reports some failures with status 200.
			throw new AiException( esc_html( sprintf( 'HTTP %d %s', (int) ( $data['error']['code'] ?? 0 ), is_string( $data['error']['message'] ?? null ) ? $data['error']['message'] : '' ) ) );
		}
		if ( ! is_array( $message ) ) {
			throw new AiException( esc_html__( 'Empty answer.', 'autonewshost' ) );
		}
		if ( ! empty( $message['refusal'] ) ) {
			/* translators: %s: refusal message */
			throw new AiException( esc_html( sprintf( __( 'Declined: %s', 'autonewshost' ), $message['refusal'] ) ) );
		}
		return Http::json_from_text( (string) ( $message['content'] ?? '' ) );
	}

	/**
	 * Kind of key from its prefix, checked locally. The prefix is neither stored nor shown.
	 *
	 * Only for OpenAI itself: project (sk-proj-), service account (sk-svcacct-) and admin (sk-admin…)
	 * keys are named in OpenAI's key documentation; a plain sk- key is an older one. Other servers
	 * (OpenAI-compatible) have no such scheme, so a key there is just "other".
	 *
	 * @param string $key API key.
	 * @return string empty|project|service_account|admin|legacy|other.
	 */
	public static function key_kind( string $key ): string {
		$key = trim( $key );
		if ( '' === $key ) {
			return 'empty';
		}
		if ( str_starts_with( $key, 'sk-proj-' ) ) {
			return 'project';
		}
		if ( str_starts_with( $key, 'sk-svcacct-' ) ) {
			return 'service_account';
		}
		if ( str_starts_with( $key, 'sk-admin' ) ) {
			return 'admin';
		}
		return str_starts_with( $key, 'sk-' ) ? 'legacy' : 'other';
	}

	/**
	 * Reads what the key can do. Only GET /models, no tokens used; nothing is created.
	 *
	 * An admin-looking key is not held back: OpenAI documents the prefix only as an example and
	 * does not say what such a key may call, so the answer of the API decides and the result carries a hint.
	 *
	 * @return array<string,mixed> Result, also stored by the caller (see ConnectionsPage::openai_rights_lines()).
	 */
	public function inspect(): array {
		$own    = 'openai' !== static::id();
		$kind   = $own ? ( '' === trim( $this->setting( 'api_key' ) ) ? 'none' : 'other' ) : self::key_kind( $this->setting( 'api_key' ) );
		$result = array(
			'provider'    => static::id(),
			'checked'     => time(),
			'kind'        => $kind,
			'valid'       => null,
			'http'        => null,
			'models'      => null,
			'model'       => $this->setting( 'model' ),
			'model_found' => null,
			'shutdown'    => '',
			'rate'        => array(),
		);
		if ( 'empty' === $kind ) {
			return $result; // Nothing is sent without a key for OpenAI itself.
		}
		try {
			list( $status, $data, $received ) = Http::request_full( 'GET', $this->base() . '/models', $this->headers(), null, 15 );
		} catch ( AiException $e ) {
			$result['error'] = Base::friendly( \Autonewshost\Newsdesk\Connections\Secrets::mask( $e->getMessage(), $this->connection ) );
			return $result;
		}
		$result['http']  = $status;
		$result['valid'] = $status >= 200 && $status < 300;
		$result['rate']  = self::rate_limits( $received );
		if ( $result['valid'] ) {
			$list                  = is_array( $data ) ? (array) ( $data['data'] ?? array() ) : array();
			$result['models']      = count( $list );
			$result['model_found'] = '' === $result['model'] ? null : false;
			foreach ( $list as $model ) {
				if ( is_array( $model ) && '' !== $result['model'] && ( $model['id'] ?? '' ) === $result['model'] ) {
					$result['model_found'] = true;
					$shutdown              = $model['shutdown_date'] ?? '';
					$result['shutdown']    = is_numeric( $shutdown ) && (int) $shutdown > 0 ? gmdate( 'Y-m-d', (int) $shutdown ) : ( is_string( $shutdown ) ? $shutdown : '' );
				}
			}
		}
		return $result;
	}

	/**
	 * The x-ratelimit-* headers of a response.
	 *
	 * @param array<string,string> $headers Headers, names in lower case.
	 * @return array<string,string>
	 */
	public static function rate_limits( array $headers ): array {
		$out = array();
		foreach ( $headers as $name => $value ) {
			if ( str_starts_with( $name, 'x-ratelimit-' ) ) {
				$out[ $name ] = $value;
			}
		}
		return $out;
	}

	/**
	 * The models the server lists (GET /models). Only reads; no model is called. OpenRouter also
	 * gives the price per token, which becomes the price per million tokens.
	 *
	 * @return array{models:array<int,array<string,mixed>>,error:string}
	 */
	public function catalog(): array {
		if ( 'openai' !== static::id() && '' === trim( $this->base() ) ) {
			return array(
				'models' => array(),
				'error'  => __( 'No address entered.', 'autonewshost' ),
			);
		}
		try {
			list( $status, $data ) = Http::request( 'GET', $this->base() . '/models', $this->headers(), null, 15 );
		} catch ( AiException $e ) {
			return array(
				'models' => array(),
				'error'  => self::friendly( \Autonewshost\Newsdesk\Connections\Secrets::mask( $e->getMessage(), $this->connection ) ),
			);
		}
		if ( $status < 200 || $status >= 300 ) {
			/* translators: %d: HTTP status. */
			$error = sprintf( __( 'The list of models could not be read (HTTP %d).', 'autonewshost' ), $status );
			return array(
				'models' => array(),
				'error'  => $error,
			);
		}
		$models = array();
		foreach ( (array) ( is_array( $data ) ? ( $data['data'] ?? array() ) : array() ) as $model ) {
			if ( ! is_array( $model ) ) {
				continue;
			}
			$entry = array(
				'id'   => (string) ( $model['id'] ?? '' ),
				'name' => (string) ( $model['name'] ?? $model['id'] ?? '' ),
			);
			$price = $model['pricing'] ?? null;
			if ( is_array( $price ) && is_numeric( $price['prompt'] ?? null ) && is_numeric( $price['completion'] ?? null ) ) {
				$entry['price'] = array( (float) $price['prompt'] * 1000000, (float) $price['completion'] * 1000000 );
			}
			$shutdown = $model['shutdown_date'] ?? '';
			if ( is_numeric( $shutdown ) && (int) $shutdown > 0 ) {
				$entry['retires_at'] = gmdate( 'Y-m-d', (int) $shutdown );
			}
			$models[] = $entry;
		}
		return $models
			? array(
				'models' => $models,
				'error'  => '',
			)
			: array(
				'models' => array(),
				'error'  => __( 'The server named no models.', 'autonewshost' ),
			);
	}

	/** {@inheritDoc} */
	public function test(): string {
		if ( 'openai' === static::id() && 'empty' === self::key_kind( $this->setting( 'api_key' ) ) ) {
			throw new AiException( esc_html__( 'No key entered.', 'autonewshost' ) );
		}
		$data = Http::ok( 'GET', $this->base() . '/models', $this->headers(), null, 15 );
		/* translators: %d: number of models */
		return sprintf( __( 'Connected, %d models available.', 'autonewshost' ), count( (array) ( $data['data'] ?? array() ) ) );
	}
}
