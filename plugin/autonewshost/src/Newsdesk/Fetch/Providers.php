<?php
/**
 * Optional paid services next to the plugin's own fetching: Yep for the news
 * search, Tavily and Apify for article text, Tavily also for link finding.
 * They are connections (see Connections): off without the user's own key,
 * and without a limit nothing runs. The plugin works without them.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Fetch;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\LimitException;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Fetch\Drivers\Apify;
use Autonewshost\Newsdesk\Fetch\Drivers\Tavily;
use Autonewshost\Newsdesk\Fetch\Drivers\Yep;
use Autonewshost\Newsdesk\Sources\Listing;

defined( 'ABSPATH' ) || exit;

/**
 * Picks the connections of a purpose in order and calls them through the gate.
 */
final class Providers {

	/**
	 * Registers the drivers.
	 */
	public static function register(): void {
		Yep::register();
		Tavily::register();
		Apify::register();
	}

	/**
	 * Connections of a purpose that may run now (active, key, limit not reached), in order.
	 *
	 * @param string $purpose search or fetch.
	 * @return Connection[]
	 */
	public static function usable( string $purpose ): array {
		return array_values( array_filter( Repository::for_purpose( $purpose ), static fn( Connection $c ): bool => null === Gate::check( $c, 0.0 ) ) );
	}

	/**
	 * Whether any connection of the purpose may run now.
	 *
	 * @param string $purpose search or fetch.
	 */
	public static function available( string $purpose ): bool {
		return (bool) self::usable( $purpose ) || ConnectorSource::available( $purpose );
	}

	/**
	 * Runs a call through the gate; null on a closed gate or any failure.
	 *
	 * @param Connection    $c        Connection.
	 * @param callable      $callback Receives the connection.
	 * @param float|null    $estimate Expected cost in USD.
	 * @param callable|null $actual   Real cost from the result.
	 * @return mixed
	 */
	private static function run( Connection $c, callable $callback, ?float $estimate, ?callable $actual = null ) {
		try {
			$result = Gate::call( $c, $callback, $estimate, $actual );
		} catch ( LimitException $e ) {
			return null; // Nothing was asked.
		} catch ( \Throwable $e ) {
			Failures::note( $c->id, $c->label, Secrets::mask( $e->getMessage(), $c ) );
			return null;
		}
		Failures::success( $c->id );
		return $result;
	}

	/**
	 * News search with the first connection that answers.
	 *
	 * @param string              $query   Search terms.
	 * @param array<string,mixed> $options language, country, include_domains, since (timestamp).
	 * @return array<int,array{url:string,title:string,text:string,published:int}>|null Empty when a service
	 *         answered without a hit, null when unavailable or failed. The reasons are in Failures.
	 */
	public static function search( string $query, array $options = array() ): ?array {
		Failures::begin();
		$domains = (array) ( $options['include_domains'] ?? array() );
		$found   = ConnectorSource::search( $query, $options );
		if ( $found ) {
			// A connector without a domain filter answers with hits from anywhere.
			$found = self::within( $found, $domains );
		}
		if ( $found ) {
			return $found;
		}
		foreach ( self::usable( 'search' ) as $c ) {
			if ( Yep::id() !== $c->driver ) {
				continue;
			}
			$data = self::run( $c, static fn( Connection $x ): array => Yep::search( $x, $query, $options ), Yep::PRICE, array( Yep::class, 'cost' ) );
			if ( is_array( $data ) ) {
				return self::within( self::parse_search( $data ), $domains );
			}
		}
		return $found;
	}

	/**
	 * One paid search with a fixed term, to see whether a connection works. It counts against the limit.
	 *
	 * @param Connection $c Connection of Yep.
	 * @throws \Throwable Reason why there was no answer; its text can contain the key.
	 */
	public static function test_search( Connection $c ): void {
		Gate::call( $c, static fn( Connection $x ): array => Yep::search( $x, 'news', array() ), Yep::PRICE, array( Yep::class, 'cost' ) );
	}

	/**
	 * Keeps the hits that lie in the asked domains, so that no foreign page is
	 * stored as a report of a source.
	 *
	 * @param array<int,array{url:string,title:string,text:string,published:int}> $rows    Hits.
	 * @param array<int,mixed>                                                    $domains Domains or address patterns; empty for any.
	 * @return array<int,array{url:string,title:string,text:string,published:int}>
	 */
	private static function within( array $rows, array $domains ): array {
		$domains = array_filter( array_map( static fn( $d ): string => trim( (string) $d ), $domains ) );
		if ( ! $domains ) {
			return $rows;
		}
		return array_values(
			array_filter(
				$rows,
				static function ( array $row ) use ( $domains ): bool {
					$host = Url::host( $row['url'] );
					foreach ( $domains as $pattern ) {
						$domain = (string) preg_replace( '#^(https?://)?(\*\.)?(www\.)?#i', '', $pattern );
						// A domain, optionally with a path: the host has to match it, whatever the address contains.
						if ( preg_match( '#^([a-z0-9-]+(?:\.[a-z0-9-]+)+)(/.*)?$#i', $domain, $m ) ) {
							$want = strtolower( $m[1] );
							if ( ( $host === $want || str_ends_with( $host, '.' . $want ) ) && Listing::matches( $row['url'], $m[2] ?? '' ) ) {
								return true;
							}
						} elseif ( Listing::matches( $row['url'], $pattern ) ) {
							return true;
						}
					}
					return false;
				}
			)
		);
	}

	/**
	 * Article text of an address; tries the connections in their order.
	 *
	 * @param string $url Address (robots.txt must have been checked).
	 * @return string|null Text, null when unavailable or empty.
	 */
	public static function extract( string $url ): ?string {
		$found = self::extract_with_origin( $url );
		return $found ? $found['text'] : null;
	}

	/**
	 * Article text of an address and where it came from: first the connectors (checked against robots.txt
	 * and the paywall stage), then the direct connections as the replacement.
	 *
	 * @param string $url Address (robots.txt must have been checked).
	 * @return array{text:string,origin:string}|null
	 */
	public static function extract_with_origin( string $url ): ?array {
		$text = ConnectorSource::extract( $url );
		if ( null !== $text ) {
			return array(
				'text'   => $text,
				'origin' => ConnectorSource::ORIGIN,
			);
		}
		$text = self::extract_direct( $url );
		return null === $text ? null : array(
			'text'   => $text,
			'origin' => 'linked_article',
		);
	}

	/**
	 * Article text from the direct connections (Tavily, Apify), in their order.
	 *
	 * @param string $url Address.
	 */
	private static function extract_direct( string $url ): ?string {
		foreach ( self::usable( 'fetch' ) as $c ) {
			if ( Tavily::id() === $c->driver ) {
				$text = self::run( $c, static fn( Connection $x ): ?string => Tavily::extract( $x, $url ), Tavily::PRICE );
			} elseif ( Apify::id() === $c->driver ) {
				$text = self::run( $c, static fn( Connection $x ): ?string => Apify::extract( $x, $url ), Apify::cap( $c ) );
			} else {
				continue;
			}
			if ( is_string( $text ) && '' !== $text ) {
				return $text;
			}
		}
		return null;
	}

	/**
	 * Article addresses of a site: first from a connector, then from the direct connection as the replacement.
	 *
	 * @param string $url   Front page.
	 * @param int    $limit Most addresses.
	 * @return string[]|null
	 */
	public static function map( string $url, int $limit = 40 ): ?array {
		$urls = ConnectorSource::map( $url, $limit );
		if ( $urls ) {
			return $urls;
		}
		foreach ( self::usable( 'fetch' ) as $c ) {
			if ( Tavily::id() !== $c->driver ) {
				continue;
			}
			$urls = self::run( $c, static fn( Connection $x ): array => Tavily::map( $x, $url, $limit ), Tavily::PRICE );
			if ( is_array( $urls ) ) {
				return $urls;
			}
		}
		return null;
	}

	/**
	 * Search results in a tolerant reading: a list under results, data, items or web,
	 * each with an address, a title and a short text or a date.
	 *
	 * @param array<string,mixed> $data Decoded answer.
	 * @return array<int,array{url:string,title:string,text:string,published:int}>
	 */
	public static function parse_search( array $data ): array {
		$list = array();
		foreach ( array( 'results', 'data', 'items', 'web' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				$list = isset( $data[ $key ]['results'] ) && is_array( $data[ $key ]['results'] ) ? $data[ $key ]['results'] : $data[ $key ];
				break;
			}
		}
		$out = array();
		foreach ( $list as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			// Yep puts the values of a hit under "fields".
			$row   = is_array( $row['fields'] ?? null ) ? $row['fields'] : $row;
			$url   = (string) ( $row['url'] ?? $row['link'] ?? '' );
			$title = trim( wp_strip_all_tags( (string) ( $row['title'] ?? '' ) ) );
			if ( ! preg_match( '#^https?://#i', $url ) || '' === $title ) {
				continue;
			}
			$date        = $row['publish_time'] ?? $row['published_date'] ?? $row['published'] ?? $row['date'] ?? $row['published_at'] ?? '';
			$out[ $url ] = array(
				'url'       => $url,
				'title'     => mb_substr( $title, 0, 300 ),
				'text'      => mb_substr( trim( wp_strip_all_tags( (string) ( $row['description'] ?? $row['snippet'] ?? $row['summary'] ?? $row['content'] ?? '' ) ) ), 0, 1000 ),
				'published' => is_numeric( $date ) ? (int) $date : (int) strtotime( (string) $date ),
			);
		}
		return array_values( $out );
	}
}
