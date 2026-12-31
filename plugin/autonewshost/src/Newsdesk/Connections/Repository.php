<?php
/**
 * Storage of all connections (option anh_nd_connections).
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connections;

use Autonewshost\Newsdesk\Mirror\Vault;
use Autonewshost\Publish\Telegram\FoundChats;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes connections and adopts the old 1.6 settings once per driver. Secrets are
 * encrypted in the database; a Connection holds them in clear text.
 */
final class Repository {

	public const OPTION          = 'anh_nd_connections';
	public const MIGRATED_OPTION = 'anh_nd_connections_migrated';

	/**
	 * Highest number of a removed connection per driver, for drivers whose numbers are kept elsewhere.
	 */
	private const NUMBERS_OPTION = 'anh_nd_connection_numbers';

	/**
	 * Entry of MIGRATED_OPTION once clear-text secrets have been encrypted.
	 */
	private const SEALED = '_sealed';

	/**
	 * Daily call limit given to adopted paid connections. Filterable, 0 = none.
	 */
	public const ADOPTED_CALL_LIMIT = 200;

	/**
	 * Hooks the one-time takeover of old settings (after all drivers registered).
	 */
	public static function register(): void {
		add_action( 'init', array( Services::class, 'adopt' ), 98 );
		add_action( 'init', array( self::class, 'migrate_legacy' ), 99 );
		add_action( 'init', array( self::class, 'seal_stored' ), 101 );
		Rest::register();
	}

	/**
	 * Available drivers (id => class). Drivers add themselves with this filter.
	 *
	 * @return array<string,class-string<Driver>>
	 */
	public static function drivers(): array {
		/**
		 * Filters the connection drivers.
		 *
		 * @param array<string,string> $list Driver id => class implementing Driver.
		 */
		return (array) apply_filters( 'anh_nd_connection_drivers', Services::drivers() );
	}

	/**
	 * Call limit for adopted connections.
	 */
	public static function adopted_call_limit(): int {
		/**
		 * Filters the one-time daily call limit of adopted paid connections.
		 *
		 * @param int $limit Calls per day, 0 = no limit.
		 */
		return max( 0, (int) apply_filters( 'anh_nd_adopted_call_limit', self::ADOPTED_CALL_LIMIT ) );
	}

	/**
	 * All connections ordered by position.
	 *
	 * @return Connection[]
	 */
	public static function all(): array {
		$list = array();
		foreach ( (array) get_option( self::OPTION, array() ) as $row ) {
			if ( is_array( $row ) && ! empty( $row['id'] ) ) {
				$row['settings'] = array_map( static fn( $value ): string => Vault::reveal( (string) $value ), (array) ( $row['settings'] ?? array() ) );
				$list[]          = Connection::from_array( $row );
			}
		}
		usort( $list, static fn( Connection $a, Connection $b ): int => $a->order <=> $b->order );
		return $list;
	}

	/**
	 * One connection by id.
	 *
	 * @param string $id Connection id.
	 */
	public static function get( string $id ): ?Connection {
		foreach ( self::all() as $c ) {
			if ( $c->id === $id ) {
				return $c;
			}
		}
		return null;
	}

	/**
	 * Saves a connection (new id when empty) and returns it.
	 *
	 * @param Connection $c Connection.
	 */
	public static function save( Connection $c ): Connection {
		$all = self::all();
		if ( '' === $c->id ) {
			$c = $c->with_id( self::next_id( $c->driver, $all ) );
		}
		$found = false;
		foreach ( $all as $i => $old ) {
			if ( $old->id === $c->id ) {
				$all[ $i ] = $c;
				$found     = true;
				FoundChats::changed( $old, $c );
			}
		}
		if ( ! $found ) {
			if ( 0 === $c->order ) {
				$c = $c->with_order( 1 + (int) max( array_merge( array( 0 ), array_map( static fn( Connection $x ): int => $x->order, $all ) ) ) );
			}
			$all[] = $c;
		}
		self::write( $all );
		// A corrected search or text connection lifts the block after failures.
		if ( array_intersect( $c->purposes, array( 'search', 'fetch' ) ) ) {
			\Autonewshost\Newsdesk\Fetch\Failures::forget( $c->id );
			\Autonewshost\Newsdesk\Connectors\Budget::record_evidence_success();
		}
		return $c;
	}

	/**
	 * Removes a connection (and its counters and status).
	 *
	 * @param string $id Connection id.
	 */
	public static function delete( string $id ): void {
		$c = self::get( $id );
		if ( $c && Services::per_newsroom( $c->driver ) ) {
			$numbers               = (array) get_option( self::NUMBERS_OPTION, array() );
			$numbers[ $c->driver ] = max( (int) ( $numbers[ $c->driver ] ?? 0 ), (int) substr( $id, strlen( $c->driver ) + 1 ) );
			update_option( self::NUMBERS_OPTION, $numbers, false );
		}
		self::write( array_values( array_filter( self::all(), static fn( Connection $c ): bool => $c->id !== $id ) ) );
		Usage::forget( $id );
		\Autonewshost\Newsdesk\Fetch\Failures::forget( $id );
		\Autonewshost\Newsdesk\AI\TokenLog::forget( $id );
		StatusStore::forget( $id );
		FoundChats::forget( $id );
	}

	/**
	 * Enabled connections for a purpose, main provider first, rest as fallback. AI connections
	 * of single newsrooms serve none of these purposes.
	 *
	 * @param string $purpose check|group|translate|categorize|image|image-search|search|fetch.
	 * @return Connection[]
	 */
	public static function for_purpose( string $purpose ): array {
		return array_values( array_filter( self::all(), static fn( Connection $c ): bool => $c->enabled && in_array( $purpose, $c->purposes, true ) && ! Services::only_writes( $c ) ) );
	}

	/**
	 * Adopts the old 1.6 settings, once per driver. The old options stay in place.
	 */
	public static function migrate_legacy(): void {
		$done    = (array) get_option( self::MIGRATED_OPTION, array() );
		$changed = false;
		foreach ( self::drivers() as $id => $class ) {
			if ( in_array( $id, $done, true ) ) {
				continue;
			}
			$c = $class::legacy();
			if ( $c && null === self::get( $c->id ) ) {
				self::save( $c );
			}
			$done[]  = $id;
			$changed = true;
		}
		if ( $changed ) {
			update_option( self::MIGRATED_OPTION, array_values( array_unique( $done ) ), false );
		}
	}

	/**
	 * Encrypts secrets that were stored in clear text, once.
	 */
	public static function seal_stored(): void {
		$done = (array) get_option( self::MIGRATED_OPTION, array() );
		if ( in_array( self::SEALED, $done, true ) || ! function_exists( 'openssl_encrypt' ) ) {
			return;
		}
		$all = self::all();
		if ( $all ) {
			self::write( $all );
		}
		$done[] = self::SEALED;
		update_option( self::MIGRATED_OPTION, $done, false );
	}

	/**
	 * Next free id like "anthropic-2". What was sent keeps the id of its connection, so
	 * the id of a removed one is not given to another account.
	 *
	 * @param string       $driver Driver id.
	 * @param Connection[] $all    Existing connections.
	 */
	private static function next_id( string $driver, array $all ): string {
		$taken = array_map( static fn( Connection $c ): string => $c->id, $all );
		$n     = 1 + (int) ( ( (array) get_option( self::NUMBERS_OPTION, array() ) )[ $driver ] ?? 0 );
		while ( in_array( $driver . '-' . $n, $taken, true ) ) {
			++$n;
		}
		return $driver . '-' . $n;
	}

	/**
	 * Writes the list with encrypted secrets.
	 *
	 * @param Connection[] $all Connections.
	 */
	private static function write( array $all ): void {
		$stored = array();
		foreach ( (array) get_option( self::OPTION, array() ) as $row ) {
			if ( is_array( $row ) && ! empty( $row['id'] ) ) {
				$stored[ (string) $row['id'] ] = (array) ( $row['settings'] ?? array() );
			}
		}
		$rows = array();
		foreach ( $all as $c ) {
			$row = $c->to_array();
			foreach ( $c->settings as $field => $value ) {
				if ( Secrets::is_secret( $c->driver, (string) $field ) ) {
					$row['settings'][ $field ] = Secrets::seal( $value, (string) ( $stored[ $c->id ][ $field ] ?? '' ) );
				}
			}
			$rows[] = $row;
		}
		update_option( self::OPTION, $rows, false );
	}
}
