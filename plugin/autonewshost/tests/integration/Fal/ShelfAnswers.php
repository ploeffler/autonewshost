<?php
/**
 * Stands in for a fal account that keeps characters, collections and pictures. All invented.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\Shelf\Queue;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;

require_once __DIR__ . '/McpTools.php';

/**
 * No request leaves the test. Behaves as described at https://fal.ai/docs/platform-apis/v1/assets.
 * The MCP server leads to the same account: each of its operations is carried out, and noted in
 * `sent`, as the request of the public API it stands for. Answers are shaped as described at
 * https://fal.ai/docs/documentation/agent/sdk/library.
 */
trait ShelfAnswers {

	/**
	 * Characters of the account, by id.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	protected array $people = array();

	/**
	 * Collections of the account, by id.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	protected array $rooms = array();

	/**
	 * Pictures in the collections: collection id => addresses.
	 *
	 * @var array<string,string[]>
	 */
	protected array $placed = array();

	/**
	 * Earlier sound orders of the account, as fal answers them.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	protected array $orders = array();

	/**
	 * Every request to fal: method, address, body and headers.
	 *
	 * @var array<int,array{method:string,url:string,body:mixed,headers:array<string,string>}>
	 */
	protected array $sent = array();

	/**
	 * Operations asked over MCP, as "tool operation".
	 *
	 * @var string[]
	 */
	protected array $library_asked = array();

	/**
	 * Pictures saved over MCP and in no collection yet: record id => address.
	 *
	 * @var array<string,string>
	 */
	private array $saved = array();

	/**
	 * What happens instead, by "METHOD part of the address": an HTTP status, "lost" (carried out,
	 * but the answer does not arrive) or "never" (does not arrive).
	 *
	 * @var array<string,int|string>
	 */
	protected array $trouble = array();

	/**
	 * Called during a request, once.
	 *
	 * @var callable|null
	 */
	protected $meanwhile = null;

	protected function connect_shelf( string $value = 'on' ): Connection {
		Autonewshost\Fal\Shelf\Shelf::reset();
		remove_filter( 'pre_http_request', array( $this, 'answer_shelf' ), 40 );
		add_filter( 'pre_http_request', array( $this, 'answer_shelf' ), 40, 3 );
		return Connections::save(
			new Connection(
				'fal-7',
				'fal',
				'fal.ai',
				true,
				array(),
				array(
					'key'   => 'shelf-secret-123:abcdef',
					'shelf' => $value,
				)
			)
		);
	}

	/**
	 * Lets the background run until nothing is due now.
	 */
	protected function transfer(): void {
		for ( $i = 0; $i < 5; $i++ ) {
			$next = wp_next_scheduled( Queue::HOOK );
			if ( ! $next || $next > time() ) {
				return;
			}
			wp_clear_scheduled_hook( Queue::HOOK );
			do_action( Queue::HOOK );
		}
	}

	/**
	 * Requests as "METHOD path", without the reading ones unless asked for.
	 *
	 * @return string[]
	 */
	protected function sent( bool $reading = false ): array {
		$list = array();
		foreach ( $this->sent as $request ) {
			if ( $reading || 'GET' !== $request['method'] ) {
				$list[] = $request['method'] . ' ' . wp_parse_url( $request['url'], PHP_URL_PATH );
			}
		}
		return $list;
	}

	/**
	 * Filter `pre_http_request`.
	 *
	 * @param mixed               $response Answer so far.
	 * @param array<string,mixed> $args     Request.
	 * @param string              $url      Address.
	 * @return mixed
	 */
	public function answer_shelf( $response, $args, $url ) {
		$parts = wp_parse_url( $url );
		$host  = $parts['host'];
		if ( 'fal.ai' !== $host && ! str_ends_with( $host, '.fal.ai' ) && ! str_ends_with( $host, 'fal.media' ) && ! str_ends_with( $host, 'fal.run' ) ) {
			return $response;
		}
		if ( 'mcp.fal.ai' === $host ) {
			return $this->shelf_mcp( $args );
		}
		$body = is_string( $args['body'] ) ? json_decode( $args['body'], true ) : null;
		return $this->shelf_request( $args['method'], $url, $body, $args['headers'] );
	}

	/**
	 * Notes a request and carries it out.
	 *
	 * @param string               $method  Method.
	 * @param string               $url     Address.
	 * @param mixed                $body    Body.
	 * @param array<string,string> $headers Headers.
	 * @param bool                 $mcp     Whether it came over MCP.
	 * @return mixed
	 */
	private function shelf_request( string $method, string $url, $body, array $headers, bool $mcp = false ) {
		$parts        = wp_parse_url( $url );
		$this->sent[] = array(
			'method'  => $method,
			'url'     => $url,
			'body'    => $body,
			'headers' => $headers,
			'mcp'     => $mcp,
		);
		if ( $this->meanwhile ) {
			$call            = $this->meanwhile;
			$this->meanwhile = null;
			$call();
		}
		$trouble = null;
		foreach ( $this->trouble as $where => $what ) {
			list( $verb, $part ) = explode( ' ', $where, 2 );
			if ( $verb === $method && str_contains( $url, $part ) ) {
				$trouble = $what;
			}
		}
		$timeout = new WP_Error( 'http_request_failed', 'cURL error 28: https://api.fal.ai/v1/assets timed out with shelf-secret-123:abcdef' );
		if ( 'never' === $trouble ) {
			return $timeout;
		}
		if ( is_int( $trouble ) ) {
			return self::shelf_answer( $trouble, array( 'error' => array( 'message' => 'Refused at https://v3.fal.media/files/x.png' ) ) );
		}
		$answer = $this->account( $method, $parts, $body );
		return 'lost' === $trouble ? $timeout : $answer;
	}

	/**
	 * The MCP server.
	 *
	 * @param array<string,mixed> $args Request.
	 * @return mixed
	 */
	private function shelf_mcp( array $args ) {
		$message = json_decode( $args['body'], true );
		if ( ! isset( $message['id'] ) ) {
			return self::shelf_answer( 202, '' );
		}
		$reply = static fn( array $result ): array => self::shelf_answer(
			200,
			array(
				'jsonrpc' => '2.0',
				'id'      => $message['id'],
				'result'  => $result,
			)
		);
		if ( 'initialize' === $message['method'] ) {
			return $reply( array( 'protocolVersion' => '2025-06-18' ) );
		}
		if ( 'tools/list' === $message['method'] ) {
			return $reply( array( 'tools' => McpTools::all() ) );
		}
		$ask                   = $message['params']['arguments']['request'];
		$operation             = $ask['operation'];
		$this->library_asked[] = $message['params']['name'] . ' ' . $operation;
		$assets                = 'https://api.fal.ai/v1/assets/';
		$id                    = rawurlencode( (string) ( $ask['id'] ?? '' ) );
		$page                  = '?limit=' . ( $ask['limit'] ?? 100 ) . '&offset=' . ( $ask['offset'] ?? 0 );
		$send                  = fn( string $method, string $path, $body = null ) => $this->shelf_request( $method, $assets . $path, $body, $args['headers'], true );
		switch ( $operation ) {
			case 'list_entities':
				$answer = $send( 'GET', 'characters' . $page );
				break;
			case 'get_entity':
				$answer = $send( 'GET', 'characters/' . $id );
				break;
			case 'create_entity':
				$answer = $send(
					'POST',
					'characters',
					array(
						'name'             => $ask['name'],
						'identifier'       => $ask['handle'],
						'description'      => $ask['description'],
						'reference_images' => $ask['referenceImages'],
						'cover_image_url'  => $ask['coverImageUrl'] ?? null,
					)
				);
				break;
			case 'update_entity':
				$body = array_intersect_key( $ask, array_flip( array( 'name', 'description' ) ) );
				if ( isset( $ask['referenceImages'] ) ) {
					$body['reference_images'] = $ask['referenceImages'];
				}
				if ( isset( $ask['coverImageUrl'] ) ) {
					$body['cover_image_url'] = $ask['coverImageUrl'];
				}
				$answer = $send( 'PATCH', 'characters/' . $id, $body );
				break;
			case 'list_collections':
				$answer = $send( 'GET', 'collections' . $page );
				break;
			case 'create_collection':
				$answer = $send(
					'POST',
					'collections',
					array(
						'name'        => $ask['name'],
						'description' => $ask['description'],
					) + ( isset( $ask['parentCollectionId'] ) ? array( 'parent_collection_id' => $ask['parentCollectionId'] ) : array() )
				);
				break;
			case 'update_collection':
				$answer = $send( 'PATCH', 'collections/' . $id, array( 'description' => $ask['description'] ) );
				break;
			case 'save_asset':
				// Noted with the collection it is put into, like the upload of the public API.
				$record                 = 'vec-' . md5( $ask['url'] );
				$this->saved[ $record ] = $ask['url'];
				return $reply( self::shelf_said( array( 'assetRecordId' => $record ) ) );
			case 'set_collection_asset':
				$this->assertTrue( $ask['included'] );
				$url    = $this->saved[ $ask['assetRecordId'] ] ?? null;
				$answer = null === $url
					? $send( 'POST', 'collections/' . rawurlencode( $ask['collectionId'] ) . '/assets', array( 'vector_id' => $ask['assetRecordId'] ) )
					: $send(
						'POST',
						'uploads',
						array(
							'url'           => $url,
							'type'          => 'image',
							'collection_id' => $ask['collectionId'],
						)
					);
				if ( ! is_wp_error( $answer ) && $answer['response']['code'] < 300 ) {
					unset( $this->saved[ $ask['assetRecordId'] ] );
				}
				break;
			default:
				$this->fail( "Operation $operation must not be asked." );
		}
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$status = $answer['response']['code'];
		$data   = json_decode( $answer['body'], true );
		if ( $status >= 300 ) {
			return $reply(
				self::shelf_said(
					array(
						'error'       => $data['error']['message'] ?? '',
						'http_status' => $status,
					)
				) + array( 'isError' => true )
			);
		}
		$data = match ( $operation ) {
			'list_entities'    => array_map( array( self::class, 'shelf_entity' ), $data['characters'] ),
			'get_entity', 'create_entity', 'update_entity' => self::shelf_entity( $data['character'] ),
			'list_collections' => array_map( array( self::class, 'shelf_listed' ), $data['collections'] ),
			'create_collection', 'update_collection' => self::shelf_listed( $data['collection'] ),
			default            => $data,
		};
		return $reply( self::shelf_said( $data ) );
	}

	/**
	 * Result of a tool.
	 *
	 * @param array<mixed> $data Data.
	 * @return array<string,mixed>
	 */
	private static function shelf_said( array $data ): array {
		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => (string) wp_json_encode( $data ),
				),
			),
		);
	}

	/**
	 * A character as MCP describes it.
	 *
	 * @param array<string,mixed> $row Row of the public API.
	 * @return array<string,mixed>
	 */
	private static function shelf_entity( array $row ): array {
		return array(
			'id'           => $row['id'],
			'type'         => 'character',
			'handle'       => $row['character_identifier'] ?? '',
			'name'         => $row['name'] ?? '',
			'description'  => $row['description'] ?? '',
			// As the real account answers: no field of its own for the cover.
			'metadata'     => array_filter( array( 'coverImageUrl' => $row['cover_image_url'] ?? null ) ),
			'thumbnailUrl' => $row['cover_image_url'] ?? null,
			'references'   => array_map(
				static fn( string $url ): array => array(
					'assetRecordId' => 'vec-' . md5( $url ),
					'url'           => $url,
				),
				array_values( $row['reference_images'] ?? array() )
			),
		);
	}

	/**
	 * A collection as MCP describes it.
	 *
	 * @param array<string,mixed> $row Row of the public API.
	 * @return array<string,mixed>
	 */
	private static function shelf_listed( array $row ): array {
		return $row + array( 'description' => null );
	}

	/**
	 * Carries a request out.
	 *
	 * @param string              $method Method.
	 * @param array<string,mixed> $parts  Parts of the address.
	 * @param mixed               $body   Body.
	 * @return array<string,mixed>
	 */
	private function account( string $method, array $parts, $body ): array {
		if ( 'rest.fal.ai' === $parts['host'] ) {
			$name = 'https://v3.fal.media/files/up' . count( $this->sent ) . '.png';
			return self::shelf_answer(
				200,
				array(
					'upload_url' => $name . '?upload=1',
					'file_url'   => $name,
				)
			);
		}
		if ( str_ends_with( $parts['host'], 'fal.run' ) ) {
			$order = 'https://queue.fal.run/x/requests/' . count( $this->sent );
			return self::shelf_answer(
				200,
				array(
					'status_url'   => $order . '/status',
					'response_url' => $order,
				)
			);
		}
		if ( str_ends_with( $parts['host'], 'fal.media' ) ) {
			ob_start();
			imagepng( imagecreatetruecolor( 40, 30 ) );
			return self::shelf_answer( 200, (string) ob_get_clean() );
		}
		wp_parse_str( $parts['query'] ?? '', $query );
		if ( '/v1/models/requests/by-endpoint' === $parts['path'] ) {
			$from = (int) ( $query['cursor'] ?? 0 );
			$to   = $from + (int) $query['limit'];
			$more = $to < count( $this->orders );
			return self::shelf_answer(
				200,
				array(
					'items'       => array_slice( $this->orders, $from, $to - $from ),
					'has_more'    => $more,
					'next_cursor' => $more ? (string) $to : null,
				)
			);
		}
		$path = explode( '/', trim( substr( $parts['path'], strlen( '/v1/assets/' ) ), '/' ) );
		$page = static fn( array $rows ): array => array_slice( array_values( $rows ), (int) ( $query['offset'] ?? 0 ), (int) ( $query['limit'] ?? 20 ) );
		switch ( $method . ' ' . $path[0] . ( isset( $path[1] ) ? '/' : '' ) . ( $path[2] ?? '' ) ) {
			case 'GET characters':
				return self::shelf_answer( 200, array( 'characters' => $page( $this->people ) ) );
			case 'GET characters/':
				return self::shelf_found( 'character', $this->people[ $path[1] ] ?? null );
			case 'POST characters':
				$id                  = 'char-new-' . ( count( $this->people ) + 1 );
				$this->people[ $id ] = array(
					'id'                   => $id,
					'type'                 => 'character',
					'character_identifier' => $body['identifier'],
				) + $body;
				return self::shelf_found( 'character', $this->people[ $id ], 201 );
			case 'PATCH characters/':
				$this->people[ $path[1] ] = $body + $this->people[ $path[1] ];
				return self::shelf_found( 'character', $this->people[ $path[1] ] );
			case 'GET collections':
				return self::shelf_answer( 200, array( 'collections' => $page( $this->rooms ) ) );
			case 'GET collections/':
				return self::shelf_found( 'collection', $this->rooms[ $path[1] ] ?? null );
			case 'POST collections':
				$id                 = 'room-new-' . ( count( $this->rooms ) + 1 );
				$this->rooms[ $id ] = array(
					'id'   => $id,
					'type' => 'manual',
				) + $body;
				return self::shelf_found( 'collection', $this->rooms[ $id ], 201 );
			case 'PATCH collections/':
				if ( isset( $this->rooms[ $path[1] ] ) ) {
					$this->rooms[ $path[1] ] = $body + $this->rooms[ $path[1] ];
				}
				return self::shelf_found( 'collection', $this->rooms[ $path[1] ] ?? null );
			case 'POST uploads':
				$this->placed[ $body['collection_id'] ][] = $body['url'];
				return self::shelf_answer(
					201,
					array(
						'asset' => array(
							'asset_id'  => null,
							'vector_id' => 'vec-' . md5( $body['url'] ),
							'url'       => $body['url'],
						),
					)
				);
			case 'POST collections/assets':
				if ( ! isset( $this->rooms[ $path[1] ] ) ) {
					return self::shelf_found( 'collection', null );
				}
				$this->placed[ $path[1] ][] = reset( $body );
				return self::shelf_answer( 200, array( 'success' => true ) );
		}
		return self::shelf_answer( 405, array() );
	}

	/**
	 * One object, or 404.
	 *
	 * @param string                   $key    Field.
	 * @param array<string,mixed>|null $row    Object.
	 * @param int                      $status Status.
	 * @return array<string,mixed>
	 */
	private static function shelf_found( string $key, ?array $row, int $status = 200 ): array {
		return self::shelf_answer( $row ? $status : 404, $row ? array( $key => $row ) : array( 'error' => array( 'message' => 'Not found' ) ) );
	}

	/**
	 * Answer in the shape of WordPress.
	 *
	 * @param int   $status Status.
	 * @param mixed $body   Text, or data for JSON.
	 * @return array<string,mixed>
	 */
	private static function shelf_answer( int $status, $body ): array {
		return array(
			'headers'  => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( array() ),
			'body'     => is_string( $body ) ? $body : (string) wp_json_encode( $body ),
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}
}
