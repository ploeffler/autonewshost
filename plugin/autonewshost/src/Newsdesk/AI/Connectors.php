<?php
/**
 * Which services hang on an AI provider as connectors (MCP), read-only.
 *
 * The check lists tools only; it makes no model call and costs nothing. What a
 * connector reports is a hint about the setup, never evidence.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\AI;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connectors\Connector;
use Autonewshost\Newsdesk\Connectors\Repository as ConnectorRepository;
use Autonewshost\Newsdesk\Connectors\ToolList;
use Autonewshost\Newsdesk\Mcp\Client;
use Autonewshost\Newsdesk\Mcp\Tool;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the connector set-up of a provider connection and matches it to services.
 */
final class Connectors {

	public const KIND = 'connectors';

	/**
	 * Known services by host fragment. Extend with the filter anh_nd_connector_services.
	 *
	 * @return array<string,string> Host fragment => service name.
	 */
	public static function services(): array {
		$map = array(
			'apify.com'     => 'Apify',
			'tavily.com'    => 'Tavily',
			'fal.ai'        => 'fal.ai',
			'fal.run'       => 'fal.ai',
			'yep.com'       => 'Yep',
			'openai.com'    => 'OpenAI',
			'elevenlabs.io' => 'ElevenLabs',
		);
		$ext = apply_filters( 'anh_nd_connector_services', $map );
		return is_array( $ext ) ? $ext : $map;
	}

	/**
	 * Name of the service behind an address, or empty when unknown.
	 *
	 * @param string $url Server address.
	 */
	public static function service_for_url( string $url ): string {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return '';
		}
		foreach ( self::services() as $fragment => $name ) {
			$fragment = strtolower( (string) $fragment );
			if ( $host === $fragment || str_ends_with( $host, '.' . $fragment ) ) {
				return (string) $name;
			}
		}
		return '';
	}

	/**
	 * Reads the connectors of an AI connection (assigned connectors; the old mcp_* fields while not migrated) and counts their tools.
	 *
	 * @param Connection $c Connection.
	 * @return array<string,mixed>
	 */
	public static function inspect_tools( Connection $c ): array {
		$result = array(
			'checked' => time(),
			'mode'    => 'settings',
			'servers' => array(),
		);
		foreach ( ConnectorRepository::assigned( $c ) as $k ) {
			$result['servers'][] = self::inspect_connector( $k );
		}
		if ( ! $result['servers'] && '1' === $c->get( 'mcp_enabled' ) && '' !== trim( $c->get( 'mcp_url' ) ) ) {
			$result['servers'][] = self::inspect_server( $c->get( 'mcp_name', 'tools' ), trim( $c->get( 'mcp_url' ) ), $c->get( 'mcp_token' ), Tools::allowed( $c->get( 'mcp_tools' ) ), max( 0, (int) $c->get( 'mcp_per_day' ) ), true );
		}
		if ( ! $result['servers'] ) {
			$result['mode'] = 'none';
		}
		return $result;
	}

	/**
	 * Checks one connector: lists its tools (free of charge) and collects warnings.
	 *
	 * @param Connector $k Connector.
	 * @return array<string,mixed> Server entry (see lines()).
	 */
	public static function inspect_connector( Connector $k ): array {
		$auth  = $k->credential();
		$names = array_merge( $k->allowed(), $k->paid() );
		$entry = self::inspect_server( '' !== $k->name ? $k->name : 'tools', trim( $k->url ), $auth['token'], $names, $k->per_day, $k->enabled, $auth['scheme'] );
		if ( ! $k->enabled ) {
			$entry['warnings'][] = 'off';
		}
		if ( $k->max_calls < 1 || $k->cost_limit_usd() <= 0 ) {
			$entry['warnings'][] = 'no_limit';
		}
		$entry['warnings'] = array_values( array_unique( $entry['warnings'] ) );
		return $entry;
	}

	/**
	 * Like inspect_connector() without any network call: the settings and the last fetched tool list.
	 *
	 * @param Connector $k Connector.
	 * @return array<string,mixed>
	 */
	public static function inspect_connector_offline( Connector $k ): array {
		$allowed = array_merge( $k->allowed(), $k->paid() );
		$offered = ToolList::offered( $k );
		$entry   = array(
			'name'     => $k->name,
			'host'     => (string) wp_parse_url( $k->url, PHP_URL_HOST ),
			'service'  => self::service_for_url( $k->url ),
			'allowed'  => count( $allowed ),
			'per_day'  => $k->per_day,
			'tools'    => null === $offered ? null : count( $offered ),
			'usable'   => null === $offered ? null : count( array_intersect( $allowed, $offered ) ),
			'missing'  => null === $offered ? array() : array_values( array_diff( $allowed, $offered ) ),
			'write'    => null === $offered ? self::write_tools( $allowed ) : ToolList::risky( $k, array_intersect( $allowed, $offered ) ),
			'status'   => 'unknown',
			'warnings' => array(),
		);
		if ( '' === $entry['service'] ) {
			$entry['warnings'][] = 'unknown_service';
		}
		if ( ! $allowed ) {
			$entry['warnings'][] = 'empty_allow';
		}
		if ( $k->per_day < 1 || $k->max_calls < 1 || $k->cost_limit_usd() <= 0 ) {
			$entry['warnings'][] = 'no_limit';
		}
		if ( $entry['write'] ) {
			$entry['warnings'][] = 'write_tools';
		}
		if ( $entry['missing'] ) {
			$entry['warnings'][] = 'missing_tools';
		}
		return $entry;
	}

	/**
	 * At most five names, and how many more there are.
	 *
	 * @param string[] $names Names.
	 */
	public static function short_list( array $names ): string {
		$names = array_values( $names );
		$text  = implode( ', ', array_slice( $names, 0, 5 ) );
		if ( count( $names ) > 5 ) {
			/* translators: 1: five names of tools, 2: number of further tools. */
			$text = sprintf( __( '%1$s and %2$d more', 'autonewshost' ), $text, count( $names ) - 5 );
		}
		return $text;
	}

	/**
	 * Names of tools that look as if they change something (delete, create, update, send ...).
	 *
	 * @param string[] $names Tool names.
	 * @return string[]
	 */
	public static function write_tools( array $names ): array {
		$out = array();
		foreach ( $names as $name ) {
			$words = preg_split( '/[-_.\s]+|(?<=[a-z0-9])(?=[A-Z])/', $name ) ?: array();
			foreach ( $words as $word ) {
				if ( in_array( strtolower( $word ), array( 'delete', 'remove', 'create', 'update', 'send', 'write', 'post', 'put', 'edit', 'publish', 'drop' ), true ) ) {
					$out[] = $name;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Checks one server by address and token.
	 *
	 * @param string   $name    Server name.
	 * @param string   $url     Address.
	 * @param string   $token   Bearer token.
	 * @param string[] $allowed Allowed tools.
	 * @param int      $per_day Checks per day.
	 * @param bool     $enabled Switched on (a server that is off is not listed, only described).
	 * @param string   $scheme  Word before the token, "Bearer" or "Key".
	 * @return array<string,mixed>
	 */
	private static function inspect_server( string $name, string $url, string $token, array $allowed, int $per_day, bool $enabled, string $scheme = 'Bearer' ): array {
		$service  = self::service_for_url( $url );
		$warnings = array();
		if ( '' === $service ) {
			$warnings[] = 'unknown_service';
		}
		if ( ! $allowed ) {
			$warnings[] = 'empty_allow';
		}
		if ( $per_day < 1 ) {
			$warnings[] = 'no_limit';
		}
		$server = array(
			'name'     => $name,
			'host'     => (string) wp_parse_url( $url, PHP_URL_HOST ),
			'service'  => $service,
			'allowed'  => count( $allowed ),
			'per_day'  => $per_day,
			'tools'    => null,
			'usable'   => null,
			'missing'  => array(),
			'write'    => self::write_tools( $allowed ),
			'status'   => 'unknown',
			'reason'   => '',
			'warnings' => $warnings,
		);
		if ( ! $enabled && '' === $url ) {
			return $server;
		}
		if ( 'https' !== strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) ) {
			$server['status'] = 'not_https';
		} elseif ( '' === $token ) {
			$server['status'] = 'no_token';
		} else {
			$listed           = self::list_tools( $url, $token, $scheme );
			$server['status'] = $listed['status'];
			$server['reason'] = $listed['reason'];
			if ( null !== $listed['tools'] ) {
				$server['tools']   = count( $listed['tools'] );
				$server['usable']  = count( array_intersect( $allowed, $listed['tools'] ) );
				$server['missing'] = array_values( array_diff( $allowed, $listed['tools'] ) );
				$server['write']   = self::write_tools( array_values( array_intersect( $allowed, $listed['tools'] ) ) );
				if ( $server['missing'] ) {
					$server['warnings'][] = 'missing_tools';
				}
			}
		}
		if ( $server['write'] ) {
			$server['warnings'][] = 'write_tools';
		}
		return $server;
	}

	/**
	 * Asks an MCP server for its tool names, the same way as during work (all pages, free of charge), and
	 * ends the session afterwards. What the server said about a failure is kept.
	 *
	 * @param string $url    Server address.
	 * @param string $token  Token.
	 * @param string $scheme Word before the token, "Bearer" or "Key".
	 * @return array{status:string,tools:?array<int,string>,reason:string}
	 */
	public static function list_tools( string $url, string $token, string $scheme = 'Bearer' ): array {
		$client = Client::for_server( $url, $token, 30, $scheme );
		try {
			$tools = $client->list_tools();
		} catch ( AiException $e ) {
			return array(
				'status' => ToolList::status_of( $e ),
				'tools'  => null,
				'reason' => ToolList::reason_of( $e ),
			);
		} finally {
			$client->close();
		}
		return array(
			'status' => $tools ? 'ok' : 'empty',
			'tools'  => array_map( static fn( Tool $t ): string => $t->name, $tools ),
			'reason' => '',
		);
	}

	/**
	 * Tool names in a tools/list answer, or null when the answer is no list.
	 *
	 * @param mixed $data Decoded answer.
	 * @return array<int,string>|null
	 */
	public static function tool_names( $data ): ?array {
		if ( ! is_array( $data ) || ! isset( $data['result']['tools'] ) || ! is_array( $data['result']['tools'] ) ) {
			return null;
		}
		$names = array();
		foreach ( $data['result']['tools'] as $tool ) {
			if ( is_array( $tool ) && '' !== (string) ( $tool['name'] ?? '' ) ) {
				$names[] = (string) $tool['name'];
			}
		}
		return $names;
	}

	/**
	 * Normalised connector entries from what an OpenHands agent reports.
	 *
	 * @param array<mixed> $answer Agent answer {"servers":[{"name":"","tools":[""]}]}.
	 * @return array<string,mixed>
	 */
	public static function from_agent_report( array $answer ): array {
		$result = array(
			'checked' => time(),
			'mode'    => 'agent',
			'servers' => array(),
		);
		foreach ( (array) ( $answer['servers'] ?? array() ) as $entry ) {
			if ( ! is_array( $entry ) || '' === trim( (string) ( $entry['name'] ?? '' ) ) ) {
				continue;
			}
			$name                = trim( (string) $entry['name'] );
			$result['servers'][] = array(
				'name'     => $name,
				'host'     => '',
				'service'  => self::service_for_name( $name ),
				'allowed'  => null,
				'per_day'  => null,
				'tools'    => is_array( $entry['tools'] ?? null ) ? count( $entry['tools'] ) : null,
				'names'    => is_array( $entry['tools'] ?? null ) ? array_values( array_filter( array_map( 'strval', $entry['tools'] ) ) ) : array(),
				'missing'  => array(),
				'status'   => 'reported',
				'warnings' => array(),
			);
		}
		if ( ! $result['servers'] ) {
			$result['mode'] = 'none';
		}
		return $result;
	}

	/**
	 * Service for a server name given by an agent (e.g. "apify", "tavily-mcp").
	 *
	 * @param string $name Name.
	 */
	public static function service_for_name( string $name ): string {
		$name = strtolower( $name );
		foreach ( array_unique( array_values( self::services() ) ) as $service ) {
			$key = strtolower( preg_replace( '/[^a-z0-9]/i', '', (string) $service ) );
			if ( '' !== $key && str_contains( preg_replace( '/[^a-z0-9]/', '', $name ), $key ) ) {
				return (string) $service;
			}
		}
		return '';
	}

	/**
	 * Plain lines of a stored result for the provider tab.
	 *
	 * @param array<string,mixed> $r Result.
	 * @return array<int,array{0:string,1:string}> [kind ok|warn|bad|info, text].
	 */
	public static function lines( array $r ): array {
		$lines = array();
		$mode  = (string) ( $r['mode'] ?? 'none' );
		if ( 'unsupported' === $mode ) {
			return array( array( 'info', __( 'This provider has no connector (MCP) support in the plugin.', 'autonewshost' ) ) );
		}
		if ( 'unreadable' === $mode ) {
			return array( array( 'info', (string) ( $r['note'] ?? __( 'The connectors cannot be read.', 'autonewshost' ) ) ) );
		}
		if ( 'none' === $mode || empty( $r['servers'] ) ) {
			return array( array( 'info', __( 'No connector linked.', 'autonewshost' ) ) );
		}
		foreach ( (array) $r['servers'] as $s ) {
			$service = '' !== (string) $s['service'] ? (string) $s['service'] : __( 'unknown', 'autonewshost' );
			$tools   = null === ( $s['tools'] ?? null ) ? '' : ' (' . self::count_text( $s ) . ')';
			$host    = '' !== (string) ( $s['host'] ?? '' ) ? ' · ' . $s['host'] : '';
			$kind    = in_array( $s['status'], array( 'ok', 'reported' ), true ) ? 'ok' : 'info';
			if ( in_array( $s['status'], array( 'rejected', 'busy', 'down', 'unknown_session', 'unreachable', 'unusable', 'not_https', 'no_token' ), true ) ) {
				$kind = 'bad';
			}
			$reason  = trim( (string) ( $s['reason'] ?? '' ) );
			$lines[] = array( $kind, $service . ' – ' . (string) $s['name'] . $host . $tools . ': ' . self::status_text( (string) $s['status'] ) . ( '' === $reason ? '' : ' (' . $reason . ')' ) );
			foreach ( (array) ( $s['warnings'] ?? array() ) as $code ) {
				$lines[] = array( 'warn', self::warning_text( (string) $code, $s ) );
			}
		}
		return $lines;
	}

	/**
	 * One-line summary for the overview, e.g. "Apify (4 tools)".
	 *
	 * @param array<string,mixed>|null $r Result.
	 */
	public static function summary( ?array $r ): string {
		if ( ! $r || empty( $r['servers'] ) ) {
			return '';
		}
		$parts = array();
		foreach ( (array) $r['servers'] as $s ) {
			$name    = '' !== (string) $s['service'] ? (string) $s['service'] : (string) $s['name'];
			$parts[] = $name . ( null !== ( $s['tools'] ?? null ) ? ' (' . ( null !== ( $s['usable'] ?? null ) ? self::count_text( $s ) : (int) $s['tools'] ) . ')' : '' );
		}
		return implode( ', ', $parts );
	}

	/**
	 * "2 of 15 tools allowed", or only the number when nothing is known about the permission.
	 *
	 * @param array<string,mixed> $s Server entry.
	 */
	private static function count_text( array $s ): string {
		if ( null === ( $s['usable'] ?? null ) ) {
			/* translators: %d: number of tools */
			return sprintf( _n( '%d tool', '%d tools', (int) $s['tools'], 'autonewshost' ), (int) $s['tools'] );
		}
		/* translators: 1: number of allowed tools, 2: number of tools the server offers. */
		return sprintf( __( '%1$d of %2$d tools allowed', 'autonewshost' ), (int) $s['usable'], (int) $s['tools'] );
	}

	/**
	 * Text of a server status.
	 *
	 * @param string $status Status code.
	 */
	private static function status_text( string $status ): string {
		switch ( $status ) {
			case 'ok':
				return __( 'reachable, tools listed', 'autonewshost' );
			case 'empty':
				return __( 'reachable, but no tools offered', 'autonewshost' );
			case 'rejected':
				return __( 'token rejected', 'autonewshost' );
			case 'unreachable':
				return __( 'server not reachable', 'autonewshost' );
			case 'busy':
				return __( 'the service is slowing down, try again later', 'autonewshost' );
			case 'down':
				return __( 'the service is disturbed', 'autonewshost' );
			case 'unknown_session':
				return __( 'the server does not know the session any more', 'autonewshost' );
			case 'unusable':
				return __( 'answer is no tool list', 'autonewshost' );
			case 'not_https':
				return __( 'address is not https', 'autonewshost' );
			case 'no_token':
				return __( 'token missing', 'autonewshost' );
			case 'reported':
				return __( 'reported by the agent (not verified)', 'autonewshost' );
		}
		return __( 'not checked', 'autonewshost' );
	}

	/**
	 * Text of a warning.
	 *
	 * @param string              $code Warning code.
	 * @param array<string,mixed> $s    Server entry.
	 */
	private static function warning_text( string $code, array $s ): string {
		switch ( $code ) {
			case 'no_limit':
				return __( 'No daily limit is set for checks with tools: the connector will not run, or would run unlimited if one is set later. Set a limit.', 'autonewshost' );
			case 'empty_allow':
				return __( 'The list of allowed tools is empty: no tool can run.', 'autonewshost' );
			case 'off':
				return __( 'This connector is switched off.', 'autonewshost' );
			case 'write_tools':
				/* translators: %s: tool names */
				return sprintf( __( 'Allowed tools that can change or delete data or cost money: %s', 'autonewshost' ), self::short_list( (array) ( $s['write'] ?? array() ) ) );
			case 'unknown_service':
				return __( 'The address belongs to no known service. Check what it costs.', 'autonewshost' );
			case 'missing_tools':
				/* translators: %s: tool names */
				return sprintf( __( 'Allowed but not offered by the server: %s', 'autonewshost' ), self::short_list( (array) ( $s['missing'] ?? array() ) ) );
		}
		return $code;
	}
}
