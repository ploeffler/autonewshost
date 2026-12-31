<?php
/**
 * Stands in for a fal account that keeps styles, and for its file storage. All invented.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;

require_once __DIR__ . '/McpTools.php';

/**
 * No request leaves the test. Only what the station style needs is carried out: the MCP server
 * with entries of the kind "style", and the upload of a picture.
 */
trait StationStyleAnswers {

	/**
	 * Styles of the account, by id.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	protected array $styles = array();

	/**
	 * Operations asked over MCP, as "tool operation".
	 *
	 * @var string[]
	 */
	protected array $asked = array();

	/**
	 * Entries made and changed, as sent to fal.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	protected array $entries = array();

	/**
	 * What happens instead, by "METHOD part of the address": an HTTP status or "lost" (carried out,
	 * but the answer does not arrive).
	 *
	 * @var array<string,int|string>
	 */
	protected array $trouble = array();

	/**
	 * A connection with the switched on shelf.
	 */
	protected function connect_style(): Connection {
		Autonewshost\Fal\Shelf\Shelf::reset();
		add_filter( 'pre_http_request', array( $this, 'answer_style' ), 40, 3 );
		return Connections::save(
			new Connection(
				'fal-9',
				'fal',
				'fal.ai',
				true,
				array(),
				array(
					'key'   => 'style-secret-123:abcdef',
					'shelf' => 'on',
				)
			)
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
	public function answer_style( $response, $args, $url ) {
		$parts = wp_parse_url( $url );
		$host  = (string) ( $parts['host'] ?? '' );
		if ( 'mcp.fal.ai' === $host ) {
			return $this->style_mcp( $args );
		}
		if ( 'rest.fal.ai' === $host ) {
			$name = 'https://v3.fal.media/files/auf' . count( $this->entries ) . '.png';
			return self::style_answer(
				200,
				array(
					'upload_url' => $name . '?upload=1',
					'file_url'   => $name,
				)
			);
		}
		if ( str_ends_with( $host, 'fal.media' ) ) {
			return self::style_answer( 200, self::png() );
		}
		return $response;
	}

	/**
	 * The MCP server.
	 *
	 * @param array<string,mixed> $args Request.
	 * @return mixed
	 */
	private function style_mcp( array $args ) {
		$message = json_decode( (string) $args['body'], true );
		if ( ! isset( $message['id'] ) ) {
			return self::style_answer( 202, '' );
		}
		$reply = static fn( array $result ): array => self::style_answer(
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
		$ask           = $message['params']['arguments']['request'];
		$operation     = (string) $ask['operation'];
		$trouble       = $this->trouble[ $operation ] ?? null;
		$this->asked[] = $message['params']['name'] . ' ' . $operation;
		unset( $this->trouble[ $operation ] );
		if ( 'lost' === $trouble ) {
			// Carried out, and the answer does not arrive.
			$this->style_do( $operation, $ask );
			return new WP_Error( 'http_request_failed', 'cURL error 28: https://mcp.fal.ai/mcp-relay timed out with style-secret-123:abcdef' );
		}
		if ( is_int( $trouble ) ) {
			return $reply(
				array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => (string) wp_json_encode(
								array(
									'error'       => 'Refused',
									'http_status' => $trouble,
								)
							),
						),
					),
					'isError' => true,
				)
			);
		}
		$data = $this->style_do( $operation, $ask );
		if ( is_int( $data ) ) {
			return $reply(
				array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => (string) wp_json_encode(
								array(
									'error'       => 'Not there',
									'http_status' => $data,
								)
							),
						),
					),
					'isError' => true,
				)
			);
		}
		return $reply(
			array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => (string) wp_json_encode( $data ),
					),
				),
			)
		);
	}

	/**
	 * Carries out one operation.
	 *
	 * @param string              $operation Operation.
	 * @param array<string,mixed> $ask       Arguments.
	 * @return array<int|string,mixed>|int Data, or the HTTP status of a refusal.
	 */
	private function style_do( string $operation, array $ask ) {
		switch ( $operation ) {
			case 'list_entities':
				$this->assertSame( array( 'style' ), $ask['types'] );
				return array_values( $this->styles );
			case 'get_entity':
				return $this->styles[ (string) $ask['id'] ] ?? 404;
			case 'create_entity':
				$this->assertSame( 'style', $ask['type'] );
				$id                  = 'st-' . ( count( $this->styles ) + 1 );
				$this->entries[]     = $ask;
				$this->styles[ $id ] = array(
					'id'          => $id,
					'type'        => 'style',
					'name'        => (string) $ask['name'],
					'description' => (string) $ask['description'],
					'references'  => self::references( (array) $ask['referenceImages'] ),
				);
				return $this->styles[ $id ];
			case 'update_entity':
				$id = (string) $ask['id'];
				if ( ! isset( $this->styles[ $id ] ) ) {
					return 404;
				}
				$this->entries[] = $ask;
				foreach ( array( 'name', 'description' ) as $field ) {
					if ( isset( $ask[ $field ] ) ) {
						$this->styles[ $id ][ $field ] = (string) $ask[ $field ];
					}
				}
				if ( isset( $ask['referenceImages'] ) ) {
					$this->styles[ $id ]['references'] = self::references( (array) $ask['referenceImages'] );
				}
				return $this->styles[ $id ];
			default:
				$this->fail( "Operation $operation must not be asked." );
		}
	}

	/**
	 * References as MCP describes them.
	 *
	 * @param string[] $urls Addresses.
	 * @return array<int,array{assetRecordId:string,url:string}>
	 */
	private static function references( array $urls ): array {
		return array_map(
			static fn( string $url ): array => array(
				'assetRecordId' => 'vec-' . md5( $url ),
				'url'           => $url,
			),
			array_values( $urls )
		);
	}

	/**
	 * A picture, invented.
	 */
	protected static function png(): string {
		ob_start();
		imagepng( imagecreatetruecolor( 40, 30 ) );
		return (string) ob_get_clean();
	}

	/**
	 * Answer in the shape of WordPress.
	 *
	 * @param int          $code Status.
	 * @param string|array $body Body.
	 */
	private static function style_answer( int $code, $body ): array {
		return array(
			'headers'  => array(),
			'body'     => is_string( $body ) ? $body : (string) wp_json_encode( $body ),
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}
}
