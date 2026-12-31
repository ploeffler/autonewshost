<?php
/**
 * Reads and writes environments and scenes in the library of the fal account.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Secrets;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.

/**
 * The way into fal over MCP, with the server fal offers for assistants, signed in with the key of
 * the connection: the library, and the tools McpJobs orders with. That server can also delete and
 * take entries out of collections; only the tools and operations listed here are ever sent.
 *
 * Every method throws a RelayError.
 */
final class Relay {

	public const URL = 'https://mcp.fal.ai/mcp-relay';

	private const VERSION = '2025-06-18';
	private const TIMEOUT = 60;
	private const ROWS    = 100;
	private const PAGES   = 50;

	/**
	 * Kinds of entries used here.
	 */
	public const TYPES = array( 'environment', 'scene' );

	/**
	 * Kind of entry that holds the reference pictures of the station style.
	 */
	public const STYLE = 'style';

	/**
	 * What the entries of studios need. Checked before the first request.
	 */
	private const STUDIOS = array(
		'library_search' => array( 'list_entities', 'get_entity' ),
		'library_create' => array( 'create_entity' ),
		'library_update' => array( 'update_entity' ),
	);

	/**
	 * Permitted operations by tool, with the fields that may be sent.
	 */
	private const OPERATIONS = array(
		'library_search' => array(
			'list_entities'    => array( 'types', 'limit', 'offset' ),
			'get_entity'       => array( 'id' ),
			'list_collections' => array( 'limit', 'offset' ),
			'search_assets'    => array( 'collectionId', 'mediaTypes', 'limit', 'cursor' ),
		),
		'library_create' => array(
			'create_entity'        => array( 'type', 'name', 'description', 'handle', 'referenceImages', 'coverImageUrl', 'metadata' ),
			'create_collection'    => array( 'name', 'description', 'parentCollectionId' ),
			'save_asset'           => array( 'url', 'type' ),
			'set_collection_asset' => array( 'collectionId', 'assetRecordId', 'included' ),
		),
		'library_update' => array(
			'update_entity'     => array( 'id', 'name', 'description', 'referenceImages', 'coverImageUrl' ),
			'update_collection' => array( 'id', 'description' ),
		),
	);

	/**
	 * Tools for orders, with the fields that may be sent. See McpJobs.
	 */
	private const JOBS = array(
		'estimate_cost'          => array( 'endpoint_id', 'input' ),
		'submit_jobs'            => array( 'requests', 'max_cost_usd' ),
		'get_submission'         => array( 'submission_key' ),
		'wait_for_jobs'          => array( 'jobs', 'timeout_seconds' ),
		'cancel_job'             => array( 'endpoint_id', 'request_id', 'cancel_url' ),
		'search_request_history' => array( 'endpoint_ids', 'include_payloads', 'limit', 'cursor' ),
	);

	/**
	 * Fields of one order in submit_jobs.
	 */
	private const ORDER = array( 'index', 'endpoint_id', 'input', 'submission_key' );

	/**
	 * Number of the last request.
	 *
	 * @var int
	 */
	private int $number = 0;

	/**
	 * Session given by the server, if it gives one.
	 *
	 * @var string
	 */
	private string $session = '';

	/**
	 * Whether this server was greeted and its tools are as expected.
	 *
	 * @var bool
	 */
	private bool $ready = false;

	/**
	 * Why the server could not be greeted, so that a server that hangs is waited for only once.
	 *
	 * @var RelayError|null
	 */
	private ?RelayError $refusal = null;

	/**
	 * Input schemas of the tools of the server, by name.
	 *
	 * @var array<string,mixed>
	 */
	private array $tools = array();

	/**
	 * Name of the account, once fal has said it.
	 *
	 * @var string
	 */
	private string $account = '';

	/**
	 * Whether the server was greeted and its tools are listed.
	 *
	 * @var bool
	 */
	private bool $greeted = false;

	/**
	 * Creates the client.
	 *
	 * @param Connection $connection Connection with a key.
	 */
	public function __construct( private readonly Connection $connection ) {
	}

	/**
	 * Name of the account the key belongs to; empty until fal has answered a request with it.
	 */
	public function account(): string {
		return $this->account;
	}

	/**
	 * Greets the server and compares its tools with what is needed here. Reads only.
	 *
	 * @throws RelayError If a tool is missing or was changed.
	 */
	public function prepare(): void {
		if ( $this->refusal ) {
			throw $this->refusal;
		}
		if ( $this->ready ) {
			return;
		}
		try {
			$this->greet();
			foreach ( self::STUDIOS as $tool => $operations ) {
				foreach ( $operations as $operation ) {
					if ( ! self::fits( $this->tools[ $tool ] ?? null, $operation, self::OPERATIONS[ $tool ][ $operation ], self::TYPES ) ) {
						throw self::changed( $tool, $operation );
					}
				}
			}
			$this->ready = true;
		} catch ( RelayError $e ) {
			$this->refusal = $e;
			throw $e;
		}
	}

	/**
	 * Whether a tool for orders is there and takes what would be sent. Reads only.
	 *
	 * @param string   $tool   Tool.
	 * @param string[] $fields Fields that would be sent.
	 * @throws RelayError If not; nothing was sent then.
	 */
	public function offers( string $tool, array $fields ): void {
		try {
			$this->greet();
		} catch ( RelayError $e ) {
			throw new RelayError( $e->getMessage(), $e->status, false, true );
		}
		$schema = $this->tools[ $tool ] ?? null;
		$known  = is_array( $schema ) ? (array) ( $schema['properties'] ?? array() ) : array();
		$fit    = $known && ! array_diff( $fields, self::JOBS[ $tool ] ?? array() ) && ! array_diff( $fields, array_keys( $known ) ) && ! array_diff( (array) ( $schema['required'] ?? array() ), $fields );
		if ( $fit && 'submit_jobs' === $tool ) {
			$item = (array) ( $known['requests']['items']['properties'] ?? array() );
			$fit  = ! array_diff( self::ORDER, array_keys( $item ) ) && ! array_diff( (array) ( $known['requests']['items']['required'] ?? array() ), self::ORDER );
		}
		if ( ! $fit ) {
			throw self::changed( $tool, 'arguments' );
		}
	}

	/**
	 * Calls one of the tools for orders.
	 *
	 * @param string              $tool   Tool.
	 * @param array<string,mixed> $fields Arguments.
	 * @return array<int|string,mixed> Data of the answer.
	 * @throws RelayError If it fails; `unsent` if the tool was never called.
	 */
	public function tool( string $tool, array $fields ): array {
		$this->offers( $tool, array_keys( $fields ) );
		return $this->answer( $tool, $fields );
	}

	/**
	 * The first requests of a connection.
	 *
	 * @throws RelayError If there is no usable answer.
	 */
	private function greet(): void {
		if ( $this->greeted ) {
			return;
		}
		$this->request(
			'initialize',
			array(
				'protocolVersion' => self::VERSION,
				'capabilities'    => new \stdClass(),
				'clientInfo'      => array(
					'name'    => 'autonewshost',
					'version' => '1',
				),
			)
		);
		$this->send( array( 'method' => 'notifications/initialized' ) );
		$tools  = array();
		$cursor = '';
		for ( $page = 0; $page < 10; $page++ ) {
			$answer = $this->request( 'tools/list', '' === $cursor ? array() : array( 'cursor' => $cursor ) );
			foreach ( (array) ( $answer['tools'] ?? array() ) as $tool ) {
				if ( is_array( $tool ) && is_string( $tool['name'] ?? null ) ) {
					$tools[ $tool['name'] ] = $tool['inputSchema'] ?? null;
				}
			}
			$cursor = is_string( $answer['nextCursor'] ?? null ) ? $answer['nextCursor'] : '';
			if ( '' === $cursor ) {
				break;
			}
		}
		$this->tools   = $tools;
		$this->greeted = true;
	}

	/**
	 * All entries of some kinds of the account.
	 *
	 * @param string[] $types Kinds of entry.
	 * @return array{items:array<string,array<string,mixed>>,complete:bool} Entries by id.
	 * @throws RelayError If fal gives no usable answer.
	 */
	public function entries( array $types = self::TYPES ): array {
		$items = array();
		for ( $page = 0; $page < self::PAGES; $page++ ) {
			$data = $this->call(
				'library_search',
				'list_entities',
				array(
					'types'  => $types,
					'limit'  => self::ROWS,
					'offset' => $page * self::ROWS,
				)
			);
			$rows = array_is_list( $data ) ? $data : ( $data['items'] ?? $data['entities'] ?? null );
			if ( ! is_array( $rows ) ) {
				throw self::unexpected( false );
			}
			foreach ( $rows as $row ) {
				$entry = self::entry( $row );
				if ( ! $entry ) {
					throw self::unexpected( false );
				}
				$items[ $entry['id'] ] = $entry;
			}
			if ( count( $rows ) < self::ROWS ) {
				return array(
					'items'    => $items,
					'complete' => true,
				);
			}
		}
		return array(
			'items'    => $items,
			'complete' => false,
		);
	}

	/**
	 * One entry.
	 *
	 * @param string $id Id at fal.
	 * @return array<string,mixed>|null Null if the account has no such entry.
	 * @throws RelayError If fal gives no usable answer.
	 */
	public function find( string $id ): ?array {
		try {
			$entry = self::entry( $this->call( 'library_search', 'get_entity', array( 'id' => $id ) ) );
		} catch ( RelayError $e ) {
			if ( 404 === $e->status ) {
				return null;
			}
			throw $e;
		}
		if ( ! $entry ) {
			throw self::unexpected( false );
		}
		return $entry;
	}

	/**
	 * Creates an entry. Never call it again after an unclear error without looking first.
	 *
	 * @param array<string,mixed> $fields type, name, description, referenceImages, metadata.
	 * @return array<string,mixed> Entry.
	 * @throws RelayError If it fails or the result is unclear.
	 */
	public function create( array $fields ): array {
		$entry = self::entry( $this->call( 'library_create', 'create_entity', $fields ) );
		if ( ! $entry ) {
			throw self::unexpected( true );
		}
		return $entry;
	}

	/**
	 * Changes an entry. Fields that are left out stay as they are.
	 *
	 * @param string              $id     Id at fal.
	 * @param array<string,mixed> $fields name, description, referenceImages, coverImageUrl.
	 * @return array<string,mixed> Entry.
	 * @throws RelayError If it fails or the result is unclear.
	 */
	public function update( string $id, array $fields ): array {
		$entry = self::entry( $this->call( 'library_update', 'update_entity', array( 'id' => $id ) + $fields ) );
		if ( ! $entry ) {
			throw self::unexpected( true );
		}
		return $entry;
	}

	/**
	 * Whether a tool offers an operation with these fields, and asks for no others.
	 *
	 * @param mixed    $schema    Input schema of the tool.
	 * @param string   $operation Operation.
	 * @param string[] $fields    Fields sent.
	 * @param string[] $types     Kinds of entries that must be known, for operations on entries.
	 */
	private static function fits( $schema, string $operation, array $fields, array $types ): bool {
		$request = is_array( $schema ) ? ( $schema['properties']['request'] ?? null ) : null;
		if ( ! is_array( $request ) || array_diff( (array) ( $schema['required'] ?? array() ), array( 'request' ) ) ) {
			return false;
		}
		foreach ( (array) ( $request['anyOf'] ?? $request['oneOf'] ?? array( $request ) ) as $form ) {
			$known = is_array( $form ) ? ( $form['properties'] ?? null ) : null;
			if ( ! is_array( $known ) || ! in_array( $operation, (array) ( $known['operation']['const'] ?? $known['operation']['enum'] ?? array() ), true ) ) {
				continue;
			}
			$offered = $types ? ( $known['type']['enum'] ?? $known['types']['items']['enum'] ?? $types ) : array();
			return ! array_diff( $fields, array_keys( $known ) )
				&& ! array_diff( (array) ( $form['required'] ?? array() ), $fields, array( 'operation' ) )
				&& ! array_diff( $types, (array) $offered );
		}
		return false;
	}

	/**
	 * Calls one of the permitted operations.
	 *
	 * @param string              $tool      Tool.
	 * @param string              $operation Operation.
	 * @param array<string,mixed> $fields    Fields.
	 * @return array<int|string,mixed> Data of the answer.
	 * @throws RelayError If it fails.
	 */
	public function call( string $tool, string $operation, array $fields ): array {
		// Taking a picture out of a collection is the same operation with another value.
		if ( array_diff( array_keys( $fields ), self::OPERATIONS[ $tool ][ $operation ] ?? array() ) || true !== ( $fields['included'] ?? true ) ) {
			throw new RelayError( 'fal.ai: this request is not permitted.' );
		}
		try {
			$this->prepare();
		} catch ( RelayError $e ) {
			throw new RelayError( $e->getMessage(), $e->status, false, true );
		}
		$types = match ( $operation ) {
			'create_entity' => array( (string) ( $fields['type'] ?? '' ) ),
			'list_entities' => (array) ( $fields['types'] ?? array() ),
			default         => array(),
		};
		if ( ! self::fits( $this->tools[ $tool ] ?? null, $operation, array_keys( $fields ), $types ) ) {
			throw self::changed( $tool, $operation );
		}
		return $this->answer( $tool, array( 'request' => array( 'operation' => $operation ) + $fields ) );
	}

	/**
	 * Sends a call and reads what the tool says.
	 *
	 * @param string              $tool      Tool.
	 * @param array<string,mixed> $arguments Arguments.
	 * @return array<int|string,mixed>
	 * @throws RelayError If it fails.
	 */
	private function answer( string $tool, array $arguments ): array {
		$result = $this->request(
			'tools/call',
			array(
				'name'      => $tool,
				'arguments' => $arguments,
			)
		);
		$data   = is_array( $result['structuredContent'] ?? null ) ? $result['structuredContent'] : null;
		foreach ( (array) ( $result['content'] ?? array() ) as $part ) {
			$text = is_array( $part ) && is_string( $part['text'] ?? null ) ? $part['text'] : '';
			if ( preg_match( '/^fal account: (.+) \([^()]*\)\.?$/m', $text, $found ) ) {
				$this->account = sanitize_text_field( $found[1] );
			}
			$decoded = json_decode( $text, true );
			$data    = $data ?? ( is_array( $decoded ) ? $decoded : null );
		}
		if ( ! empty( $result['isError'] ) ) {
			$status = (int) ( $data['http_status'] ?? 0 );
			throw $this->error( $status, is_string( $data['error'] ?? null ) ? $data['error'] : '' );
		}
		if ( null === $data ) {
			throw self::unexpected( true );
		}
		return $data;
	}

	/**
	 * The rows of a list, which may be the answer itself or lie in one of its fields.
	 *
	 * @param array<int|string,mixed> $data Answer.
	 * @return array<int,array<string,mixed>>
	 * @throws RelayError If there is no list.
	 */
	public static function rows( array $data ): array {
		$rows = array_is_list( $data ) ? $data : ( $data['items'] ?? $data['entities'] ?? $data['collections'] ?? $data['result'] ?? null );
		if ( ! is_array( $rows ) || array_filter( $rows, static fn( $row ): bool => ! is_array( $row ) || ! is_string( $row['id'] ?? $row['assetRecordId'] ?? $row['assetId'] ?? null ) ) ) {
			throw self::unexpected( false );
		}
		return array_values( $rows );
	}

	/**
	 * Sends a request and returns its result.
	 *
	 * @param string              $method Method of the protocol.
	 * @param array<string,mixed> $params Parameters.
	 * @return array<string,mixed>
	 * @throws RelayError If it fails.
	 */
	private function request( string $method, array $params ): array {
		$id     = ++$this->number;
		$answer = $this->send(
			array(
				'id'     => $id,
				'method' => $method,
				'params' => $params ? $params : new \stdClass(),
			)
		);
		foreach ( self::messages( $answer ) as $message ) {
			if ( ( $message['id'] ?? null ) !== $id ) {
				continue;
			}
			if ( is_array( $message['error'] ?? null ) ) {
				// Wrong method or parameters: fal has not started anything.
				$refused = in_array( (int) ( $message['error']['code'] ?? 0 ), array( -32600, -32601, -32602 ), true );
				throw $this->error( $refused ? 400 : 0, is_string( $message['error']['message'] ?? null ) ? $message['error']['message'] : '' );
			}
			if ( is_array( $message['result'] ?? null ) ) {
				return $message['result'];
			}
		}
		throw self::unexpected( true );
	}

	/**
	 * Sends one message.
	 *
	 * @param array<string,mixed> $message Message without the version of JSON-RPC.
	 * @return array<string,mixed> Answer of WordPress.
	 * @throws RelayError If there is no successful answer.
	 */
	private function send( array $message ): array {
		$headers = array(
			'Authorization' => 'Key ' . $this->connection->get( 'key' ),
			'Content-Type'  => 'application/json',
			'Accept'        => 'application/json, text/event-stream',
		);
		if ( 'initialize' !== $message['method'] ) {
			$headers['MCP-Protocol-Version'] = self::VERSION;
		}
		if ( '' !== $this->session ) {
			$headers['Mcp-Session-Id'] = $this->session;
		}
		$answer = wp_safe_remote_post(
			self::URL,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => (string) wp_json_encode( array( 'jsonrpc' => '2.0' ) + $message ),
			)
		);
		if ( is_wp_error( $answer ) ) {
			throw new RelayError( __( 'There is no connection to fal at the moment.', 'autonewshost' ), 0, true );
		}
		$code = (int) wp_remote_retrieve_response_code( $answer );
		if ( $code < 200 || $code > 299 ) {
			throw $this->error( $code, '' );
		}
		$session = wp_remote_retrieve_header( $answer, 'mcp-session-id' );
		if ( is_string( $session ) && preg_match( '/^[\x21-\x7E]{1,200}$/', $session ) ) {
			$this->session = $session;
		}
		return $answer;
	}

	/**
	 * Messages of an answer, which is JSON or an event stream.
	 *
	 * @param array<string,mixed> $answer Answer of WordPress.
	 * @return array<int,array<string,mixed>>
	 */
	private static function messages( array $answer ): array {
		$body   = wp_remote_retrieve_body( $answer );
		$bodies = array( $body );
		if ( ! is_array( json_decode( $body, true ) ) ) {
			$bodies = array();
			foreach ( (array) preg_split( '/(?:\r\n|\r|\n){2,}/', $body ) as $event ) {
				preg_match_all( '/^data: ?(.*)$/m', str_replace( array( "\r\n", "\r" ), "\n", (string) $event ), $lines );
				$bodies[] = implode( "\n", $lines[1] );
			}
		}
		return array_values( array_filter( array_map( static fn( string $text ) => json_decode( $text, true ), $bodies ), 'is_array' ) );
	}

	/**
	 * What is used of an entry.
	 *
	 * @param mixed $row Row of fal.
	 * @return array{id:string,type:string,name:string,description:string,metadata:array<string,mixed>,references:array<int,array{asset:string,url:string}>}|null
	 */
	private static function entry( $row ): ?array {
		$row = is_array( $row ) && is_array( $row['entity'] ?? null ) ? $row['entity'] : $row;
		if ( ! is_array( $row ) || ! is_string( $row['id'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_-]{1,200}$/', $row['id'] ) ) {
			return null;
		}
		$references = array();
		foreach ( (array) ( $row['references'] ?? array() ) as $reference ) {
			if ( is_array( $reference ) ) {
				$references[] = array(
					'asset' => is_string( $reference['assetRecordId'] ?? null ) ? $reference['assetRecordId'] : '',
					'url'   => is_string( $reference['url'] ?? null ) ? $reference['url'] : '',
				);
			}
		}
		return array(
			'id'          => $row['id'],
			'type'        => is_string( $row['type'] ?? null ) ? $row['type'] : '',
			'name'        => is_string( $row['name'] ?? null ) ? $row['name'] : '',
			'description' => is_string( $row['description'] ?? null ) ? $row['description'] : '',
			'metadata'    => is_array( $row['metadata'] ?? null ) ? $row['metadata'] : array(),
			'references'  => $references,
		);
	}

	/**
	 * Explains an error of fal.
	 *
	 * @param int    $status HTTP status, 0 if unknown.
	 * @param string $text   Message of fal.
	 */
	private function error( int $status, string $text ): RelayError {
		$text    = (string) preg_replace( '#https?://\S+#i', '…', sanitize_text_field( Secrets::mask( $text, $this->connection ) ) );
		$text    = mb_substr( trim( $text ), 0, 200 );
		$details = trim( ( $status ? 'HTTP ' . $status : '' ) . ( '' === $text ? '' : ' ' . $text ) );
		if ( 401 === $status || 403 === $status ) {
			/* translators: %s: error message of the service. */
			$message = sprintf( __( 'fal refuses access to its library with this key (%s). The account may have no "Assets" yet, or the key has too few rights. An administrator can check both.', 'autonewshost' ), $details );
		} elseif ( 429 === $status ) {
			$message = __( 'fal gets too many requests at the moment. Try again in a minute.', 'autonewshost' );
		} else {
			/* translators: %s: error message of the service. */
			$message = sprintf( __( 'fal does not answer as expected (%s).', 'autonewshost' ), '' === $details ? '–' : $details );
		}
		return new RelayError( $message, $status, $status < 400 || 408 === $status || $status > 499 );
	}

	/**
	 * The error for a tool that is no longer as expected.
	 *
	 * @param string $tool      Tool.
	 * @param string $operation Operation.
	 */
	private static function changed( string $tool, string $operation ): RelayError {
		/* translators: %s: name of a function at fal. */
		return new RelayError( sprintf( __( 'fal has changed or removed the access to its library (%s). Nothing is sent until Autonewshost supports the new form.', 'autonewshost' ), $tool . ': ' . $operation ), 0, false, true );
	}

	/**
	 * The error for an answer in an unknown form.
	 *
	 * @param bool $unclear Whether something may have been written.
	 */
	public static function unexpected( bool $unclear ): RelayError {
		return new RelayError( __( 'fal has answered in a form Autonewshost does not know.', 'autonewshost' ), 0, $unclear );
	}
}
