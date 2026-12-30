<?php
/**
 * What the free check of a key said last, for the connections page and the setup.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\AI;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\StatusStore;

defined( 'ABSPATH' ) || exit;

/**
 * Runs Base::verify() when a connection is saved and keeps its sentence. It only counts for the
 * settings it was made with.
 */
final class Verdict {

	private const KIND = 'key';

	/**
	 * Providers with a key of their own.
	 */
	public const PROVIDERS = array(
		'openhands'  => OpenHands::class,
		'anthropic'  => Anthropic::class,
		'openai'     => OpenAI::class,
		'gemini'     => Gemini::class,
		'openrouter' => OpenRouter::class,
	);

	/**
	 * Checks the key of a saved connection and stores the result. An accepted key takes the place
	 * of a connection in use that never got one, and prepares the first session of OpenHands.
	 *
	 * @param Connection $c Connection.
	 * @return array{ok:bool,code:string,text:string}|null Null if there is nothing to check.
	 */
	public static function run( Connection $c ): ?array {
		if ( ! isset( self::PROVIDERS[ $c->driver ] ) || ! $c->enabled || '' === $c->get( 'api_key' ) ) {
			return null;
		}
		$class  = self::PROVIDERS[ $c->driver ];
		$result = ( new $class( $c ) )->verify();
		self::keep( $c, $result );
		if ( $result['ok'] ) {
			$active = Registry::active_connection();
			if ( $active->id !== $c->id && ! Services::only_writes( $c ) && isset( self::PROVIDERS[ $active->driver ] ) && '' === $active->get( 'api_key' ) ) {
				Registry::set_active( $c->id );
			}
			if ( OpenHands::id() === $c->driver ) {
				OpenHandsStart::begin( $c );
			}
		}
		return $result;
	}

	/**
	 * Stores a result.
	 *
	 * @param Connection                             $c      Connection.
	 * @param array{ok:bool,code:string,text:string} $result Result of Base::verify().
	 */
	public static function keep( Connection $c, array $result ): void {
		Checks::put(
			$c->id,
			self::KIND,
			$result + array(
				'at'    => time(),
				'print' => self::fingerprint( $c ),
			)
		);
	}

	/**
	 * The stored result, null if there is none for these settings. That a provider could not be
	 * reached no longer counts once a later check worked.
	 *
	 * @param Connection $c Connection.
	 * @return array{ok:bool,code:string,text:string}|null
	 */
	public static function of( Connection $c ): ?array {
		$result = Checks::get( $c->id, self::KIND );
		if ( null === $result || ! hash_equals( self::fingerprint( $c ), (string) ( $result['print'] ?? '' ) ) ) {
			return null;
		}
		$status = StatusStore::get( $c->id );
		if ( KeyCheck::UNREACHABLE === $result['code'] && $status && Status::OK === $status->state && $status->checked_at >= (int) $result['at'] ) {
			return null;
		}
		return array(
			'ok'   => (bool) $result['ok'],
			'code' => (string) $result['code'],
			'text' => (string) $result['text'],
		);
	}

	/**
	 * Why a connection of these providers cannot be used, besides its limit: key, model or session.
	 *
	 * @param Connection $c Connection.
	 * @return string Empty if nothing speaks against it.
	 */
	public static function problem( Connection $c ): string {
		$result = self::of( $c );
		if ( $result && ! $result['ok'] ) {
			return $result['text'];
		}
		if ( OpenHands::id() !== $c->driver ) {
			return '';
		}
		if ( '' === $c->get( 'api_key' ) ) {
			return KeyCheck::result( KeyCheck::NO_KEY, OpenHands::label() )['text'];
		}
		if ( '' !== OpenHands::trouble() ) {
			return OpenHands::trouble();
		}
		return '' === (string) get_option( OpenHands::OPT_CONVERSATION, '' ) ? OpenHandsStart::view()['text'] : '';
	}

	/**
	 * Fingerprint of the settings, from which nobody can read the key.
	 *
	 * @param Connection $c Connection.
	 */
	private static function fingerprint( Connection $c ): string {
		$settings = Repository::get( $c->id )->settings ?? $c->settings;
		ksort( $settings );
		return wp_hash( (string) wp_json_encode( $settings ) );
	}
}
