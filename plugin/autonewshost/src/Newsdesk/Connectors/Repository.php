<?php
/**
 * Storage of the connectors, their assignment to AI connections and the migration of the 1.9 tool settings.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connectors;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Mirror\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * Option anh_nd_connectors holds the list (not autoloaded), tokens encrypted. An AI connection names its connectors
 * in the setting "connectors" (ids, comma separated, at most MAX_PER_CONNECTION).
 */
final class Repository {

	public const OPTION             = 'anh_nd_connectors';
	public const MIGRATED_OPTION    = 'anh_nd_connectors_migrated';
	public const MAX_PER_CONNECTION = 3;

	/**
	 * Entry of MIGRATED_OPTION once clear-text tokens have been encrypted.
	 */
	private const SEALED = '_sealed';

	/**
	 * Entry of MIGRATED_OPTION once the default tool lists of before 1.6 have been replaced.
	 */
	private const PRESETS = '_presets16';

	/**
	 * Hooks the one-time migration (after the connections were adopted).
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'migrate' ), 100 );
		add_action( 'init', array( self::class, 'seal_stored' ), 101 );
		add_action( 'init', array( self::class, 'replace_old_presets' ), 102 );
		Rest::register();
	}

	/**
	 * All connectors in the order stored.
	 *
	 * @return Connector[]
	 */
	public static function all(): array {
		$list = array();
		foreach ( (array) get_option( self::OPTION, array() ) as $row ) {
			if ( is_array( $row ) && ! empty( $row['id'] ) ) {
				$row['token'] = Vault::reveal( (string) ( $row['token'] ?? '' ) );
				$list[]       = Connector::from_array( $row );
			}
		}
		return $list;
	}

	/**
	 * One connector by id.
	 *
	 * @param string $id Connector id.
	 */
	public static function get( string $id ): ?Connector {
		foreach ( self::all() as $c ) {
			if ( $c->id === $id ) {
				return $c;
			}
		}
		return null;
	}

	/**
	 * Saves a connector (new id when empty) and returns it.
	 *
	 * @param Connector $c Connector.
	 */
	public static function save( Connector $c ): Connector {
		$all = self::all();
		if ( '' === $c->id ) {
			$c = $c->with( array( 'id' => self::next_id( '' !== $c->service ? $c->service : 'custom', $all ) ) );
		}
		$found = false;
		foreach ( $all as $i => $old ) {
			if ( $old->id === $c->id ) {
				$all[ $i ] = $c;
				$found     = true;
			}
		}
		if ( ! $found ) {
			$all[] = $c;
		}
		self::write( $all );
		return $c;
	}

	/**
	 * Removes a connector, its counters and its assignments.
	 *
	 * @param string $id Connector id.
	 */
	public static function delete( string $id ): void {
		self::write( array_values( array_filter( self::all(), static fn( Connector $c ): bool => $c->id !== $id ) ) );
		( new \Autonewshost\Newsdesk\OAuth\Session() )->sign_out( $id );
		\Autonewshost\Newsdesk\OAuth\Store::forget( $id );
		Budget::forget( $id );
		\Autonewshost\Newsdesk\Fetch\Failures::forget( $id );
		ToolList::forget( $id );
		foreach ( Connections::all() as $conn ) {
			$ids = self::assigned_ids( $conn );
			if ( in_array( $id, $ids, true ) ) {
				Connections::save( self::assign( $conn, array_values( array_diff( $ids, array( $id ) ) ) ) );
			}
		}
	}

	/**
	 * Ids of the connectors assigned to an AI connection (at most three, in the order given).
	 *
	 * @param Connection $conn AI connection.
	 * @return string[]
	 */
	public static function assigned_ids( Connection $conn ): array {
		$ids = preg_split( '/[\s,;]+/', $conn->get( 'connectors' ) ) ?: array();
		$ids = array_values( array_unique( array_filter( array_map( static fn( string $i ): string => (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $i ), $ids ) ) ) );
		return array_slice( $ids, 0, self::MAX_PER_CONNECTION );
	}

	/**
	 * The existing connectors assigned to an AI connection.
	 *
	 * @param Connection $conn AI connection.
	 * @return Connector[]
	 */
	public static function assigned( Connection $conn ): array {
		$out = array();
		foreach ( self::assigned_ids( $conn ) as $id ) {
			$c = self::get( $id );
			if ( $c ) {
				// Carries the signed-in access token; for use only, never saved. A fal connector with the key of the
				// fal connection needs no sign-in, see Connector::credential().
				$out[] = FalConnector::connection( $c ) ? $c : \Autonewshost\Newsdesk\OAuth\Link::resolve( $c );
			}
		}
		return $out;
	}

	/**
	 * Copy of an AI connection with the given connectors (at most three; none = key removed).
	 *
	 * @param Connection $conn AI connection.
	 * @param string[]   $ids  Connector ids.
	 */
	public static function assign( Connection $conn, array $ids ): Connection {
		$ids      = array_slice( array_values( array_unique( array_filter( array_map( 'strval', $ids ) ) ) ), 0, self::MAX_PER_CONNECTION );
		$settings = $conn->settings;
		if ( $ids ) {
			$settings['connectors'] = implode( ',', $ids );
		} else {
			unset( $settings['connectors'] );
		}
		return $conn->with_settings( $settings );
	}

	/**
	 * Turns the tool settings (mcp_*) of each AI connection into a connector and assigns it. Runs once
	 * per connection; behaviour stays the same: the legacy fields are cleared, so they no longer apply.
	 */
	public static function migrate(): void {
		$done    = (array) get_option( self::MIGRATED_OPTION, array() );
		$changed = false;
		foreach ( Connections::all() as $conn ) {
			if ( in_array( $conn->id, $done, true ) ) {
				continue;
			}
			$done[]  = $conn->id;
			$changed = true;
			$url     = trim( $conn->get( 'mcp_url' ) );
			if ( '' === $url && '' === $conn->get( 'mcp_token' ) ) {
				continue;
			}
			$key   = Catalog::key_for_url( $url );
			$def   = Catalog::get( $key ) ?? array();
			$made  = self::save(
				new Connector(
					'',
					'' !== $key ? $key : 'custom',
					trim( ( $def['name'] ?? '' ) . ' (' . $conn->label . ')' ),
					'1' === $conn->get( 'mcp_enabled' ),
					$url,
					$conn->get( 'mcp_name', 'tools' ),
					$conn->get( 'mcp_token' ),
					$conn->get( 'mcp_tools' ),
					max( 0, (int) $conn->get( 'mcp_per_day' ) ),
					max( 0, (int) $conn->get( 'mcp_max_calls', '5' ) ),
					$conn->get( 'mcp_cost_limit' ),
					$conn->get( 'mcp_run_cap', '0.5' )
				)
			);
			$clean = $conn->settings;
			foreach ( array( 'mcp_enabled', 'mcp_url', 'mcp_name', 'mcp_token', 'mcp_tools', 'mcp_per_day', 'mcp_max_calls', 'mcp_cost_limit', 'mcp_run_cap' ) as $field ) {
				unset( $clean[ $field ] );
			}
			Connections::save( self::assign( $conn->with_settings( $clean ), array_merge( self::assigned_ids( $conn ), array( $made->id ) ) ) );
		}
		if ( $changed ) {
			update_option( self::MIGRATED_OPTION, $done, false );
		}
	}

	/**
	 * Encrypts tokens that were stored in clear text, once.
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
	 * Once: a connector whose tools are still exactly a former default of its service gets today's default.
	 * A list somebody changed stays; its warnings name what the server no longer offers.
	 */
	public static function replace_old_presets(): void {
		$done = (array) get_option( self::MIGRATED_OPTION, array() );
		if ( in_array( self::PRESETS, $done, true ) ) {
			return;
		}
		foreach ( self::all() as $c ) {
			$def = Catalog::get( $c->service );
			foreach ( (array) ( $def['old_tools'] ?? array() ) as $old ) {
				if ( ToolList::same( $c->listed(), (array) $old ) ) {
					self::save( $c->with( array( 'tools' => implode( ',', (array) $def['tools'] ) ) ) );
					break;
				}
			}
		}
		$done[] = self::PRESETS;
		update_option( self::MIGRATED_OPTION, $done, false );
	}

	/**
	 * Next free id like "apify-2".
	 *
	 * @param string      $service Service key.
	 * @param Connector[] $all     Existing connectors.
	 */
	private static function next_id( string $service, array $all ): string {
		$service = (string) preg_replace( '/[^a-z0-9]/', '', strtolower( $service ) );
		$taken   = array_map( static fn( Connector $c ): string => $c->id, $all );
		$n       = 1;
		while ( in_array( $service . '-' . $n, $taken, true ) ) {
			++$n;
		}
		return $service . '-' . $n;
	}

	/**
	 * Writes the list with encrypted tokens.
	 *
	 * @param Connector[] $all Connectors.
	 */
	private static function write( array $all ): void {
		$stored = array();
		foreach ( (array) get_option( self::OPTION, array() ) as $row ) {
			if ( is_array( $row ) && ! empty( $row['id'] ) ) {
				$stored[ (string) $row['id'] ] = (string) ( $row['token'] ?? '' );
			}
		}
		$rows = array();
		foreach ( $all as $c ) {
			$row          = $c->to_array();
			$row['token'] = Secrets::seal( $c->token, $stored[ $c->id ] ?? '' );
			$rows[]       = $row;
		}
		update_option( self::OPTION, $rows, false );
	}
}
