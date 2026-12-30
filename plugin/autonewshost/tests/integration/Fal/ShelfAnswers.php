<?php
/**
 * Stands in for a fal account that keeps characters, collections and pictures. All invented.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\Shelf\Queue;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;

/**
 * No request leaves the test. Behaves as described at https://fal.ai/docs/platform-apis/v1/assets.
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
		$method       = $args['method'];
		$body         = is_string( $args['body'] ) ? json_decode( $args['body'], true ) : null;
		$this->sent[] = array(
			'method'  => $method,
			'url'     => $url,
			'body'    => $body,
			'headers' => $args['headers'],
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
