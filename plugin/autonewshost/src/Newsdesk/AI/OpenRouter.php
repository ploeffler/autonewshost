<?php
/**
 * OpenRouter: models of many providers through one account.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\AI;

defined( 'ABSPATH' ) || exit;

/**
 * OpenRouter provider: the compatible client with OpenRouter's fixed address. The key can be
 * entered or fetched by signing in, see OAuth\OpenRouter.
 */
final class OpenRouter extends HostedCompatible {

	public const BASE          = 'https://openrouter.ai/api/v1';
	public const MODEL         = 'openai/gpt-6.1-terra';
	public const MODEL_ROUTINE = 'openai/gpt-6-luna';
	public const MODEL_HARD    = 'openai/gpt-6.2-sol';

	/** {@inheritDoc} */
	public static function id(): string {
		return 'openrouter';
	}

	/** {@inheritDoc} */
	public static function label(): string {
		return 'OpenRouter';
	}

	/** {@inheritDoc} */
	public static function fields(): array {
		return self::hosted_fields( self::MODEL, self::MODEL_ROUTINE, self::MODEL_HARD );
	}

	/** {@inheritDoc} */
	public static function external_service(): array {
		return array(
			'name'        => 'OpenRouter (https://openrouter.ai)',
			'purpose'     => __( 'Checks and grouping decisions by the models you choose. OpenRouter passes the texts on to the provider of the model.', 'autonewshost' ),
			'data'        => __( 'Titles and texts of the reports of an event and the check instructions. When you sign in, the return address of this site.', 'autonewshost' ),
			'terms_url'   => 'https://openrouter.ai/terms',
			'privacy_url' => 'https://openrouter.ai/privacy',
		);
	}

	/** {@inheritDoc} */
	protected function base(): string {
		return self::BASE;
	}

	/**
	 * The model list is public, so only the state of the key itself shows whether it works.
	 *
	 * @param string $key Key.
	 * @return array{ok:bool,code:string,text:string}|null Null when nothing is wrong.
	 */
	protected function check_account( string $key ): ?array {
		list( $status, $data ) = Http::request( 'GET', $this->base() . '/key', $this->headers(), null, 8 );
		$code                  = KeyCheck::reason( $status, $data );
		if ( KeyCheck::OK !== $code ) { // There is no model in this question.
			return KeyCheck::result( KeyCheck::NO_MODEL === $code ? KeyCheck::UNREACHABLE : $code, self::label() );
		}
		$info = is_array( $data ) ? (array) ( $data['data'] ?? array() ) : array();
		if ( ! empty( $info['is_management_key'] ) || ! empty( $info['is_provisioning_key'] ) ) {
			return KeyCheck::result( KeyCheck::WRONG_KIND, self::label(), '', __( 'Wrong kind of key: this one manages the OpenRouter account and cannot call models. Create a normal API key.', 'autonewshost' ) );
		}
		if ( isset( $info['limit_remaining'] ) && (float) $info['limit_remaining'] <= 0 ) {
			return KeyCheck::result( KeyCheck::NO_CREDIT, self::label(), '', __( 'The spending limit of this key is used up: raise it at OpenRouter.', 'autonewshost' ) );
		}
		$paid = array_filter( $this->models_in_use(), static fn( string $model ): bool => ! str_ends_with( $model, ':free' ) );
		if ( ! empty( $info['is_free_tier'] ) && $paid ) {
			return KeyCheck::result( KeyCheck::NO_CREDIT, self::label(), '', __( 'The key works, but no credit has ever been bought for this OpenRouter account: top it up there.', 'autonewshost' ) );
		}
		return null;
	}

	/**
	 * Asks for a model. The question is public, so the key is not sent.
	 *
	 * @param string $model Model, provider/name.
	 * @return array{0:int,1:mixed}
	 */
	protected function ask_model( string $model ): array {
		return Http::request( 'GET', $this->base() . '/models/' . implode( '/', array_map( 'rawurlencode', explode( '/', $model ) ) ) . '/endpoints', array(), null, 8 );
	}
}
