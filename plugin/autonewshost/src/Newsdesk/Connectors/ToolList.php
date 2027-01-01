<?php
/**
 * The tool list of a connector: fetched from its server, stored with the hints of the server, and the
 * base of the check boxes that say which tools are allowed.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connectors;

use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Fetch\ConnectorSource;
use Autonewshost\Newsdesk\Mcp\Client;
use Autonewshost\Newsdesk\Mcp\Tool;
use Autonewshost\Newsdesk\OAuth\Link;

defined( 'ABSPATH' ) || exit;

/**
 * Option anh_nd_connector_tools: per connector id the address it was read from, the time, the tools
 * (name unchanged, short description, hints), the names that are new since the fetch before, whether
 * the first selection was made, and the last failure. Never holds a token.
 */
final class ToolList {

	public const OPTION = 'anh_nd_connector_tools';

	/**
	 * Characters of a description that are kept.
	 */
	private const DESCRIPTION = 300;

	/**
	 * Words in a name that say the tool changes something.
	 */
	private const CHANGE_WORDS = array( 'add', 'approve', 'archive', 'attach', 'cancel', 'clear', 'connect', 'create', 'delete', 'detach', 'disconnect', 'drop', 'duplicate', 'edit', 'erase', 'invite', 'merge', 'move', 'post', 'publish', 'put', 'rebase', 'remove', 'rename', 'reset', 'restore', 'save', 'send', 'set', 'submit', 'update', 'upload', 'write' );

	/**
	 * Words in a name that say the tool only reads.
	 */
	private const READ_WORDS = array( 'check', 'count', 'crawl', 'docs', 'estimate', 'extract', 'fetch', 'find', 'get', 'list', 'map', 'query', 'read', 'recommend', 'research', 'search', 'show' );

	/**
	 * A tool name as it is stored: unchanged, without the characters that separate names.
	 *
	 * @param string $name Name.
	 */
	public static function clean( string $name ): string {
		return mb_substr( (string) preg_replace( '/[\s,;\p{C}<>"\']+/u', '', $name ), 0, 200 );
	}

	/**
	 * The names in a list separated by commas, spaces or lines.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function names( string $text ): array {
		$names = preg_split( '/[\s,;]+/', $text ) ?: array();
		return array_values( array_unique( array_filter( array_map( array( self::class, 'clean' ), $names ), 'strlen' ) ) );
	}

	/**
	 * Whether two lists name the same tools.
	 *
	 * @param string[] $a Names.
	 * @param string[] $b Names.
	 */
	public static function same( array $a, array $b ): bool {
		return ! array_diff( $a, $b ) && ! array_diff( $b, $a );
	}

	/**
	 * The stored entry of a connector, empty when nothing was read from its present address.
	 *
	 * @param Connector $k Connector.
	 * @return array<string,mixed>
	 */
	public static function of( Connector $k ): array {
		$entry = ( (array) get_option( self::OPTION, array() ) )[ $k->id ] ?? array();
		return is_array( $entry ) && ( $entry['url'] ?? '' ) === $k->url ? $entry : array();
	}

	/**
	 * The names the server offered at the last good fetch, null when there was none.
	 *
	 * @param Connector $k Connector.
	 * @return string[]|null
	 */
	public static function offered( Connector $k ): ?array {
		$entry = self::of( $k );
		return isset( $entry['at'] ) ? array_values( array_map( static fn( array $t ): string => (string) $t['name'], (array) $entry['tools'] ) ) : null;
	}

	/**
	 * Drops the list of a connector.
	 *
	 * @param string $id Connector id.
	 */
	public static function forget( string $id ): void {
		$all = (array) get_option( self::OPTION, array() );
		if ( isset( $all[ $id ] ) ) {
			unset( $all[ $id ] );
			update_option( self::OPTION, $all, false );
		}
	}

	/**
	 * What a failed fetch is called: rejected, busy, down, unknown_session, unreachable or unusable.
	 *
	 * @param AiException $e Failure of the client; its code is the HTTP status.
	 */
	public static function status_of( AiException $e ): string {
		$code = (int) $e->getCode();
		if ( in_array( $code, array( 401, 403 ), true ) ) {
			return 'rejected';
		}
		if ( 429 === $code ) {
			return 'busy';
		}
		if ( $code >= 500 ) {
			return 'down';
		}
		if ( 404 === $code ) {
			return 'unknown_session';
		}
		return 0 === $code ? 'unreachable' : 'unusable';
	}

	/**
	 * What the server said about a failed fetch: one line, at most 200 characters, never a token.
	 *
	 * @param AiException $e Failure of the client.
	 */
	public static function reason_of( AiException $e ): string {
		$text = html_entity_decode( $e->getMessage(), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', Secrets::mask( $text ) ) ), 0, 200 );
	}

	/**
	 * Fetches the tools of a saved connector and keeps them (free of charge, no model call). The first
	 * good fetch ticks the tools; later ones change no selection. A failure keeps list and selection.
	 *
	 * @param Connector $k Saved connector.
	 * @return string ok, empty, rejected, busy, down, unknown_session, unreachable, unusable, not_https or no_token.
	 */
	public static function fetch( Connector $k ): string {
		$signed = null === FalConnector::connection( $k ) ? Link::resolve( $k ) : $k;
		$auth   = $signed->credential();
		if ( 'https' !== strtolower( (string) wp_parse_url( $k->url, PHP_URL_SCHEME ) ) ) {
			return self::failed( $k, 'not_https' );
		}
		if ( '' === $auth['token'] ) {
			return self::failed( $k, 'no_token' );
		}
		$client = Client::for_server( $k->url, $auth['token'], 30, $auth['scheme'] );
		try {
			$tools = $client->list_tools();
		} catch ( AiException $e ) {
			return self::failed( $k, self::status_of( $e ), self::reason_of( $e ) );
		} finally {
			$client->close();
		}
		self::store(
			$k,
			array_map(
				static fn( Tool $t ): array => array(
					'name'        => self::clean( $t->name ),
					'description' => mb_substr( trim( wp_strip_all_tags( $t->description ) ), 0, self::DESCRIPTION ),
					'read'        => $t->read_only,
					'destructive' => $t->destructive,
				),
				$tools
			)
		);
		return $tools ? 'ok' : 'empty';
	}

	/**
	 * Keeps a list of tools and makes the first selection.
	 *
	 * @param Connector                      $k     Saved connector.
	 * @param array<int,array<string,mixed>> $tools Tools (name, description, read, destructive).
	 */
	public static function store( Connector $k, array $tools ): void {
		$old    = self::of( $k );
		$names  = array_values( array_map( static fn( array $t ): string => (string) $t['name'], $tools ) );
		$before = isset( $old['at'] ) ? array_map( static fn( array $t ): string => (string) $t['name'], (array) $old['tools'] ) : null;
		$picked = ! empty( $old['picked'] );
		self::write(
			$k->id,
			array(
				'url'    => $k->url,
				'at'     => time(),
				'tools'  => array_values( $tools ),
				'new'    => null === $before ? array() : array_values( array_diff( $names, $before ) ),
				'picked' => $picked || (bool) $names,
				'failed' => null,
			)
		);
		if ( ! $picked && $names ) {
			self::first_selection( $k );
		}
	}

	/**
	 * The first selection: all tools (at fal without the locked ones). A list somebody entered stays.
	 *
	 * @param Connector $k Connector with a stored list.
	 */
	private static function first_selection( Connector $k ): void {
		$def     = Catalog::get( $k->service );
		$listed  = $k->listed();
		$preset  = ! $listed;
		$presets = $def ? array_merge( array( (array) ( $def['tools'] ?? array() ) ), (array) ( $def['old_tools'] ?? array() ) ) : array();
		foreach ( $presets as $one ) {
			$preset = $preset || self::same( $listed, (array) $one );
		}
		$changes = array();
		if ( $preset ) {
			$changes['tools'] = implode( ',', self::selection( $k, 'all' ) );
		} elseif ( ! isset( $def['uses'] ) ) {
			// An own connector so far went by the words in the names; keep what it used.
			foreach ( array( 'search', 'fetch', 'map' ) as $purpose ) {
				if ( '' === $k->{$purpose . '_tool'} ) {
					$changes[ $purpose . '_tool' ] = ConnectorSource::pick_name( array_values( array_intersect( $listed, (array) self::offered( $k ) ) ), $purpose );
				}
			}
		}
		if ( $changes ) {
			Repository::save( $k->with( $changes ) );
		}
	}

	/**
	 * The offered names of a preset selection.
	 *
	 * @param Connector $k    Connector with a stored list.
	 * @param string    $what all, read or none.
	 * @return string[]
	 */
	public static function selection( Connector $k, string $what ): array {
		$names = array();
		foreach ( 'none' === $what ? array() : (array) ( self::of( $k )['tools'] ?? array() ) as $tool ) {
			if ( '' === self::lock( $k, (string) $tool['name'] ) && ( 'read' !== $what || 'read' === self::kind( $k, $tool ) ) ) {
				$names[] = (string) $tool['name'];
			}
		}
		return $names;
	}

	/**
	 * Why a tool cannot be sent now: "" (it can), "switch" (fal: needs the switch) or "never".
	 *
	 * @param Connector $k    Connector.
	 * @param string    $name Tool name.
	 */
	public static function lock( Connector $k, string $name ): string {
		if ( ! FalConnector::applies( $k ) || in_array( $name, FalConnector::LOOKUP, true ) ) {
			return '';
		}
		if ( in_array( $name, array_merge( FalConnector::CHANGE, FalConnector::PAID ), true ) ) {
			return $k->extended ? '' : 'switch';
		}
		return 'never';
	}

	/**
	 * What a tool does: paid, change, read or unknown. The hints of the server are only hints.
	 *
	 * @param Connector           $k    Connector.
	 * @param array<string,mixed> $tool Stored tool.
	 */
	public static function kind( Connector $k, array $tool ): string {
		$name  = (string) ( $tool['name'] ?? '' );
		$words = array_map( 'strtolower', preg_split( '/[-_.\/:\s]+|(?<=[a-z0-9])(?=[A-Z])/', $name ) ?: array() );
		if (
			( FalConnector::applies( $k ) && in_array( $name, array_merge( FalConnector::PAID, array( 'submit_jobs' ) ), true ) )
			|| ( 'apify' === $k->service && ( str_contains( $name, '--' ) || str_starts_with( $name, 'call-actor' ) ) )
			|| ( 'elevenlabs' === $k->service && array_intersect( $words, array( 'generate', 'run', 'execute', 'transcribe', 'clone', 'design', 'outbound' ) ) )
		) {
			return 'paid';
		}
		if ( ! empty( $tool['destructive'] ) || false === ( $tool['read'] ?? null ) || array_intersect( $words, self::CHANGE_WORDS ) ) {
			return 'change';
		}
		return true === ( $tool['read'] ?? null ) || array_intersect( $words, self::READ_WORDS ) ? 'read' : 'unknown';
	}

	/**
	 * Those names that change or delete data or cost money.
	 *
	 * @param Connector $k     Connector with a stored list.
	 * @param string[]  $names Names.
	 * @return string[]
	 */
	public static function risky( Connector $k, array $names ): array {
		$out = array();
		foreach ( (array) ( self::of( $k )['tools'] ?? array() ) as $tool ) {
			if ( in_array( (string) $tool['name'], $names, true ) && in_array( self::kind( $k, $tool ), array( 'paid', 'change' ), true ) ) {
				$out[] = (string) $tool['name'];
			}
		}
		return $out;
	}

	/**
	 * Keeps why a fetch failed. The list and the selection of the fetch before stay.
	 *
	 * @param Connector $k      Connector.
	 * @param string    $status Status.
	 * @param string    $reason What the server said.
	 */
	private static function failed( Connector $k, string $status, string $reason = '' ): string {
		self::write(
			$k->id,
			array_merge(
				self::of( $k ),
				array(
					'url'    => $k->url,
					'failed' => array(
						'status' => $status,
						'reason' => $reason,
						'at'     => time(),
					),
				)
			)
		);
		return $status;
	}

	/**
	 * Stores the entry of a connector.
	 *
	 * @param string              $id    Connector id.
	 * @param array<string,mixed> $entry Entry.
	 */
	private static function write( string $id, array $entry ): void {
		$all        = (array) get_option( self::OPTION, array() );
		$all[ $id ] = $entry;
		update_option( self::OPTION, $all, false );
	}
}
