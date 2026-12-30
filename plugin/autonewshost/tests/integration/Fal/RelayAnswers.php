<?php
/**
 * Stands in for the library of fal and its file storage. Everything in it is invented.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsroom\Actor;
use Autonewshost\Studio\FalEntries;
use Autonewshost\Studio\Repository;

/**
 * Needs FalAnswers. Behaves like the server: event stream, tool results as text, errors with the
 * HTTP status inside.
 */
trait RelayAnswers {

	/**
	 * Entries in the account, by id.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	protected array $entries = array();

	/**
	 * Calls of tools as "tool operation", in order.
	 *
	 * @var string[]
	 */
	protected array $calls = array();

	/**
	 * Requests of create_entity and update_entity.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	protected array $writes = array();

	/**
	 * What happens instead, by operation or method: an HTTP status, "lost" (carried out, but the
	 * answer does not arrive), "never" (does not arrive), or a status as tool error: "tool 422".
	 *
	 * @var array<string,int|string>
	 */
	protected array $trouble = array();

	/**
	 * Tools of the server.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	protected array $tools = array();

	/**
	 * Whether the server answers with plain JSON instead of an event stream.
	 *
	 * @var bool
	 */
	protected bool $plain = false;

	/**
	 * Uploads as address => array( type, body ).
	 *
	 * @var array<string,array{0:string,1:string}>
	 */
	protected array $uploads = array();

	/**
	 * Headers of the requests that ask for a place for a file.
	 *
	 * @var array<int,array<string,string>>
	 */
	protected array $places = array();

	protected function connect_library(): void {
		$this->tools = self::relay_tools();
		add_filter( 'pre_http_request', array( $this, 'answer_relay' ), 30, 3 );
	}

	/**
	 * A studio with a picture of the desk whose way into the library was checked.
	 */
	protected function studio_library( int $studio ): void {
		$this->connect_library();
		$file    = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$data    = Repository::get( $studio );
		$picture = array(
			'id'     => $file,
			'source' => 'own photo',
			'rights' => 'all rights',
		);

		$data['scenes']['desk'] = $picture + $data['scenes']['desk'];
		Repository::save( $data, $studio );
		$actor = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( FalEntries::check( $actor, $studio )['check']['ok'] );
	}

	/**
	 * Tools in the form the server describes them, shortened to what matters, and some that must
	 * never be called.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected static function relay_tools(): array {
		$form  = static fn( string $operation, array $fields, array $required ): array => array(
			'type'       => 'object',
			'properties' => array_fill_keys( $fields, array( 'type' => 'string' ) ) + array( 'operation' => array( 'const' => $operation ) ),
			'required'   => array( ...$required, 'operation' ),
		);
		$tool  = static fn( string $name, array ...$forms ): array => array(
			'name'        => $name,
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'request'     => array( 'anyOf' => $forms ),
					'user_intent' => array( 'type' => 'string' ),
				),
				'required'   => array( 'request' ),
			),
		);
		$types = array( 'enum' => array( 'character', 'prop', 'environment', 'style', 'scene' ) );
		$list  = $form( 'list_entities', array( 'limit', 'offset' ), array() );

		$list['properties']['types'] = array( 'items' => $types );

		$create = $form( 'create_entity', array( 'name', 'description', 'handle', 'referenceImages', 'coverImageUrl', 'metadata' ), array( 'type', 'name', 'referenceImages' ) );

		$create['properties']['type'] = $types;
		return array(
			$tool( 'run_model', $form( 'run', array( 'input' ), array( 'input' ) ) ),
			$tool( 'library_search', $form( 'search_assets', array( 'q' ), array() ), $list, $form( 'get_entity', array( 'id' ), array( 'id' ) ) ),
			$tool( 'library_create', $form( 'save_asset', array( 'url' ), array( 'url' ) ), $create ),
			$tool( 'library_update', $form( 'update_entity', array( 'id', 'name', 'description', 'handle', 'referenceImages', 'coverImageUrl', 'metadata' ), array( 'id' ) ), $form( 'delete_entity', array( 'id' ), array( 'id' ) ) ),
		);
	}

	/**
	 * Filter `pre_http_request`.
	 *
	 * @param mixed               $response Answer so far.
	 * @param array<string,mixed> $args     Request.
	 * @param string              $url      Address.
	 * @return mixed
	 */
	public function answer_relay( $response, $args, $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( 'rest.fal.ai' === $host ) {
			$this->places[] = $args['headers'];
			$file           = 'https://v3b.fal.media/files/up' . count( $this->places ) . '.jpg';
			return self::http(
				is_int( $this->trouble['place'] ?? null ) ? array( $this->trouble['place'], '' ) : array(
					200,
					array(
						'upload_url' => $file . '?token=geheim',
						'file_url'   => $file,
					),
				)
			);
		}
		if ( 'PUT' === $args['method'] ) {
			if ( isset( $this->trouble['upload'] ) ) {
				return self::http( array( $this->trouble['upload'], '' ) );
			}
			$this->uploads[ strtok( $url, '?' ) ] = array( $args['headers']['Content-Type'], $args['body'] );
			return self::http( array( 200, '' ) );
		}
		if ( 'mcp.fal.ai' !== $host ) {
			return $response;
		}
		$this->assertSame( 'https://mcp.fal.ai/mcp-relay', $url );
		$this->assertSame( 'Key fal-secret-123:abcdef', $args['headers']['Authorization'] );
		$message = json_decode( $args['body'], true );
		if ( ! isset( $message['id'] ) ) {
			return self::http( array( 202, '' ) );
		}
		$request = $message['params']['arguments']['request'] ?? array();
		$trouble = $this->trouble[ $request['operation'] ?? $message['method'] ] ?? '';
		if ( 'never' === $trouble ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: timed out' );
		}
		if ( is_int( $trouble ) ) {
			return self::http( array( $trouble, array( 'error' => 'Trouble' ) ) );
		}
		$result = match ( $message['method'] ) {
			'initialize' => array(
				'protocolVersion' => '2025-06-18',
				'serverInfo'      => array( 'name' => 'fal-ai' ),
			),
			'tools/list' => array( 'tools' => $this->tools ),
			'tools/call' => $this->tool( $message['params']['name'], $request, (string) $trouble ),
		};
		if ( 'lost' === $trouble ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: timed out' );
		}
		$answer = (string) wp_json_encode(
			array(
				'result'  => $result,
				'jsonrpc' => '2.0',
				'id'      => $message['id'],
			)
		);
		return self::http( array( 200, $this->plain ? $answer : ": ping\n\nevent: message\ndata: {$answer}\n\n" ) );
	}

	/**
	 * Carries out a tool.
	 *
	 * @param array<string,mixed> $request Request.
	 * @return array<string,mixed> Result.
	 */
	private function tool( string $tool, array $request, string $trouble ): array {
		$operation     = $request['operation'];
		$this->calls[] = "$tool $operation";
		if ( str_starts_with( $trouble, 'tool ' ) ) {
			return self::refused( (int) substr( $trouble, 5 ), 'Refused by fal' );
		}
		if ( 'list_entities' === $operation ) {
			$rows = array_filter( $this->entries, static fn( array $entry ): bool => in_array( $entry['type'], $request['types'], true ) );
			return self::said( array_slice( array_values( $rows ), $request['offset'], $request['limit'] ) );
		}
		if ( 'create_entity' === $operation ) {
			$this->writes[]       = $request;
			$id                   = 'ent' . ( count( $this->entries ) + 1 );
			$this->entries[ $id ] = self::fal_entry( $id, $request );
			return self::said( $this->entries[ $id ] );
		}
		if ( ! isset( $this->entries[ $request['id'] ] ) ) {
			return self::refused( 404, 'Smart entity not found' );
		}
		if ( 'update_entity' === $operation ) {
			$this->writes[]                  = $request;
			$this->entries[ $request['id'] ] = self::fal_entry( $request['id'], $request + $this->entries[ $request['id'] ] );
		}
		return self::said( $this->entries[ $request['id'] ] );
	}

	/**
	 * An entry as fal describes it.
	 *
	 * @param array<string,mixed> $fields Fields.
	 * @return array<string,mixed>
	 */
	protected static function fal_entry( string $id, array $fields ): array {
		if ( isset( $fields['referenceImages'] ) ) {
			$fields['references'] = array_map(
				static fn( string $image ): array => str_starts_with( $image, 'https:' )
					? array(
						'assetRecordId' => 'rec-' . basename( $image, '.jpg' ),
						'url'           => $image,
					)
					: array(
						'assetRecordId' => $image,
						'url'           => "https://v3b.fal.media/files/$image.jpg",
					),
				$fields['referenceImages']
			);
		}
		return array(
			'id'     => $id,
			'userId' => 'github|geheim',
		) + array_intersect_key( $fields, array_flip( array( 'type', 'name', 'description', 'metadata', 'references' ) ) ) + array( 'metadata' => null );
	}

	/**
	 * Result of a tool.
	 *
	 * @param array<mixed> $data Data.
	 * @return array<string,mixed>
	 */
	private static function said( array $data ): array {
		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => (string) wp_json_encode( $data ),
				),
				array(
					'type' => 'text',
					'text' => 'fal account: Beispiel Studio (Test) (github|geheim).',
				),
			),
		);
	}

	/**
	 * Error of a tool.
	 *
	 * @return array<string,mixed>
	 */
	private static function refused( int $status, string $text ): array {
		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => (string) wp_json_encode(
						array(
							'error'       => $text,
							'http_status' => $status,
							'fal_account' => array(
								'name' => 'Beispiel Studio',
								'id'   => 'github|geheim',
							),
						)
					),
				),
			),
			'isError' => true,
		);
	}
}
