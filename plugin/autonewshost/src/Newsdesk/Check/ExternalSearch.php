<?php
/**
 * News search outside the own stock for the counter research: the search of Yep and the article
 * text of Tavily, only through the existing connections and their gates.
 *
 * A hit becomes a candidate only when the plugin has fetched the whole text itself. robots.txt,
 * paywalls and consent pages are never bypassed. Nothing is stored here: whether a candidate
 * belongs to the story decides CounterResearch. The daily limit per story, the price caps per
 * newsroom and over all, and the off switch after repeated failures come from Budget: an
 * exhausted limit returns its code without a request and without counting anything.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Check;

use Autonewshost\Newsdesk\Connectors\Budget;
use Autonewshost\Newsdesk\Fetch\Drivers\Tavily;
use Autonewshost\Newsdesk\Fetch\Drivers\Yep;
use Autonewshost\Newsdesk\Fetch\Failures;
use Autonewshost\Newsdesk\Fetch\FullText;
use Autonewshost\Newsdesk\Fetch\Providers;
use Autonewshost\Newsdesk\Fetch\Robots;
use Autonewshost\Newsdesk\Fetch\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Search outside the own stock, limited.
 *
 * The services are replaceable for tests, so no request leaves the machine: "search" receives
 * (query, options) and returns the hits of Providers::search() or null, "fetch" receives (url)
 * and returns the article text or null, "robots" receives (url) and returns whether the page may
 * be fetched. With an injected "search" or "fetch" the availability check of the connections is
 * skipped.
 */
final class ExternalSearch {

	/**
	 * Origin of a stored external text: fetched by the plugin, not from a portal source.
	 */
	public const ORIGIN = 'external_search';

	/**
	 * Stance of a quote Anchor::evidence() verified in a stored find. The counter research sets
	 * no stance itself: the check reads all texts and finds contradictions, too.
	 */
	public const STANCE = 'stuetzt';

	/**
	 * A text shorter than this is a snippet, not an article.
	 */
	public const MIN_CHARS = 400;

	public const MAX_CHARS = 24000;

	/**
	 * Article texts fetched per story at most.
	 */
	public const MAX_RESULTS = 3;

	public const FOUND       = 'found';
	public const NONE        = 'none';
	public const UNAVAILABLE = 'unavailable';
	public const FAILED      = 'error';

	/**
	 * Replacement services for tests; null uses the real drivers.
	 *
	 * @var array<string,callable>|null
	 */
	private static ?array $services = null;

	/**
	 * Sets replacement services (tests).
	 *
	 * @param array<string,callable>|null $services Keys search, fetch and robots, or null for the drivers.
	 */
	public static function set_services( ?array $services ): void {
		self::$services = $services;
	}

	/**
	 * Drops the replacement services.
	 */
	public static function reset_services(): void {
		self::$services = null;
	}

	/**
	 * One search and the article texts of its usable hits.
	 *
	 * The status is "found" or "none" after a search, "unavailable" without a usable connection
	 * and the code of Budget::evidence_block() ("article", one of the limit codes of a Budget::BLOCK_*,
	 * "errors") when the search must not run; "block" names that code. Only "found", "none" and
	 * "error" mean a request was made.
	 *
	 * @param int                 $key     Story (event) id, the key of the daily limit.
	 * @param string              $query   Search terms.
	 * @param array<string,mixed> $options language, country, include_domains, since (timestamp), newsroom
	 *                                     (id whose daily cap counts), limit (texts fetched), skip
	 *                                     (callable( url, title, published ): reason or "").
	 * @return array{status:string,searched:bool,query:string,block:string,hits:int,fetches:int,cost:float,candidates:array<int,array{url:string,title:string,text:string,published:int}>,protocol:array<int,array<string,mixed>>,failure:string}
	 */
	public static function find( int $key, string $query, array $options = array() ): array {
		$query = trim( $query );
		if ( '' === $query ) {
			return self::result( self::NONE, '' );
		}
		$newsroom = (int) ( $options['newsroom'] ?? 0 );
		$block    = Budget::evidence_block( $key, $newsroom );
		if ( '' !== $block ) {
			return self::result( $block, $query, $block );
		}
		if ( ! self::available() ) {
			return self::result( self::UNAVAILABLE, $query );
		}
		$limit    = min( self::MAX_RESULTS, max( 0, (int) ( $options['limit'] ?? self::MAX_RESULTS ) ) );
		$estimate = self::search_cost() + $limit * Tavily::PRICE;
		if ( ! Budget::reserve_evidence( $key, $estimate, $newsroom ) ) {
			$named = Budget::evidence_block( $key, $newsroom, $estimate );
			// Without a named limit nothing is left but the general reason of records stored before it.
			$named = '' === $named ? 'limit' : $named;
			return self::result( $named, $query, $named );
		}
		$services       = self::services();
		$services_given = self::$services ?? array();
		$skip           = $options['skip'] ?? null;
		$allow          = Budget::evidence_domains();
		$asked          = Budget::normalize_domains( array_map( 'strval', (array) ( $options['include_domains'] ?? array() ) ) );
		$query_op       = $options;
		unset( $query_op['limit'], $query_op['skip'], $query_op['newsroom'] );
		try {
			$hits = ( $services['search'] )( mb_substr( $query, 0, 300 ), $query_op );
		} catch ( \Throwable $e ) {
			$hits = null;
		}
		if ( ! is_array( $hits ) ) {
			$failure = isset( $services_given['search'] ) ? '' : Failures::current();
			// No service could be asked at all, e.g. a tool the server does not offer: that is no failed search.
			if ( ! isset( $services_given['search'] ) && ! self::available() ) {
				Budget::commit_evidence( $key, $estimate, 0.0, $newsroom );
				$result            = self::result( self::UNAVAILABLE, $query );
				$result['failure'] = $failure;
				return $result;
			}
			Budget::record_evidence_error( $failure );
			Budget::commit_evidence( $key, $estimate, self::search_cost(), $newsroom );
			$result             = self::result( self::FAILED, $query );
			$result['failure']  = $failure;
			$result['searched'] = true;
			$result['cost']     = self::search_cost();
			return $result;
		}
		Budget::record_evidence_success();
		$result         = self::result( self::NONE, $query );
		$result['hits'] = count( $hits );
		foreach ( array_values( $hits ) as $hit ) {
			$url       = is_array( $hit ) ? (string) ( $hit['url'] ?? '' ) : '';
			$title     = is_array( $hit ) ? trim( (string) ( $hit['title'] ?? '' ) ) : '';
			$published = is_array( $hit ) ? (int) ( $hit['published'] ?? 0 ) : 0;
			$reason    = '';
			if ( ! preg_match( '#^https?://#i', $url ) || ! Url::allowed( $url ) ) {
				$reason = 'address';
			} elseif ( ( $allow && ! self::host_allowed( $url, $allow ) ) || ( $asked && ! self::host_allowed( $url, $asked ) ) ) {
				$reason = 'domain';
			} elseif ( $skip ) {
				$reason = (string) $skip( $url, $title, $published );
			}
			if ( '' !== $reason ) {
				$result['protocol'][] = self::step( $url, $title, $reason );
				continue;
			}
			if ( $result['fetches'] >= $limit ) {
				$result['protocol'][] = self::step( $url, $title, 'not_fetched' );
				continue;
			}
			try {
				$robots = (bool) ( $services['robots'] )( $url );
			} catch ( \Throwable $e ) {
				$robots = false;
			}
			if ( ! $robots ) {
				$result['protocol'][] = self::step( $url, $title, 'robots' );
				continue;
			}
			++$result['fetches'];
			try {
				$text = ( $services['fetch'] )( $url );
			} catch ( \Throwable $e ) {
				Budget::record_evidence_error();
				$result['protocol'][] = self::step( $url, $title, 'fetch_error' );
				continue;
			}
			$text = is_string( $text ) ? mb_substr( trim( $text ), 0, self::MAX_CHARS ) : '';
			if ( '' === $text ) {
				$result['protocol'][] = self::step( $url, $title, 'no_text' );
				continue;
			}
			if ( mb_strlen( $text ) < self::MIN_CHARS ) {
				$result['protocol'][] = self::step( $url, $title, 'short' );
				continue;
			}
			$barrier = FullText::barrier( array(), $text );
			if ( null !== $barrier ) {
				$result['protocol'][] = self::step( $url, $title, $barrier );
				continue;
			}
			$result['candidates'][] = array(
				'url'       => $url,
				'title'     => $title,
				'text'      => $text,
				'published' => $published,
			);
		}
		$result['cost'] = self::search_cost() + $result['fetches'] * Tavily::PRICE;
		Budget::commit_evidence( $key, $estimate, $result['cost'], $newsroom );
		$result['status']   = $result['candidates'] ? self::FOUND : self::NONE;
		$result['searched'] = true;
		return $result;
	}

	/**
	 * Whether the drivers may run: the real connections need a search and a text connection,
	 * with injected services the test decides.
	 */
	public static function available(): bool {
		$services = self::$services ?? array();
		if ( ! isset( $services['search'] ) && ! Providers::available( 'search' ) ) {
			return false;
		}
		return isset( $services['fetch'] ) || Providers::available( 'fetch' );
	}

	/**
	 * Whether a host lies on an allowlist: exact host or a subdomain of an entry.
	 * An entry with "*" matches like a wildcard ("*.example.org" matches
	 * "news.example.org", not "example.org").
	 *
	 * @param string   $url     Address.
	 * @param string[] $domains Normalized hosts (see Budget::normalize_domains()).
	 */
	public static function host_allowed( string $url, array $domains ): bool {
		$host = Url::host( $url );
		if ( '' === $host ) {
			return false;
		}
		foreach ( $domains as $domain ) {
			$domain = (string) $domain;
			if ( str_contains( $domain, '*' ) ) {
				$pattern = '#^' . str_replace( '\*', '.*', preg_quote( $domain, '#' ) ) . '$#';
				if ( preg_match( $pattern, $host ) ) {
					return true;
				}
				continue;
			}
			if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Cost of one search with Yep: its default when the answer carries no api_cost.
	 */
	public static function search_cost(): float {
		return Yep::cost( array() );
	}

	/**
	 * The real services, completed with the replacement ones.
	 *
	 * @return array<string,callable>
	 */
	private static function services(): array {
		$defaults = array(
			'search' => static fn( string $query, array $options ): ?array => Providers::search( $query, $options ),
			'fetch'  => static fn( string $url ): ?string => Providers::extract( $url ),
			'robots' => static fn( string $url ): bool => Robots::url_allowed( $url ),
		);
		return array_merge( $defaults, self::$services ?? array() );
	}

	/**
	 * One line of the protocol.
	 *
	 * @param string $url    Address.
	 * @param string $title  Headline.
	 * @param string $result Outcome: address, domain, a reason of "skip", not_fetched, robots, fetch_error, no_text, short, paywall, consent_or_login.
	 * @return array{url:string,title:string,result:string}
	 */
	private static function step( string $url, string $title, string $result ): array {
		return array(
			'url'    => $url,
			'title'  => $title,
			'result' => $result,
		);
	}

	/**
	 * Empty result with a status and the query.
	 *
	 * @param string $status Status code.
	 * @param string $query  Search terms.
	 * @param string $block  Code of Budget::evidence_block(), "" when the search may run.
	 * @return array{status:string,searched:bool,query:string,block:string,hits:int,fetches:int,cost:float,candidates:array<int,array<string,mixed>>,protocol:array<int,array<string,mixed>>,failure:string}
	 */
	private static function result( string $status, string $query, string $block = '' ): array {
		return array(
			'status'     => $status,
			'searched'   => false,
			'query'      => $query,
			'block'      => $block,
			'hits'       => 0,
			'fetches'    => 0,
			'cost'       => 0.0,
			'candidates' => array(),
			'protocol'   => array(),
			'failure'    => '',
		);
	}
}
