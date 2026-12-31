<?php
/**
 * fal.ai text-to-image (FLUX schnell by default) as an image connection.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish\Image;

use Autonewshost\Fal\McpJobs;
use Autonewshost\Fal\RelayError;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Driver;
use Autonewshost\Newsdesk\Connections\Quota;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\StatusStore;
use Autonewshost\Newsdesk\Fetch\Drivers\Http;

defined( 'ABSPATH' ) || exit;

/**
 * Orders over MCP, else through the queue (see McpJobs): submit, wait, read the result, return the
 * image address.
 */
final class Fal implements Driver {

	public const QUEUE         = 'https://queue.fal.run/';
	public const API           = 'https://api.fal.ai/v1/';
	public const DEFAULT_MODEL = 'fal-ai/flux/schnell';
	public const DEFAULT_SIZE  = 'landscape_16_9';

	/**
	 * Field that switches on that studios and people are kept in the library of the account.
	 */
	public const SHELF    = 'shelf';
	public const SHELF_ON = 'on';

	private const MAX_WAIT = 60; // Seconds to wait for the image; a slower service must not hold the publishing run.

	/** Megapixels of the size presets. */
	private const SIZES = array(
		'landscape_16_9' => array( 1024, 576 ),
		'landscape_4_3'  => array( 1024, 768 ),
		'square_hd'      => array( 1024, 1024 ),
	);

	/**
	 * Adds the driver to the connection registry.
	 */
	public static function register(): void {
		add_filter(
			'anh_nd_connection_drivers',
			static function ( $drivers ) {
				$drivers[ self::id() ] = self::class;
				return $drivers;
			}
		);
	}

	/** {@inheritDoc} */
	public static function id(): string {
		return 'fal';
	}

	/** {@inheritDoc} */
	public static function type(): string {
		return 'image';
	}

	/** {@inheritDoc} */
	public static function label(): string {
		return 'fal.ai';
	}

	/** {@inheritDoc} */
	public static function fields(): array {
		return array(
			'key'       => array( __( 'API key', 'autonewshost' ), 'password', '' ),
			'model'     => array( __( 'Model', 'autonewshost' ), 'text', self::DEFAULT_MODEL ),
			'size'      => array( __( 'Image size', 'autonewshost' ), 'select', self::DEFAULT_SIZE, self::sizes() ),
			self::SHELF => array(
				__( 'Keep studios and people at fal', 'autonewshost' ),
				'select',
				'off',
				array(
					'off'          => __( 'Off', 'autonewshost' ),
					self::SHELF_ON => __( 'On', 'autonewshost' ),
				),
				__( 'When this is on, Autonewshost keeps every person of all newsrooms as a character and every studio with its scenes as entries in the library of the fal account this key belongs to, with name, description and pictures, and puts the pictures into one collection per newsroom. This happens now and after every change. Pictures of real people go there only with their consent. The files get no expiry date, and anyone who knows the address of a picture can load it. When you switch this off, Autonewshost only stops sending: you delete what is at fal yourself.', 'autonewshost' ),
			),
		);
	}

	/**
	 * Sizes for the select field: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function sizes(): array {
		$out = array();
		foreach ( self::SIZES as $key => $wh ) {
			$out[ $key ] = $wh[0] . ' × ' . $wh[1];
		}
		return $out;
	}

	/** {@inheritDoc} */
	public static function paid(): bool {
		return true;
	}

	/** {@inheritDoc} */
	public static function external_service(): array {
		return array(
			'name'        => 'fal.ai (https://queue.fal.run, https://api.fal.ai, https://rest.fal.ai, https://mcp.fal.ai)',
			'purpose'     => __( 'Makes the AI image for posts without a usable source image. On request of an administrator it also lists the characters and collections of your fal account, hands over their pictures (fal.media) and makes pictures for the newsroom. The newsroom can order pictures of studios, presenters and shows, and store studio pictures in the library of your fal account. If you switch it on in the connection, it keeps all people of the newsrooms and all studios with their scenes there.', 'autonewshost' ),
			'data'        => __( 'An image description made from the headline and section, or the one someone enters, with the pictures chosen as a template. For a LoRA its file or address. For the library the picture, name and description of a studio scene, if switched on of every studio, scene and person, and the names of the newsrooms; these pictures are uploaded without an expiry date, and anyone who knows the address can open them.', 'autonewshost' ) . ' ' . __( 'If switched on, the start pictures and the names of the shows go there as well.', 'autonewshost' ) . ' ' . __( 'If switched on, the voice of a presenter at the avatar service, with speed, pitch and mood, goes there as well.', 'autonewshost' ),
			'terms_url'   => 'https://fal.ai/terms',
			'privacy_url' => 'https://fal.ai/privacy',
		);
	}

	/** {@inheritDoc} */
	public static function legacy(): ?Connection {
		return null;
	}

	/**
	 * Model of a connection, limited to safe characters.
	 *
	 * @param Connection $c Connection.
	 */
	public static function model( Connection $c ): string {
		$model = trim( preg_replace( '#[^A-Za-z0-9_./-]#', '', $c->get( 'model', self::DEFAULT_MODEL ) ), '/' );
		return '' === $model ? self::DEFAULT_MODEL : $model;
	}

	/**
	 * Megapixels of the configured size.
	 *
	 * @param Connection $c Connection.
	 */
	public static function megapixels( Connection $c ): float {
		$wh = self::SIZES[ $c->get( 'size', self::DEFAULT_SIZE ) ] ?? self::SIZES[ self::DEFAULT_SIZE ];
		return $wh[0] * $wh[1] / 1000000;
	}

	/**
	 * Price per megapixel in USD from a pricing answer.
	 *
	 * @param array<string,mixed> $data Answer of /models/pricing.
	 */
	public static function parse_price( array $data ): ?float {
		$row = $data['prices'][0] ?? null;
		return is_array( $row ) && 'megapixels' === ( $row['unit'] ?? '' ) && is_numeric( $row['unit_price'] ?? null ) ? (float) $row['unit_price'] : null;
	}

	/**
	 * Expected cost of one image in USD; null when the price per megapixel is unknown.
	 * The price is read once from the free pricing endpoint and remembered.
	 *
	 * @param Connection $c Connection.
	 */
	public static function estimate( Connection $c ): ?float {
		$model = self::model( $c );
		$meta  = StatusStore::meta( $c->id );
		$price = isset( $meta['price_model'], $meta['price'] ) && $meta['price_model'] === $model ? (float) $meta['price'] : null;
		if ( null === $price ) {
			try {
				$data  = self::pricing( $c, $model );
				$price = self::parse_price( $data );
			} catch ( \Throwable $e ) {
				$price = self::DEFAULT_MODEL === $model ? 0.003 : null;
			}
			if ( null !== $price ) {
				StatusStore::record_meta(
					$c->id,
					array(
						'price'       => $price,
						'price_model' => $model,
					)
				);
			}
		}
		return null === $price ? null : $price * self::megapixels( $c );
	}

	/** {@inheritDoc} */
	public function status( Connection $c ): Status {
		$key = $c->get( 'key' );
		if ( '' === $key ) {
			return new Status( Status::NOT_CONFIGURED, null, false, null, null, null, null, null, null, time() );
		}
		$start = microtime( true );
		try {
			$price = self::parse_price( self::pricing( $c, self::model( $c ) ) );
		} catch ( \Throwable $e ) {
			return new Status( Status::ERROR, null, null, null, null, null, Secrets::mask( $e->getMessage(), $c ), time(), null, time() );
		}
		if ( null !== $price ) {
			StatusStore::record_meta(
				$c->id,
				array(
					'price'       => $price,
					'price_model' => self::model( $c ),
				)
			);
		}
		$readable = self::library_readable( $c );
		if ( null !== $readable ) {
			StatusStore::record_meta( $c->id, array( 'library' => $readable ) );
		}
		return new Status( Status::OK, true, true, null, self::model( $c ), new Quota( Quota::UNKNOWN, null, null, 'usd', 'own' ), null, null, (int) round( ( microtime( true ) - $start ) * 1000 ), time() );
	}

	/**
	 * Whether the key may read the characters of the account. Free, changes nothing.
	 *
	 * @param Connection $c Connection.
	 * @return bool|null Null when fal.ai gave no clear answer.
	 */
	private static function library_readable( Connection $c ): ?bool {
		try {
			Http::json( 'GET', self::API . 'assets/characters?limit=1&offset=0', $c->get( 'key' ), array(), 8, 'Key' );
			return true;
		} catch ( \Throwable $e ) {
			return preg_match( '/^HTTP 40[13]\b/', $e->getMessage() ) ? false : null;
		}
	}

	/**
	 * Makes one image and returns its address on fal.ai.
	 *
	 * @param Connection $c      Connection.
	 * @param string     $prompt Prompt.
	 * @return array{url:string,model:string,free:bool} `free` if fal did not charge it.
	 * @throws \RuntimeException On errors, timeouts and answers without an image.
	 */
	public static function generate( Connection $c, string $prompt ): array {
		$model = self::model( $c );
		$size  = isset( self::SIZES[ $c->get( 'size', self::DEFAULT_SIZE ) ] ) ? $c->get( 'size', self::DEFAULT_SIZE ) : self::DEFAULT_SIZE;
		$input = array(
			'prompt'     => $prompt,
			'image_size' => $size,
			'num_images' => 1,
		);
		$mcp   = new McpJobs( $c );
		$order = null;
		if ( $mcp->ready() ) {
			try {
				$order = $mcp->submit( $model, $input, wp_generate_uuid4(), (float) self::estimate( $c ) );
			} catch ( RelayError $e ) {
				// fal may have it: never a second order.
				if ( $e->unclear ) {
					throw $e;
				}
			}
		}
		$job        = $order ?? self::call( 'POST', self::QUEUE . $model, $c, $input );
		$status_url = self::own_url( (string) ( $job['status_url'] ?? '' ) );
		$result_url = self::own_url( (string) ( $job['response_url'] ?? '' ) );
		$deadline   = time() + self::MAX_WAIT;
		$state      = (string) ( $job['status'] ?? '' );
		$read       = null;
		while ( 'COMPLETED' !== $state ) {
			if ( time() > $deadline ) {
				throw new \RuntimeException( 'fal.ai: timeout' );
			}
			sleep( 2 );
			$read  = $order ? $mcp->read( $order ) : null;
			$state = $read
				? ( null === $read['result'] ? '' : 'COMPLETED' )
				: (string) ( self::call( 'GET', $status_url, $c )['status'] ?? '' );
		}
		$url = self::parse_image_url( $read['result'] ?? self::call( 'GET', $result_url, $c ) );
		if ( '' === $url ) {
			throw new \RuntimeException( 'fal.ai: no image in the answer' );
		}
		return array(
			'url'   => $url,
			'model' => $model,
			'free'  => ! empty( $read['free'] ),
		);
	}

	/**
	 * One request with the fal.ai key scheme.
	 *
	 * @param string              $method GET or POST.
	 * @param string              $url    Address.
	 * @param Connection          $c      Connection.
	 * @param array<string,mixed> $body   JSON body.
	 * @return array<string,mixed>
	 * @throws \RuntimeException "HTTP <code>: …" or the error of the connection.
	 */
	public static function call( string $method, string $url, Connection $c, array $body = array() ): array {
		return Http::json( $method, $url, $c->get( 'key' ), $body, 25, 'Key' );
	}

	/**
	 * Free pricing endpoint for one model.
	 *
	 * @param Connection $c     Connection.
	 * @param string     $model Endpoint id.
	 * @return array<string,mixed>
	 */
	private static function pricing( Connection $c, string $model ): array {
		return Http::json( 'GET', self::API . 'models/pricing?endpoint_id=' . rawurlencode( $model ), $c->get( 'key' ), array(), 8, 'Key' );
	}

	/**
	 * Accepts only https addresses on fal.run subdomains (status and result addresses come from the answer).
	 *
	 * @param string $url Address.
	 * @throws \RuntimeException When the address is not on fal.
	 */
	public static function own_url( string $url ): string {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( ! str_starts_with( $url, 'https://' ) || ! ( 'fal.run' === $host || str_ends_with( $host, '.fal.run' ) ) ) {
			throw new \RuntimeException( 'fal.ai: unexpected address' );
		}
		return $url;
	}

	/**
	 * Address of the first image in a result.
	 *
	 * @param array<string,mixed> $data Result.
	 */
	public static function parse_image_url( array $data ): string {
		$url = (string) ( $data['images'][0]['url'] ?? '' );
		return str_starts_with( $url, 'https://' ) ? $url : '';
	}
}
