<?php
/**
 * AI text tasks of other plugins over the configured connections.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Api;

use Autonewshost\Ai\Models;
use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\AI\Base;
use Autonewshost\Newsdesk\AI\ImageCapable;
use Autonewshost\Newsdesk\AI\Provider;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\CallerUsage;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Connections\StandIn;
use Autonewshost\Newsdesk\Connections\Usage;

defined( 'ABSPATH' ) || exit;

/**
 * The active connection is asked first, then the other AI connections used for
 * checking that may stand in (StandIn), in their order. Limits, amounts and cost counting are those of the
 * connection; the caller's share is counted on top. A newsroom with a connection of its
 * own for writing uses that one alone, also if it cannot answer.
 */
final class Ai {

	/**
	 * Longest system plus prompt text in bytes.
	 */
	public const MAX_INPUT = 400000;

	/**
	 * Pictures of one task: formats that Anthropic and OpenAI both take, number and size. Both
	 * allow more; this is what a description of a look needs.
	 */
	public const IMAGE_TYPES     = array( 'image/jpeg', 'image/png', 'image/webp' );
	public const MAX_IMAGES      = 4;
	public const MAX_IMAGE_BYTES = 3000000;

	/**
	 * Runs one task.
	 *
	 * @param array<string,mixed> $request caller, prompt, system, schema, tier, newsroom, images (type, data as base64).
	 * @return array<string,mixed>|\WP_Error data, connection, provider, usage; with images also whether they were looked at.
	 */
	public static function run( array $request ) {
		$caller = sanitize_key( (string) ( $request['caller'] ?? '' ) );
		$prompt = (string) ( $request['prompt'] ?? '' );
		$system = (string) ( $request['system'] ?? '' );
		if ( '' === $caller || '' === trim( $prompt ) ) {
			return new \WP_Error( 'anh_nd_invalid', 'caller and prompt are required.', array( 'status' => 400 ) );
		}
		if ( strlen( $system ) + strlen( $prompt ) > self::MAX_INPUT ) {
			return new \WP_Error( 'anh_nd_too_large', 'The text is too long.', array( 'status' => 413 ) );
		}
		$images = $request['images'] ?? array();
		if ( ! self::valid_images( $images ) ) {
			return new \WP_Error( 'anh_nd_invalid', 'images must be a short list of small JPEG, PNG or WebP pictures.', array( 'status' => 400 ) );
		}
		$schema = isset( $request['schema'] ) && is_array( $request['schema'] ) && $request['schema'] ? $request['schema'] : array(
			'type'                 => 'object',
			'properties'           => array( 'text' => array( 'type' => 'string' ) ),
			'required'             => array( 'text' ),
			'additionalProperties' => false,
		);
		$reason = '';
		$tries  = self::tries( $request, $reason );
		$errors = '' === $reason ? array() : array( $reason );
		$spent  = null;
		try {
			$result = Usage::measure(
				static function () use ( $request, $tries, $system, $prompt, $schema, $images, &$errors ) {
					$providers = Registry::providers();
					foreach ( $tries as $try ) {
						$c = $try[0];
						if ( ! $c->enabled || ! isset( $providers[ $c->driver ] ) ) { // Only the one of a newsroom can be like that.
							$errors[] = $c->label . ': ' . Gate::reason_text( 'inactive', $c );
							continue;
						}
						try {
							$provider = Base::tiered( new $providers[ $c->driver ]( $c ), (string) ( $request['tier'] ?? 'check' ) );
							if ( '' !== $try[1] && $provider instanceof Base ) {
								$provider = $provider->with_model( $try[1] );
							}
							$seen = false;
							$data = $images ? self::complete_with_images( $provider, $system, $prompt, $schema, $images, $seen ) : $provider->complete( $system, $prompt, $schema );
							return array(
								'data'       => $data,
								'connection' => $c->id,
								'provider'   => $c->driver,
								'model'      => $provider instanceof Base ? $provider->model() : '',
								// The model that stood in, and why it had to: the first attempt did not answer.
								'fallback'   => $try[2] ? implode( ' | ', $errors ) : '',
							) + ( $images ? array( 'images' => $seen ) : array() );
						} catch ( AiException $e ) {
							$errors[] = $c->label . ': ' . Secrets::mask( $e->getMessage(), $c );
						}
					}
					return null;
				},
				$spent
			);
		} finally {
			if ( $spent && $spent['calls'] > 0 ) {
				CallerUsage::add( $caller, $spent );
			}
		}
		if ( null === $result ) {
			$message = $errors ? implode( ' | ', $errors ) : 'No AI connection is available.';
			return new \WP_Error( 'anh_nd_ai_failed', $message, array( 'status' => 502 ) );
		}
		$result['usage'] = $spent;
		return $result;
	}

	/**
	 * Asks with the pictures if the provider can take them. A model that refuses them (HTTP 400,
	 * 415 or 422) is asked again without, so that the rest of the task is done.
	 *
	 * @param Provider                                  $provider Provider.
	 * @param string                                    $system   Instructions.
	 * @param string                                    $prompt   Task.
	 * @param array<string,mixed>                       $schema   JSON schema.
	 * @param array<int,array{type:string,data:string}> $images   Pictures.
	 * @param bool                                      $seen     Set to whether the answer rests on the pictures.
	 * @return array<mixed>
	 * @throws AiException On failure.
	 */
	private static function complete_with_images( Provider $provider, string $system, string $prompt, array $schema, array $images, bool &$seen ): array {
		if ( $provider instanceof ImageCapable ) {
			try {
				$data = $provider->complete_with_images( $system, $prompt, $schema, $images );
				$seen = true;
				return $data;
			} catch ( AiException $e ) {
				if ( ! preg_match( '/^HTTP (400|415|422)\b/', $e->getMessage() ) ) {
					throw $e;
				}
			}
		}
		return $provider->complete( $system, $prompt, $schema );
	}

	/**
	 * Whether pictures have the expected shape, number and size.
	 *
	 * @param mixed $images Value of the request.
	 */
	private static function valid_images( $images ): bool {
		if ( ! is_array( $images ) || count( $images ) > self::MAX_IMAGES ) {
			return false;
		}
		foreach ( $images as $image ) {
			if ( ! is_array( $image ) || ! in_array( $image['type'] ?? null, self::IMAGE_TYPES, true ) || ! is_string( $image['data'] ?? null )
				|| '' === $image['data'] || strlen( $image['data'] ) > self::MAX_IMAGE_BYTES || ! preg_match( '#^[A-Za-z0-9+/]+={0,2}$#D', $image['data'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * What a task would cost, before it is sent: at the connection that is asked first.
	 *
	 * @param int $newsroom Newsroom something is written for, 0 for none.
	 * @param int $chars    Length of the texts.
	 * @param int $images   Number of pictures.
	 * @return array{usd:float|null,free:bool,images:bool}|null `usd` null if the price is unknown, `images` whether it
	 *         can look at pictures; null without a connection that can be asked now.
	 */
	public static function quote( int $newsroom, int $chars, int $images = 0 ): ?array {
		$providers = Registry::providers();
		foreach ( self::connections( $newsroom ) as $c ) {
			$class = $providers[ $c->driver ] ?? null;
			if ( ! $class || null !== Gate::check( $c ) ) {
				continue;
			}
			$sees     = is_subclass_of( $class, ImageCapable::class );
			$provider = new $class( $c );
			return array(
				'usd'    => $provider instanceof Base ? $provider->expected_usd( $chars, $sees ? $images : 0 ) : null,
				'free'   => '1' === $c->get( 'free' ) || ( $provider instanceof Base && ! $class::paid() ),
				'images' => $sees,
			);
		}
		return null;
	}

	/**
	 * What is asked, in the order it is asked: the chosen connection and model first, then the
	 * fallback model. Without a chosen model the connections are tried as before.
	 *
	 * @param array<string,mixed> $request Task.
	 * @param string              $reason  Set to why nothing is asked besides the model that stands in.
	 * @return array<int,array{0:Connection,1:string,2:bool}> Connection, model (empty: its own), is fallback.
	 */
	private static function tries( array $request, string &$reason ): array {
		$newsroom = absint( $request['newsroom'] ?? 0 );
		$model    = self::model_id( $request['model'] ?? '' );
		$own      = self::connection( $model, $request['connection'] ?? '', $newsroom );
		$tries    = array();
		if ( $own ) {
			// The chosen connection alone: the stored connection is not changed, and no other one answers instead.
			$tries[] = array( $own, $model, false );
		} elseif ( '' !== $model ) {
			// A chosen model never gives way to the model of the website (#564, #533): only the one that stands in may answer.
			$chosen = is_string( $request['connection'] ?? '' ) ? sanitize_key( $request['connection'] ) : '';
			$reason = self::elsewhere( $chosen ) ? 'The chosen connection writes for another newsroom.' : 'The chosen model is gone with its connection.';
		} else {
			foreach ( self::connections( $newsroom ) as $c ) {
				$tries[] = array( $c, '', false );
			}
		}
		$fallback = self::model_id( $request['fallback_model'] ?? '' );
		$second   = '' === $fallback ? null : self::connection( $fallback, $request['fallback_connection'] ?? '', $newsroom );
		if ( '' !== $fallback && $second && ! ( $own && $second->id === $own->id && $fallback === $model ) ) {
			$tries[] = array( $second, $fallback, true );
		}
		return $tries;
	}

	/**
	 * The connection a task names, null for none, an unknown one or one of another newsroom.
	 *
	 * @param string $model    Model of the task, empty for none.
	 * @param mixed  $id       Connection id as sent.
	 * @param int    $newsroom Newsroom the task is written for, 0 for none.
	 */
	private static function connection( string $model, $id, int $newsroom = 0 ): ?Connection {
		$id = is_string( $id ) ? sanitize_key( $id ) : '';
		if ( '' === $model || '' === $id ) {
			return null;
		}
		foreach ( Models::selectable( $newsroom ) as $c ) {
			if ( $c->id === $id ) {
				return $c;
			}
		}
		return null;
	}

	/**
	 * Model id as providers write it, empty for anything else.
	 *
	 * @param mixed $model Model as sent.
	 */
	private static function model_id( $model ): string {
		return is_string( $model ) && preg_match( '~\A[A-Za-z0-9][A-Za-z0-9._:/-]{0,190}\z~', $model ) ? $model : '';
	}

	/**
	 * Whether a connection exists but is not one this task may use.
	 *
	 * @param string $id Connection id.
	 */
	private static function elsewhere( string $id ): bool {
		if ( '' === $id ) {
			return false;
		}
		foreach ( Connections::all() as $c ) {
			if ( $c->id === $id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Connections in the order they are tried.
	 *
	 * @param int $newsroom Newsroom something is written for, 0 for everything else.
	 * @return Connection[] Only the one of the newsroom if it has one, even if it is switched off.
	 */
	public static function connections( int $newsroom = 0 ): array {
		$own = Registry::writer( $newsroom );
		if ( $own ) {
			return array( $own );
		}
		$providers = Registry::providers();
		$active    = Registry::active_connection();
		$out       = isset( $providers[ $active->driver ] ) && $active->enabled ? array( $active->id => $active ) : array();
		foreach ( Registry::connections() as $c ) {
			if ( $c->enabled && in_array( 'check', $c->purposes, true ) && StandIn::allows( $c ) ) {
				$out += array( $c->id => $c );
			}
		}
		return array_values( $out );
	}
}
