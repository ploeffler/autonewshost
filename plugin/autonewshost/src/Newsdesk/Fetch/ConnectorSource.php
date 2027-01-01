<?php
/**
 * Procurement through AI connectors (MCP): search and page text from the tools of a connector,
 * called by the plugin itself with the shared daily budget of the connectors.
 *
 * The connector's text is stored only after the plugin checked robots.txt of the address and the
 * paywall stage of the text; no second download takes place. Direct connections (Yep, Tavily,
 * Apify) stay as the replacement ("Ersatz") behind this path, see Providers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Fetch;

use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Connectors\Budget;
use Autonewshost\Newsdesk\Connectors\Catalog;
use Autonewshost\Newsdesk\Connectors\Connector;
use Autonewshost\Newsdesk\Connectors\FalConnector;
use Autonewshost\Newsdesk\Connectors\Repository;
use Autonewshost\Newsdesk\Connectors\ToolList;
use Autonewshost\Newsdesk\Fetch\Drivers\Tavily;
use Autonewshost\Newsdesk\Mcp\Client;
use Autonewshost\Newsdesk\Mcp\Tool;
use Autonewshost\Newsdesk\OAuth\Link;
use Autonewshost\Newsdesk\OAuth\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Search and page text through connectors.
 */
final class ConnectorSource {

	public const ORIGIN    = 'connector_article';
	public const MIN_CHARS = 400;
	public const MAX_CHARS = 24000;

	private const SEARCH_NAME = '/search/i';
	private const FETCH_NAME  = '/extract|fetch|scrape|read|browser|content/i';
	private const QUERY_PROPS = array( 'query', 'q', 'search', 'search_query', 'searchQuery', 'keywords', 'term' );
	private const URL_PROPS   = array( 'url', 'urls', 'uri', 'link', 'address' );
	private const LIMIT_PROPS = array( 'max_results', 'maxResults', 'limit', 'num_results', 'count' );

	private const MAP_NAME = '/(^|[_.-])map$/i';

	/**
	 * Replaces the client factory (tests). Receives (url, token), returns a Client.
	 *
	 * @var callable|null
	 */
	private static $factory = null;

	/**
	 * Tools per connector id, for one request.
	 *
	 * @var array<string,array<int,Tool>>
	 */
	private static array $tools = array();

	/**
	 * Sets the client factory.
	 *
	 * @param callable|null $factory Factory or null for the default.
	 */
	public static function set_client_factory( ?callable $factory ): void {
		self::$factory = $factory;
		self::$tools   = array();
	}

	/**
	 * Whether a connector with room today has a tool for the purpose (no network call).
	 *
	 * @param string $purpose search, fetch or map.
	 */
	public static function available( string $purpose ): bool {
		return (bool) self::candidates( $purpose );
	}

	/**
	 * Search with the first connector that answers.
	 *
	 * @param string              $query   Search terms.
	 * @param array<string,mixed> $options include_domains and others as for Providers::search().
	 * @return array<int,array{url:string,title:string,text:string,published:int}>|null Empty when a connector
	 *         answered without a hit, null when unavailable or failed.
	 */
	public static function search( string $query, array $options = array() ): ?array {
		$answered = null;
		foreach ( self::candidates( 'search' ) as $connector ) {
			$text = self::call( $connector, 'search', $query, $options );
			if ( null === $text ) {
				continue;
			}
			$rows = self::parse_results( $text );
			if ( $rows ) {
				return array_values( array_filter( $rows, static fn( array $r ): bool => Url::allowed( $r['url'] ) ) );
			}
			$answered = array();
		}
		return $answered;
	}

	/**
	 * Article addresses of a site from the map tool of the first connector that has one.
	 *
	 * @param string $url   Front page.
	 * @param int    $limit Most addresses.
	 * @return string[]|null Null when unavailable, failed or nothing found.
	 */
	public static function map( string $url, int $limit ): ?array {
		foreach ( self::candidates( 'map' ) as $connector ) {
			$text = self::call( $connector, 'map', $url, array( 'limit' => $limit ) );
			$urls = null === $text ? array() : self::parse_map( $text );
			if ( $urls ) {
				return array_slice( $urls, 0, $limit );
			}
		}
		return null;
	}

	/**
	 * Addresses of a map answer: JSON as Tavily's own interface gives it, or lines of text.
	 *
	 * @param string $text Tool text.
	 * @return string[]
	 */
	public static function parse_map( string $text ): array {
		$json = json_decode( trim( $text ), true );
		if ( is_array( $json ) ) {
			$out = Tavily::parse_map( array_is_list( $json ) ? array( 'results' => $json ) : $json );
		} else {
			// The asked address itself is named as "Base URL".
			$text = (string) preg_replace( '/^\s*Base URL\s*:.*$/mi', '', $text );
			preg_match_all( '#https?://[^\s<>"\'\)\]]+#i', $text, $m );
			$out = array_map( static fn( string $u ): string => rtrim( $u, '.,;' ), $m[0] );
		}
		return array_values( array_unique( array_filter( $out, array( Url::class, 'allowed' ) ) ) );
	}

	/**
	 * Page text of an address from the first connector that gives full text. Nothing is returned for
	 * addresses robots.txt closes, for texts behind a paywall or login and for snippets.
	 *
	 * @param string $url Address.
	 * @return string|null Text, null when unavailable or not usable.
	 */
	public static function extract( string $url ): ?string {
		$connectors = self::candidates( 'fetch' );
		if ( ! $connectors || ! Url::allowed( $url ) || ! Robots::url_allowed( $url ) ) {
			return null;
		}
		foreach ( $connectors as $connector ) {
			$raw = self::call( $connector, 'fetch', $url, array() );
			if ( null === $raw ) {
				continue;
			}
			$text = self::article_text( $raw );
			if ( mb_strlen( $text ) < self::MIN_CHARS || null !== FullText::barrier( array(), $text ) ) {
				continue; // A snippet or a locked page: the paywall is never bypassed.
			}
			return mb_substr( $text, 0, self::MAX_CHARS );
		}
		return null;
	}

	/**
	 * Connectors with room today that allow a tool for the purpose. No network call: a signed-in
	 * connector counts with its stored sign-in, which is renewed only when it is used.
	 *
	 * @param string $purpose search, fetch or map.
	 * @return Connector[]
	 */
	private static function candidates( string $purpose ): array {
		$list = array();
		foreach ( Repository::all() as $c ) {
			// fal searches its own models and library, never the web.
			if ( FalConnector::applies( $c ) ) {
				continue;
			}
			$ready = self::signed_in( $c ) ? Link::placeholder( $c ) : $c;
			if ( null === $ready->config() || ! Budget::allows( $ready ) ) {
				continue;
			}
			if ( self::tool_for( $c, self::offered( $c, $purpose ), $purpose ) ) {
				$list[] = $c;
			}
		}
		return $list;
	}

	/**
	 * Whether a sign-in (OAuth) is stored for the connector.
	 *
	 * @param Connector $c Connector.
	 */
	private static function signed_in( Connector $c ): bool {
		return Link::linked( $c->id ) && null !== Store::get( $c->id )['token'];
	}

	/**
	 * Allowed tools without those the server does not offer, as far as that is known: from the last
	 * fetched tool list or from the last use.
	 *
	 * @param Connector $c       Connector.
	 * @param string    $purpose search, fetch or map.
	 * @return string[]
	 */
	private static function offered( Connector $c, string $purpose ): array {
		$names   = $c->allowed();
		$offered = ToolList::offered( $c );
		if ( null !== $offered ) {
			$names = array_intersect( $names, $offered );
		}
		return array_values( array_diff( $names, Failures::missing( $c, $purpose ) ) );
	}

	/**
	 * The tool of a connector for the purpose. A known service has fixed names, an own connector the
	 * tool the operator chose; only a connector whose tools were never fetched goes by the words in
	 * the names.
	 *
	 * @param Connector $c       Connector.
	 * @param string[]  $names   Allowed and offered names.
	 * @param string    $purpose search, fetch or map.
	 */
	private static function tool_for( Connector $c, array $names, string $purpose ): string {
		$def = Catalog::get( $c->service );
		if ( isset( $def['uses'] ) ) {
			return (string) ( array_values( array_intersect( (array) ( $def['uses'][ $purpose ] ?? array() ), $names ) )[0] ?? '' );
		}
		$chosen = array(
			'search' => $c->search_tool,
			'fetch'  => $c->fetch_tool,
			'map'    => $c->map_tool,
		)[ $purpose ] ?? '';
		if ( '' !== $chosen ) {
			return in_array( $chosen, $names, true ) ? $chosen : '';
		}
		return null === ToolList::offered( $c ) ? self::pick_name( $names, $purpose ) : '';
	}

	/**
	 * First tool name that fits the purpose by its words.
	 *
	 * @param string[] $names   Allowed names.
	 * @param string   $purpose search, fetch or map.
	 */
	public static function pick_name( array $names, string $purpose ): string {
		if ( 'map' === $purpose ) {
			return (string) ( array_values( preg_grep( self::MAP_NAME, $names ) ?: array() )[0] ?? '' );
		}
		if ( 'search' === $purpose ) {
			foreach ( $names as $n ) {
				if ( preg_match( self::SEARCH_NAME, $n ) ) {
					return $n;
				}
			}
		}
		foreach ( $names as $n ) {
			if ( ( 'fetch' === $purpose && preg_match( self::FETCH_NAME, $n ) && ! preg_match( self::SEARCH_NAME, $n ) ) || preg_match( '/web-browser/i', $n ) ) {
				return $n;
			}
		}
		return '';
	}

	/**
	 * Calls the tool of a connector; counts the call against the shared budget. Never throws; why it
	 * failed is kept in Failures.
	 *
	 * @param Connector           $c       Connector.
	 * @param string              $purpose search, fetch or map.
	 * @param string              $input   Search terms or address.
	 * @param array<string,mixed> $options Search options, or "limit" of a map.
	 * @return string|null The answer (may be empty), null when the call failed or did not go out.
	 */
	private static function call( Connector $c, string $purpose, string $input, array $options ): ?string {
		$name = self::tool_for( $c, self::offered( $c, $purpose ), $purpose );
		if ( '' === $name ) {
			return null;
		}
		$signed = self::signed_in( $c );
		if ( $signed ) {
			// Carries the access token, renewed when due; for use only, never saved.
			$resolved = Link::resolve( $c );
			if ( '' !== $resolved->token ) {
				$c = $resolved;
			} elseif ( '' === $c->token ) {
				self::failed( $c, __( 'The sign-in could not be renewed. Sign in again.', 'autonewshost' ) );
				return null;
			}
		}
		$config = $c->config();
		if ( null === $config ) {
			return null;
		}
		$client = null;
		try {
			$client = self::$factory ? ( self::$factory )( $c->url, $c->token ) : Client::for_server( $c->url, $c->token, 30 );
			if ( ! isset( self::$tools[ $c->id ] ) ) {
				self::$tools[ $c->id ] = $client->list_tools();
			}
			$tool = null;
			foreach ( self::$tools[ $c->id ] as $t ) {
				if ( $t->name === $name ) {
					$tool = $t;
				}
			}
			if ( ! $tool ) {
				Failures::note_missing( $c, $purpose, $name );
				return null;
			}
			$args = self::arguments( $tool, $purpose, $input, $options );
			if ( null === $args ) {
				/* translators: %s: name of the tool. */
				self::failed( $c, sprintf( __( 'The tool %s takes no search terms or address.', 'autonewshost' ), $name ) );
				return null;
			}
			if ( ! Budget::reserve( $c, (float) $config['run_cap'] ) ) {
				return null;
			}
			$result = $client->call_tool( $name, $args );
		} catch ( AiException $e ) {
			self::failed( $c, html_entity_decode( $e->getMessage(), ENT_QUOTES ) );
			return null;
		} finally {
			if ( $client ) {
				$client->close();
			}
		}
		if ( $result['error'] ) {
			self::failed( $c, $result['text'] );
			return null;
		}
		Failures::success( $c->id );
		return $result['text'];
	}

	/**
	 * Keeps why a connector failed, without its token.
	 *
	 * @param Connector $c      Connector.
	 * @param string    $reason Reason.
	 */
	private static function failed( Connector $c, string $reason ): void {
		Failures::note( $c->id, $c->label, Secrets::mask( $c->mask( $reason ) ) );
	}

	/**
	 * Arguments for a tool from its input schema, or null when the schema has no fitting field.
	 *
	 * @param Tool                $tool    Tool.
	 * @param string              $purpose search, fetch or map.
	 * @param string              $input   Search terms or address.
	 * @param array<string,mixed> $options Search options, or "limit" of a map.
	 * @return array<string,mixed>|null
	 */
	public static function arguments( Tool $tool, string $purpose, string $input, array $options ): ?array {
		$props = (array) ( $tool->schema['properties'] ?? array() );
		$args  = array();
		$field = '';
		foreach ( 'search' !== $purpose ? array_merge( self::URL_PROPS, self::QUERY_PROPS ) : self::QUERY_PROPS as $name ) {
			if ( isset( $props[ $name ] ) ) {
				$field = $name;
				break;
			}
		}
		if ( '' === $field ) {
			return null;
		}
		$type           = is_array( $props[ $field ] ) ? ( $props[ $field ]['type'] ?? 'string' ) : 'string';
		$args[ $field ] = 'array' === $type ? array( $input ) : $input;
		foreach ( self::LIMIT_PROPS as $name ) {
			if ( isset( $props[ $name ] ) ) {
				$args[ $name ] = array(
					'search' => 8,
					'fetch'  => 1,
				)[ $purpose ] ?? (int) ( $options['limit'] ?? 40 );
				break;
			}
		}
		$domains = array_values( array_filter( array_map( 'strval', (array) ( $options['include_domains'] ?? array() ) ) ) );
		if ( 'search' === $purpose && $domains && isset( $props['include_domains'] ) ) {
			$args['include_domains'] = $domains;
		}
		if ( 'search' === $purpose && $domains && isset( $props['allowedDomains'] ) ) {
			// Apify takes hosts only, at most ten; the hits are filtered again afterwards.
			$args['allowedDomains'] = array_slice( array_values( array_unique( array_map( static fn( string $d ): string => explode( '/', (string) preg_replace( '#^https?://#', '', $d ) )[0], $domains ) ) ), 0, 10 );
		}
		return $args;
	}

	/**
	 * Search hits from a tool answer: JSON with a list, or text blocks with title, address and snippet.
	 *
	 * @param string $text Tool text.
	 * @return array<int,array{url:string,title:string,text:string,published:int}>
	 */
	public static function parse_results( string $text ): array {
		$json = json_decode( trim( $text ), true );
		if ( is_array( $json ) ) {
			$rows = Providers::parse_search( array_is_list( $json ) ? array( 'results' => $json ) : $json );
			if ( $rows ) {
				return $rows;
			}
		}
		$out = array();
		foreach ( preg_split( '/\n\s*\n/', $text ) ?: array() as $block ) {
			$url   = '';
			$title = '';
			if ( preg_match( '/^\s*(?:URL|Link)\s*:\s*(https?:\/\/\S+)/mi', $block, $m ) ) {
				$url = $m[1];
			} elseif ( preg_match( '/\[([^\]]{3,})\]\((https?:\/\/[^)\s]+)\)/', $block, $m ) ) {
				$title = $m[1];
				$url   = $m[2];
			}
			if ( '' === $url ) {
				continue;
			}
			if ( '' === $title && preg_match( '/^\s*Title\s*:\s*(.+)$/mi', $block, $m ) ) {
				$title = trim( $m[1] );
			}
			if ( '' === $title ) {
				continue;
			}
			$snippet     = preg_match( '/^\s*(?:Content|Snippet|Description)\s*:\s*(.+)$/msi', $block, $m ) ? $m[1] : '';
			$out[ $url ] = array(
				'url'       => rtrim( $url, '.,;' ),
				'title'     => mb_substr( $title, 0, 300 ),
				'text'      => mb_substr( trim( wp_strip_all_tags( $snippet ) ), 0, 1000 ),
				'published' => 0,
			);
		}
		return array_values( $out );
	}

	/**
	 * Page text from a tool answer: a text field of a JSON answer, or the plain text (after "Raw Content:" if present).
	 *
	 * @param string $text Tool text.
	 */
	public static function article_text( string $text ): string {
		$json = json_decode( trim( $text ), true );
		if ( is_array( $json ) ) {
			$row = array_is_list( $json ) ? ( $json[0] ?? array() ) : ( $json['results'][0] ?? $json['data'][0] ?? $json );
			foreach ( array( 'raw_content', 'markdown', 'text', 'content', 'body' ) as $key ) {
				if ( is_array( $row ) && is_string( $row[ $key ] ?? null ) && '' !== trim( $row[ $key ] ) ) {
					return trim( $row[ $key ] );
				}
			}
			return '';
		}
		if ( preg_match( '/Raw Content\s*:\s*(.+)$/si', $text, $m ) ) {
			return trim( $m[1] );
		}
		return trim( $text );
	}
}
