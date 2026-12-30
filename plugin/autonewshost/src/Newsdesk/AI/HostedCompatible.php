<?php
/**
 * Services with a fixed address that speak the OpenAI Chat Completions API.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\AI;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\Usage;

defined( 'ABSPATH' ) || exit;

/**
 * Prefilled connection: only the key is missing.
 */
abstract class HostedCompatible extends OpenAICompatible {

	/**
	 * Fields with the recommended models.
	 *
	 * @param string $check   Model for checks.
	 * @param string $routine Model for routine tasks.
	 * @param string $hard    Model for hard cases.
	 * @return array<string,array{0:string,1:string,2:string}>
	 */
	protected static function hosted_fields( string $check, string $routine, string $hard ): array {
		return array(
			'api_key'       => array( __( 'API key', 'autonewshost' ), 'password', '' ),
			'model'         => array( __( 'Model for checks', 'autonewshost' ), 'text', $check ),
			'model_routine' => array( __( 'Model for routine tasks (grouping borderline cases, names)', 'autonewshost' ), 'text', $routine ),
			'model_hard'    => array( __( 'Model for hard cases (second look at conflicts and held checks)', 'autonewshost' ), 'text', $hard ),
		);
	}

	/**
	 * Calls per day a new connection starts with, see Editor::create().
	 */
	public static function default_limit_calls(): int {
		return Repository::adopted_call_limit();
	}

	/**
	 * These drivers came after 1.6, there is nothing to take over.
	 */
	public static function legacy(): ?Connection {
		return null;
	}

	/**
	 * What is wrong with the key or the account, before any model is asked for.
	 *
	 * @param string $key Key.
	 * @return array{ok:bool,code:string,text:string}|null Null when nothing is wrong so far.
	 * @throws AiException When the service cannot be reached.
	 */
	abstract protected function check_account( string $key ): ?array;

	/**
	 * Asks the service for one model.
	 *
	 * @param string $model Model.
	 * @return array{0:int,1:mixed} Status and decoded body.
	 * @throws AiException When the service cannot be reached.
	 */
	abstract protected function ask_model( string $model ): array;

	/** {@inheritDoc} */
	public function verify(): array {
		$key = trim( $this->setting( 'api_key' ) );
		if ( '' === $key ) {
			return KeyCheck::result( KeyCheck::NO_KEY, static::label() );
		}
		if ( KeyCheck::is_foreign( $key, static::id() ) ) {
			return KeyCheck::result( KeyCheck::WRONG_KIND, static::label() );
		}
		try {
			$problem = $this->check_account( $key );
		} catch ( AiException $e ) {
			$problem = KeyCheck::result( KeyCheck::UNREACHABLE, static::label() );
		}
		return $problem ?? $this->check_models( fn( string $model ): array => $this->ask_model( $model ) );
	}

	/**
	 * Asks for the models of all task tiers.
	 *
	 * @param callable $ask See KeyCheck::models().
	 * @return array{ok:bool,code:string,text:string}
	 */
	protected function check_models( callable $ask ): array {
		return KeyCheck::models( static::label(), $this->models_in_use(), $ask );
	}

	/** {@inheritDoc} */
	public function status( Connection $c ): Status {
		$self   = new static( $c );
		$start  = microtime( true );
		$result = $self->verify();
		$now    = time();
		$states = array(
			KeyCheck::OK     => Status::OK,
			KeyCheck::NO_KEY => Status::NOT_CONFIGURED,
		);
		$known  = in_array( $result['code'], array( KeyCheck::OK, KeyCheck::NO_CREDIT, KeyCheck::NO_MODEL ), true ); // The key was accepted.
		return new Status(
			$states[ $result['code'] ] ?? Status::ERROR,
			KeyCheck::NO_KEY === $result['code'] ? null : KeyCheck::UNREACHABLE !== $result['code'],
			$known ? true : ( KeyCheck::UNREACHABLE === $result['code'] ? null : false ),
			null,
			$known ? $self->setting( 'model' ) : null,
			Usage::quota( $c ),
			$result['ok'] ? null : $result['text'],
			$result['ok'] ? null : $now,
			(int) round( ( microtime( true ) - $start ) * 1000 ),
			$now
		);
	}

	/**
	 * Result of "Check key and rights": the sentence of verify() is all there is.
	 *
	 * @return array<string,mixed>
	 */
	public function inspect(): array {
		return array(
			'provider' => static::id(),
			'checked'  => time(),
		);
	}

	/** {@inheritDoc} */
	public function test(): string {
		$result = $this->verify();
		if ( ! $result['ok'] ) {
			throw new AiException( esc_html( $result['text'] ) );
		}
		return $result['text'];
	}
}
