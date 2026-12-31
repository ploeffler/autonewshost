<?php
/**
 * Yep: news search.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Fetch\Drivers;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Driver;
use Autonewshost\Newsdesk\Connections\Quota;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\StatusStore;

defined( 'ABSPATH' ) || exit;

/**
 * Yep has no free account endpoint; the balance of the last real answer is shown as "last known",
 * and the state is that of the last real search.
 */
final class Yep implements Driver {

	public const URL = 'https://platform.yep.com/api/v1/search';

	/**
	 * Price in USD of one completed search in the mode "balanced" ($1 per 1,000); a failed one is free.
	 */
	public const PRICE = 0.001;

	/**
	 * Fields every hit is asked to return. Yep returns none of them without being asked.
	 */
	public const SELECT = array( 'url', 'title', 'description', 'publish_time' );

	public const MAX_QUERY   = 512;
	public const MAX_DOMAINS = 50;

	/**
	 * Adds the driver to the connection registry.
	 */
	public static function register(): void {
		add_filter(
			'anh_nd_connection_drivers',
			static function ( $drivers ) {
				$drivers[ self::id() ] = self::class;
				return $drivers;
			}
		);
	}

	/** {@inheritDoc} */
	public static function id(): string {
		return 'yep';
	}

	/** {@inheritDoc} */
	public static function type(): string {
		return 'search';
	}

	/** {@inheritDoc} */
	public static function label(): string {
		return 'Yep';
	}

	/** {@inheritDoc} */
	public static function fields(): array {
		return array(
			'key' => array( __( 'API key', 'autonewshost' ), 'password', '' ),
		);
	}

	/** {@inheritDoc} */
	public static function paid(): bool {
		return true;
	}

	/**
	 * Yep documents nothing that says something about a key except the paid search.
	 */
	public static function has_check(): bool {
		return false;
	}

	/** {@inheritDoc} */
	public static function external_service(): array {
		return array(
			'name'        => 'Yep (https://platform.yep.com)',
			'purpose'     => __( 'News search for sources.', 'autonewshost' ),
			'data'        => __( 'Search terms of the source, its language, its time window and allowed domains. With counter research also headline words, names and numbers of a story.', 'autonewshost' ) . ' ' . __( 'The test search sends only the word "news".', 'autonewshost' ),
			'terms_url'   => 'https://platform.yep.com/terms-of-service',
			'privacy_url' => 'https://platform.yep.com/privacy-policy',
		);
	}

	/** {@inheritDoc} */
	public static function legacy(): ?Connection {
		$key = (string) get_option( 'anh_nd_yep_key', '' );
		if ( '' === $key ) {
			return null;
		}
		return new Connection( 'yep-1', 'yep', 'Yep', true, array( 'search' ), array( 'key' => $key ), max( 0, (int) get_option( 'anh_nd_yep_per_day', 50 ) ), null, 0 );
	}

	/** {@inheritDoc} */
	public function status( Connection $c ): Status {
		if ( '' === $c->get( 'key' ) ) {
			return new Status( Status::NOT_CONFIGURED, null, false, null, null, null, null, null, null, time() );
		}
		$balance = StatusStore::meta( $c->id )['balance'] ?? null;
		return new Status(
			Status::UNCHECKED,
			null,
			null,
			/* translators: %s: amount. */
			is_numeric( $balance ) ? sprintf( __( 'Balance %s USD (last known)', 'autonewshost' ), number_format_i18n( (float) $balance, 3 ) ) : null,
			null,
			new Quota( Quota::UNKNOWN, null, null, 'usd', 'own' ),
			null,
			null,
			null,
			time()
		);
	}

	/**
	 * News search.
	 *
	 * @param Connection          $c       Connection.
	 * @param string              $query   Search terms.
	 * @param array<string,mixed> $options language, include_domains, since (timestamp). The country is
	 *                                     left out: Yep knows it only as a filter, which would drop every
	 *                                     page without a location.
	 * @return array<string,mixed> Decoded answer.
	 * @throws \RuntimeException When Yep gives no answer.
	 */
	public static function search( Connection $c, string $query, array $options ): array {
		try {
			$data = Http::json( 'POST', self::URL, $c->get( 'key' ), self::body( $query, $options ) );
		} catch ( \RuntimeException $e ) {
			throw new \RuntimeException( self::reason( $e->getMessage() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, masked and escaped on output.
		}
		// The balance is no longer documented: an answer without one removes the old amount.
		$left = $data['balance']['after'] ?? null;
		if ( is_numeric( $left ) || isset( StatusStore::meta( $c->id )['balance'] ) ) {
			StatusStore::record_meta( $c->id, array( 'balance' => is_numeric( $left ) ? (float) $left : null ) );
		}
		return $data;
	}

	/**
	 * Request body. Yep rejects every field it does not document.
	 *
	 * @param string              $query   Search terms.
	 * @param array<string,mixed> $options As for search().
	 * @return array<string,mixed>
	 */
	public static function body( string $query, array $options ): array {
		$body = array(
			'query'  => mb_substr( $query, 0, self::MAX_QUERY ),
			'filter' => '@publish_time >= "' . gmdate( 'Y-m-d', (int) ( $options['since'] ?? time() - 3 * DAY_IN_SECONDS ) ) . '"',
			'select' => self::SELECT,
		);
		// Two lower case letters or nothing: "de-AT" becomes "de".
		if ( preg_match( '/^([a-z]{2})(?:[-_]|$)/', strtolower( trim( (string) ( $options['language'] ?? '' ) ) ), $m ) ) {
			$body['lang'] = $m[1];
		}
		$domains = array();
		foreach ( (array) ( $options['include_domains'] ?? array() ) as $domain ) {
			$domain = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://#i', '', trim( (string) $domain ) );
			if ( '' !== $domain ) {
				$domains[ $domain ] = $domain;
			}
		}
		if ( $domains ) {
			$body['include_domains'] = array_slice( array_values( $domains ), 0, self::MAX_DOMAINS );
		}
		return $body;
	}

	/**
	 * Cost of an answer in USD (from "api_cost"), PRICE when absent.
	 *
	 * @param array<string,mixed> $data Decoded answer.
	 */
	public static function cost( array $data ): float {
		return is_numeric( $data['api_cost']['cost'] ?? null ) ? (float) $data['api_cost']['cost'] : self::PRICE;
	}

	/**
	 * What a failed request means, for the answers an administrator can do something about.
	 *
	 * @param string $message Message of Http::json().
	 */
	private static function reason( string $message ): string {
		preg_match( '/^HTTP (\d{3})\b/', $message, $m );
		switch ( $m[1] ?? '' ) {
			case '400':
				/* translators: %s: rejected fields and hints of Yep. */
				return sprintf( __( 'Yep refused the request (HTTP 400): %s', 'autonewshost' ), trim( substr( $message, 9 ), ': ' ) );
			case '401':
				return __( 'Yep rejected the key (HTTP 401).', 'autonewshost' );
			case '402':
				return __( 'The credit at Yep is too low (HTTP 402).', 'autonewshost' );
			case '429':
				return __( 'Too many requests to Yep (HTTP 429). Try again later.', 'autonewshost' );
		}
		return $message;
	}
}
