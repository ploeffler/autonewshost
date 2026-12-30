<?php
/**
 * OpenAI image API as an image connection.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish\Image;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Driver;
use Autonewshost\Newsdesk\Connections\Quota;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Fetch\Drivers\Http;

defined( 'ABSPATH' ) || exit;

/**
 * Own key for images (the AI connection of the same company stays separate).
 */
final class OpenAIImage implements Driver {

	public const URL   = 'https://api.openai.com/v1/images/generations';
	public const MODEL = 'gpt-image-2.5-flare';

	/** Former default, switched off by OpenAI on 2026-10-23. A stored value counts as empty. */
	private const RETIRED = 'gpt-image-1';

	/** Price of one 1536x1024 image at low quality with the default model in USD (rounded up). */
	public const PRICE = 0.01;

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
		return 'openai-image';
	}

	/** {@inheritDoc} */
	public static function type(): string {
		return 'image';
	}

	/** {@inheritDoc} */
	public static function label(): string {
		return 'OpenAI Images';
	}

	/** {@inheritDoc} */
	public static function fields(): array {
		return array(
			'key'   => array( __( 'API key', 'autonewshost' ), 'password', '' ),
			'model' => array( __( 'Model', 'autonewshost' ), 'text', self::MODEL ),
		);
	}

	/**
	 * Model of a connection: the entered one, or the default.
	 *
	 * @param Connection $c Connection.
	 */
	public static function model( Connection $c ): string {
		$model = $c->get( 'model', self::MODEL );
		return self::RETIRED === $model ? self::MODEL : $model;
	}

	/** {@inheritDoc} */
	public static function paid(): bool {
		return true;
	}

	/** {@inheritDoc} */
	public static function external_service(): array {
		return array(
			'name'        => 'OpenAI image API (https://api.openai.com/v1/images)',
			'purpose'     => __( 'Makes the AI image for posts without a usable source image.', 'autonewshost' ),
			'data'        => __( 'An image description made from the headline and section.', 'autonewshost' ),
			'terms_url'   => 'https://openai.com/policies/terms-of-use',
			'privacy_url' => 'https://openai.com/policies/privacy-policy',
		);
	}

	/** {@inheritDoc} */
	public static function legacy(): ?Connection {
		$key = (string) get_option( 'anh_nd_ai_openai_api_key', '' );
		if ( '' === $key ) {
			return null;
		}
		$limit = max( 0, (int) get_option( 'anh_nd_image_ai_per_day', 5 ) );
		return new Connection( 'openai-image-1', self::id(), 'OpenAI Images', true, array( 'image' ), array( 'key' => $key ), $limit > 0 ? $limit : null, null, 0 );
	}

	/** {@inheritDoc} */
	public function status( Connection $c ): Status {
		$key = $c->get( 'key' );
		if ( '' === $key ) {
			return new Status( Status::NOT_CONFIGURED, null, false, null, null, null, null, null, null, time() );
		}
		$start = microtime( true );
		$model = self::model( $c );
		try {
			Http::json( 'GET', 'https://api.openai.com/v1/models/' . rawurlencode( $model ), $key, array(), 8 );
		} catch ( \Throwable $e ) {
			$error = $e->getMessage();
			if ( str_starts_with( $error, 'HTTP 404' ) ) {
				/* translators: %s: model name. */
				$error = sprintf( __( 'The model “%s” does not exist (any more). Enter another one in the field “Model” or leave it empty.', 'autonewshost' ), $model );
			}
			return new Status( Status::ERROR, null, null, null, null, null, Secrets::mask( $error, $c ), time(), null, time() );
		}
		return new Status( Status::OK, true, true, null, $model, new Quota( Quota::UNKNOWN, null, null, 'usd', 'own' ), null, null, (int) round( ( microtime( true ) - $start ) * 1000 ), time() );
	}

	/**
	 * Makes one image.
	 *
	 * @param Connection $c      Connection.
	 * @param string     $prompt Prompt.
	 * @return array{b64:string,model:string}
	 */
	public static function generate( Connection $c, string $prompt ): array {
		$model = (string) apply_filters( 'anh_nd_image_model', self::model( $c ) );
		$data  = Http::json(
			'POST',
			self::URL,
			$c->get( 'key' ),
			array(
				'model'   => $model,
				'prompt'  => $prompt,
				'size'    => '1536x1024',
				'quality' => 'low',
				'n'       => 1,
			),
			180
		);
		return array(
			'b64'   => (string) ( $data['data'][0]['b64_json'] ?? '' ),
			'model' => $model,
		);
	}
}
