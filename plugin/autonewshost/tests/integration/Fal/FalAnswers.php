<?php
/**
 * Stands in for fal: invented characters, a collection, prices, the queue and the picture server.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Schema;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;

/**
 * No request leaves the test. Every request to fal is noted in $requests.
 */
trait FalAnswers {

	/**
	 * Requests as "METHOD address".
	 *
	 * @var string[]
	 */
	protected array $requests = array();

	/**
	 * Bodies of the requests to the paid queue.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	protected array $orders = array();

	/**
	 * Answers that differ from the usual ones: part of the address => array( code, body, headers ),
	 * a WP_Error, or a callable that returns one of them.
	 *
	 * @var array<string,mixed>
	 */
	protected array $answers = array();

	/**
	 * Characters of the account.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	protected array $characters = array();

	protected function connect_fal( ?float $limit = 5.0, int $calls = 50 ): Connection {
		$this->characters = array( self::figure( 'char-1', 'Mira Beispiel', array( 'a', 'b', 'c' ) ) );
		add_filter( 'pre_http_request', array( $this, 'answer_fal' ), 20, 3 );
		return Connections::save( new Connection( '', 'fal', 'fal.ai', true, array( 'image' ), array( 'key' => 'fal-secret-123:abcdef' ), null === $limit ? null : $calls ) );
	}

	/**
	 * A character as fal describes it.
	 *
	 * @param string[] $pictures Names of its pictures.
	 * @return array<string,mixed>
	 */
	protected static function figure( string $id, string $name, array $pictures ): array {
		$urls = array_map( static fn( string $picture ): string => "https://v3.fal.media/files/$picture.png", $pictures );
		return array(
			'id'               => $id,
			'type'             => 'character',
			'name'             => $name,
			'description'      => 'Kurze graue Haare, blaue Jacke',
			'cover_image_url'  => $urls[0] ?? null,
			'reference_images' => $urls,
			'updated_at'       => '2026-12-01T10:00:00Z',
		);
	}

	protected static function png( int $width = 40, int $height = 30 ): string {
		ob_start();
		imagepng( imagecreatetruecolor( $width, $height ) );
		return (string) ob_get_clean();
	}

	/**
	 * Filter `pre_http_request`.
	 *
	 * @param mixed               $response Answer so far.
	 * @param array<string,mixed> $args     Request.
	 * @param string              $url      Address.
	 * @return mixed
	 */
	public function answer_fal( $response, $args, $url ) {
		$this->requests[] = $args['method'] . ' ' . $url;
		$parts            = wp_parse_url( $url );
		if ( 'queue.fal.run' === $parts['host'] && 'POST' === $args['method'] ) {
			$this->orders[] = json_decode( $args['body'], true );
		}
		foreach ( $this->answers as $part => $answer ) {
			if ( str_contains( $url, $part ) ) {
				return self::http( is_callable( $answer ) ? $answer() : $answer );
			}
		}
		if ( str_ends_with( $parts['host'], 'fal.media' ) ) {
			return self::http( array( 200, self::png() ) );
		}
		if ( 'queue.fal.run' === $parts['host'] ) {
			$base = 'https://queue.fal.run/fal-ai/requests/1';
			if ( 'POST' === $args['method'] ) {
				return self::http(
					array(
						200,
						array(
							'status'       => 'IN_QUEUE',
							'status_url'   => "$base/status",
							'response_url' => $base,
						),
					)
				);
			}
			return self::http(
				array( 200, str_ends_with( $url, '/status' ) ? array( 'status' => 'COMPLETED' ) : array( 'images' => array( array( 'url' => 'https://v3.fal.media/files/new.png' ) ) ) )
			);
		}
		if ( 'mcp.fal.ai' === $parts['host'] ) {
			return self::http( array( 404, '' ) ); // No MCP here: the public API must do.
		}
		if ( 'api.fal.ai' !== $parts['host'] ) {
			return $response;
		}
		wp_parse_str( $parts['query'] ?? '', $query );
		$limits = static fn( array $rows ): array => array_slice( $rows, (int) $query['offset'], (int) $query['limit'] );
		$data   = match ( $parts['path'] ) {
			'/v1/assets/characters'        => array( 'characters' => $limits( $this->characters ) ),
			'/v1/assets/collections'       => array(
				'collections' => $limits(
					array(
						array(
							'id'              => 'col-1',
							'type'            => 'manual',
							'name'            => 'Studios',
							'asset_count'     => 2,
							'cover_image_url' => 'https://v3.fal.media/files/s1.png',
						),
						array(
							'id'   => 'col-2',
							'type' => 'character',
							'name' => 'Mira Beispiel',
						),
					)
				),
			),
			'/v1/assets'                   => array(
				'assets'      => array(
					self::asset( 'as-1', 'image', 'https://v3.fal.media/files/s1.png' ),
					self::asset( 'as-2', 'image', 'https://evil.example.org/s2.png' ),
					self::asset( 'as-3', 'video', 'https://v3.fal.media/files/s3.mp4' ),
				),
				'has_more'    => ! isset( $query['cursor'] ),
				'next_cursor' => 'page-2',
			),
			'/v1/models/pricing/estimate'  => array(
				'status'     => 'complete',
				'currency'   => 'USD',
				'cost_total' => '0.040000000',
			),
			default                        => null,
		};
		return self::http( array( $data ? 200 : 404, $data ?? array() ) );
	}

	/**
	 * A picture or video as fal describes it.
	 *
	 * @return array<string,mixed>
	 */
	private static function asset( string $id, string $type, string $url ): array {
		return array(
			'asset_id' => $id,
			'type'     => $type,
			'url'      => $url,
			'title'    => 'Nachrichtenstudio',
			'width'    => 40,
			'height'   => 30,
		);
	}

	/**
	 * Answer in the shape of WordPress.
	 *
	 * @param mixed $answer array( code, body, headers ) or WP_Error.
	 * @return mixed
	 */
	private static function http( $answer ) {
		return $answer instanceof WP_Error ? $answer : array(
			'headers'  => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( $answer[2] ?? array() ),
			'body'     => is_string( $answer[1] ) ? $answer[1] : (string) wp_json_encode( $answer[1] ),
			'response' => array(
				'code'    => $answer[0],
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Costs of own pictures in the usage table, in millionths of a US dollar.
	 *
	 * @return int[]
	 */
	protected static function costs(): array {
		global $wpdb;
		$table = Schema::table( 'usage' );
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT cost_micro FROM {$table} WHERE purpose = %s ORDER BY id", ImageMaker::PURPOSE ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
