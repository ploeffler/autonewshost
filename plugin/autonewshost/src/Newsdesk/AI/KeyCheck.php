<?php
/**
 * Says in one sentence what is wrong with the key of an AI connection.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Reasons and sentences of Base::verify(). The checks only read (key, model), use no tokens and
 * cost nothing. A sentence never holds the key or a text of the provider.
 */
final class KeyCheck {

	public const OK          = 'ok';
	public const NO_KEY      = 'no_key';
	public const WRONG_KIND  = 'wrong_kind';
	public const REJECTED    = 'rejected';
	public const NO_CREDIT   = 'no_credit';
	public const NO_MODEL    = 'no_model';
	public const UNREACHABLE = 'unreachable';

	/**
	 * Beginnings of keys that show whose key it is, longest first.
	 */
	private const PREFIXES = array(
		'sk-ant-'    => 'anthropic',
		'sk-or-'     => 'openrouter',
		'sk-proj-'   => 'openai',
		'sk-svcacct' => 'openai',
		'sk-admin'   => 'openai',
		'AIza'       => 'gemini',
		'AQ.'        => 'gemini',
	);

	/**
	 * Result of a check.
	 *
	 * @param string $code  One of the constants.
	 * @param string $name  Name of the provider.
	 * @param string $model Model, for NO_MODEL.
	 * @param string $text  Sentence that fits better than the usual one.
	 * @return array{ok:bool,code:string,text:string}
	 */
	public static function result( string $code, string $name, string $model = '', string $text = '' ): array {
		return array(
			'ok'   => self::OK === $code,
			'code' => $code,
			'text' => '' !== $text ? $text : self::text( $code, $name, $model ),
		);
	}

	/**
	 * The usual sentence for a reason.
	 *
	 * @param string $code  Reason.
	 * @param string $name  Name of the provider.
	 * @param string $model Model.
	 */
	private static function text( string $code, string $name, string $model ): string {
		switch ( $code ) {
			case self::OK:
				/* translators: %s: provider */
				return sprintf( __( '%s accepts the key and offers the chosen models.', 'autonewshost' ), $name );
			case self::NO_KEY:
				return __( 'No key entered.', 'autonewshost' );
			case self::WRONG_KIND:
				/* translators: %s: provider */
				return sprintf( __( 'Wrong kind of key: this is not an API key of %s.', 'autonewshost' ), $name );
			case self::REJECTED:
				/* translators: %s: provider */
				return sprintf( __( '%s rejects the key: copy it again in full or create a new one.', 'autonewshost' ), $name );
			case self::NO_CREDIT:
				/* translators: %s: provider */
				return sprintf( __( 'The account at %s has no credit left: top it up there.', 'autonewshost' ), $name );
			case self::NO_MODEL:
				/* translators: 1: model, 2: provider */
				return sprintf( __( 'The key works, but the model %1$s is not available at %2$s: choose another one.', 'autonewshost' ), $model, $name );
		}
		/* translators: %s: provider */
		return sprintf( __( '%s cannot be reached at the moment: try again in a few minutes.', 'autonewshost' ), $name );
	}

	/**
	 * Whether a key clearly belongs to another provider. Such a key is not sent.
	 *
	 * @param string $key    Key.
	 * @param string $driver Driver id it was entered for.
	 */
	public static function is_foreign( string $key, string $driver ): bool {
		foreach ( self::PREFIXES as $prefix => $owner ) {
			if ( str_starts_with( trim( $key ), $prefix ) ) {
				return $owner !== $driver;
			}
		}
		return false;
	}

	/**
	 * Reason behind an answer of a provider. Read from the documented errors: OpenAI reports a
	 * missing credit as 429 insufficient_quota, Anthropic as 400 or 402, Gemini and OpenRouter as 402;
	 * Gemini rejects a key with 400 instead of 401.
	 *
	 * @param int   $status HTTP status.
	 * @param mixed $data   Decoded body.
	 */
	public static function reason( int $status, $data ): string {
		if ( $status >= 200 && $status < 300 ) {
			return self::OK;
		}
		$error = is_array( $data ) ? (string) wp_json_encode( $data['error'] ?? $data[0]['error'] ?? $data ) : '';
		if ( 402 === $status || ( in_array( $status, array( 400, 403, 429 ), true ) && preg_match( '/insufficient_quota|credit balance|billing|FAILED_PRECONDITION/i', $error ) ) ) {
			return self::NO_CREDIT;
		}
		if ( in_array( $status, array( 401, 403 ), true ) || ( 400 === $status && preg_match( '/api.?key|auth.?key/i', $error ) ) ) {
			return self::REJECTED;
		}
		return 404 === $status ? self::NO_MODEL : self::UNREACHABLE;
	}

	/**
	 * Asks the provider for each model and stops at the first problem.
	 *
	 * @param string   $name   Name of the provider.
	 * @param string[] $models Models.
	 * @param callable $ask    fn( string $model ): array{0:int,1:mixed} status and decoded body.
	 * @return array{ok:bool,code:string,text:string}
	 */
	public static function models( string $name, array $models, callable $ask ): array {
		foreach ( $models as $model ) {
			try {
				list( $status, $data ) = $ask( $model );
			} catch ( AiException $e ) {
				return self::result( self::UNREACHABLE, $name );
			}
			$code = self::reason( (int) $status, $data );
			if ( self::OK !== $code ) {
				return self::result( $code, $name, $model );
			}
		}
		return self::result( self::OK, $name );
	}

	/**
	 * The same check for providers that never show the credit: the good result says so.
	 *
	 * @param string   $name   Name of the provider.
	 * @param string[] $models Models.
	 * @param callable $ask    See models().
	 * @return array{ok:bool,code:string,text:string}
	 */
	public static function models_without_credit( string $name, array $models, callable $ask ): array {
		$result = self::models( $name, $models, $ask );
		/* translators: %s: provider */
		return $result['ok'] ? self::result( self::OK, $name, '', sprintf( __( '%s accepts the key and offers the chosen models. Whether the account has credit only shows with the first request.', 'autonewshost' ), $name ) ) : $result;
	}
}
