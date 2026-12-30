<?php
/**
 * Available AI providers and the active connection.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\AI;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Driver;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Lists providers and builds the provider of the active connection.
 */
final class Registry {

	/**
	 * Option of 1.6 with the id of the active provider (kept for the takeover).
	 */
	public const OPTION = 'anh_nd_ai_provider';

	/**
	 * Option with the id of the active connection (exactly one is active).
	 */
	public const ACTIVE_OPTION = 'anh_nd_ai_active';

	/**
	 * Registers the AI providers as connection drivers.
	 */
	public static function register(): void {
		add_filter(
			'anh_nd_connection_drivers',
			static function ( $drivers ) {
				foreach ( self::providers() as $id => $class ) {
					if ( is_subclass_of( $class, Driver::class ) ) {
						$drivers[ $id ] = $class;
					}
				}
				return $drivers;
			}
		);
	}

	/**
	 * Provider classes in the order shown in the backend.
	 *
	 * @return array<string,class-string<Provider>>
	 */
	public static function providers(): array {
		$list = array();
		foreach ( array( Ollama::class, OpenHands::class, Anthropic::class, OpenAI::class, Gemini::class, OpenRouter::class, OpenAICompatible::class ) as $class ) {
			$list[ $class::id() ] = $class;
		}
		/**
		 * Filters the available AI providers (id => class implementing Provider; to use connections it must also implement Connections\Driver).
		 *
		 * @param array<string,string> $list Providers.
		 */
		return apply_filters( 'anh_nd_ai_providers', $list );
	}

	/**
	 * Stored connections that belong to an AI provider and are for all. Those of single
	 * newsrooms only write, see writer(); nothing else may find them.
	 *
	 * @return Connection[]
	 */
	public static function connections(): array {
		$providers = self::providers();
		return array_values( array_filter( Repository::all(), static fn( Connection $c ): bool => isset( $providers[ $c->driver ] ) && ! Services::only_writes( $c ) ) );
	}

	/**
	 * The connection a newsroom writes with instead of the shared ones, null if it has none.
	 * It is the answer even if it is switched off or its provider is gone, so that nothing is
	 * written through another one.
	 *
	 * @param int $newsroom_id Newsroom.
	 */
	public static function writer( int $newsroom_id ): ?Connection {
		foreach ( $newsroom_id > 0 ? Repository::all() : array() as $c ) {
			if ( Services::only_writes( $c ) && in_array( $newsroom_id, $c->newsrooms, true ) ) {
				return $c;
			}
		}
		return null;
	}

	/**
	 * The active connection: the chosen one, else the one of the provider that was
	 * active in 1.6, else the first AI connection, else one built from the old options.
	 */
	public static function active_connection(): Connection {
		$all = self::connections();
		$id  = (string) get_option( self::ACTIVE_OPTION, '' );
		foreach ( $all as $c ) {
			if ( $c->id === $id ) {
				return $c;
			}
		}
		$old = (string) get_option( self::OPTION, 'ollama' );
		foreach ( $all as $c ) {
			if ( $c->driver === $old ) {
				return $c;
			}
		}
		return $all ? $all[0] : self::connection_for_driver( isset( self::providers()[ $old ] ) ? $old : 'ollama' );
	}

	/**
	 * Id of the active connection.
	 */
	public static function active_connection_id(): string {
		return self::active_connection()->id;
	}

	/**
	 * Id of the provider of the active connection.
	 */
	public static function active_id(): string {
		return self::active_connection()->driver;
	}

	/**
	 * Makes a connection the active one. One of single newsrooms cannot be it.
	 *
	 * @param string $connection_id Connection id.
	 */
	public static function set_active( string $connection_id ): void {
		$c = Repository::get( $connection_id );
		if ( $c && ! Services::only_writes( $c ) ) {
			update_option( self::ACTIVE_OPTION, $connection_id, false );
		}
	}

	/**
	 * First stored connection of a provider, else one built from the old 1.6 options.
	 *
	 * @param string $driver Provider id.
	 */
	public static function connection_for_driver( string $driver ): Connection {
		foreach ( self::connections() as $c ) {
			if ( $c->driver === $driver ) {
				return $c;
			}
		}
		$class = self::providers()[ $driver ] ?? Ollama::class;
		foreach ( Repository::all() as $c ) {
			if ( $c->driver === $driver ) { // It only writes. The old options may hold its key, so they do not count.
				return new Connection( '', $class::id(), $class::label(), false, Base::PURPOSES );
			}
		}
		$c = is_subclass_of( $class, Driver::class ) ? $class::legacy() : null;
		return $c ?? new Connection( $class::id() . '-1', $class::id(), $class::label(), false, Base::PURPOSES ); // Off: nobody set it up.
	}

	/**
	 * Provider of a connection, or of the active connection.
	 *
	 * @param string|null $id Connection id (a provider id also works: its first connection).
	 */
	public static function make( ?string $id = null ): Provider {
		if ( null === $id ) {
			$connection = self::active_connection();
		} else {
			$connection = Repository::get( $id ) ?? ( isset( self::providers()[ $id ] ) ? self::connection_for_driver( $id ) : self::active_connection() );
		}
		$class = self::providers()[ $connection->driver ] ?? Ollama::class;
		return new $class( $connection );
	}
}
