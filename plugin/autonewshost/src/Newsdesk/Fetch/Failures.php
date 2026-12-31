<?php
/**
 * Why a search or text service failed, so that it can be said at the story and at the connection.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Fetch;

use Autonewshost\Newsdesk\Connectors\Connector;

defined( 'ABSPATH' ) || exit;

/**
 * The last failure of each service (option anh_nd_fetch_failures, cleared by the next answer) and
 * the reasons of the current search. Callers mask tokens before they hand a reason in.
 */
final class Failures {

	public const OPTION = 'anh_nd_fetch_failures';

	/**
	 * How long a tool the server does not offer keeps a connector out, unless it is saved.
	 */
	private const MISSING_SECONDS = DAY_IN_SECONDS;

	/**
	 * Reasons since begin(), by service id.
	 *
	 * @var array<string,string>
	 */
	private static array $current = array();

	/**
	 * Forgets the reasons of the last search.
	 */
	public static function begin(): void {
		self::$current = array();
	}

	/**
	 * The reasons since begin() as one line, "" when nothing failed.
	 */
	public static function current(): string {
		return implode( '; ', self::$current );
	}

	/**
	 * Keeps why a service failed.
	 *
	 * @param string $id     Connection or connector id.
	 * @param string $label  Name of the service.
	 * @param string $reason Reason without any token.
	 */
	public static function note( string $id, string $label, string $reason ): void {
		$reason = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $reason ) ) );
		$reason = mb_substr( $reason, 0, 300 );

		self::$current[ $id ] = $label . ': ' . $reason;
		self::write(
			$id,
			array(
				'reason' => $reason,
				'at'     => time(),
			)
		);
	}

	/**
	 * A connector does not offer the tool it would need.
	 *
	 * @param Connector $c       Connector.
	 * @param string    $purpose search, fetch or map.
	 * @param string    $tool    Name of the tool.
	 */
	public static function note_missing( Connector $c, string $purpose, string $tool ): void {
		/* translators: %s: name of the tool. */
		self::note( $c->id, $c->label, sprintf( __( 'The server does not offer the tool %s.', 'autonewshost' ), $tool ) );
		$row                                 = self::of( $c->id );
		$row['missing'][ $purpose ][ $tool ] = self::signature( $c );
		self::write( $c->id, $row );
	}

	/**
	 * Tools of a connector the server did not offer lately.
	 *
	 * @param Connector $c       Connector.
	 * @param string    $purpose search, fetch or map.
	 * @return string[]
	 */
	public static function missing( Connector $c, string $purpose ): array {
		$row = self::of( $c->id );
		if ( (int) ( $row['at'] ?? 0 ) < time() - self::MISSING_SECONDS ) {
			return array();
		}
		return array_keys( (array) ( $row['missing'][ $purpose ] ?? array() ), self::signature( $c ), true );
	}

	/**
	 * A service answered.
	 *
	 * @param string $id Connection or connector id.
	 */
	public static function success( string $id ): void {
		// Tools found missing for another purpose stay noted.
		if ( self::of( $id ) && empty( self::of( $id )['missing'] ) ) {
			self::forget( $id );
		}
	}

	/**
	 * The stored failure of a service.
	 *
	 * @param string $id Connection or connector id.
	 * @return array<string,mixed> reason, at, missing; empty when none.
	 */
	public static function of( string $id ): array {
		return (array) ( ( (array) get_option( self::OPTION, array() ) )[ $id ] ?? array() );
	}

	/**
	 * Drops the failure of a service, e.g. because its settings were saved.
	 *
	 * @param string $id Connection or connector id.
	 */
	public static function forget( string $id ): void {
		$all = (array) get_option( self::OPTION, array() );
		if ( isset( $all[ $id ] ) ) {
			unset( $all[ $id ] );
			update_option( self::OPTION, $all, false );
		}
	}

	/**
	 * What the list of missing tools belongs to.
	 *
	 * @param Connector $c Connector.
	 */
	private static function signature( Connector $c ): string {
		return md5( $c->url . '|' . $c->tools );
	}

	/**
	 * Stores the row of a service.
	 *
	 * @param string              $id  Id.
	 * @param array<string,mixed> $row Row.
	 */
	private static function write( string $id, array $row ): void {
		$all        = (array) get_option( self::OPTION, array() );
		$all[ $id ] = array_merge( (array) ( $all[ $id ] ?? array() ), $row );
		update_option( self::OPTION, $all, false );
	}
}
