<?php
/**
 * Reads characters and collections of the fal account.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Publish\Image\Fal;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the existing fal connection and only free GET requests: nothing at fal is changed.
 * Every method throws a RuntimeException with a text for people when fal gives no answer.
 */
final class Library {

	public const PER_PAGE = 24;

	/**
	 * Seconds an answer is kept, so that turning pages does not ask again.
	 */
	private const CACHE = 300;

	/**
	 * Pages looked through to find one character.
	 */
	private const MAX_PAGES = 40;

	/**
	 * Creates the reader.
	 *
	 * @param Connection $connection Connection with a key.
	 * @param bool       $fresh      Ask fal even if an answer is kept.
	 */
	public function __construct( private readonly Connection $connection, private readonly bool $fresh = false ) {
	}

	/**
	 * The fal connection in use: the first one that is switched on and has a key.
	 */
	public static function connection(): ?Connection {
		foreach ( Repository::all() as $c ) {
			if ( Fal::id() === $c->driver && $c->enabled && '' !== $c->get( 'key' ) ) {
				return $c;
			}
		}
		return null;
	}

	/**
	 * One page of the characters.
	 *
	 * @param int $page Page, from 1.
	 * @return array{items:array<int,array<string,mixed>>,more:bool}
	 */
	public function characters( int $page = 1 ): array {
		return $this->page( 'characters', $page, array( self::class, 'character_data' ) );
	}

	/**
	 * One character.
	 *
	 * @param string $id Id at fal.
	 * @return array<string,mixed>|null Null if the account has no such character.
	 */
	public function character( string $id ): ?array {
		for ( $page = 1; $page <= self::MAX_PAGES; $page++ ) {
			$found = $this->characters( $page );
			foreach ( $found['items'] as $character ) {
				if ( $character['id'] === $id ) {
					return $character;
				}
			}
			if ( ! $found['more'] ) {
				break;
			}
		}
		return null;
	}

	/**
	 * Characters by their ids. Those the account no longer has are left out.
	 *
	 * @param string[] $ids Ids at fal.
	 * @return array<int,array<string,mixed>>
	 */
	public function characters_of( array $ids ): array {
		$found = array_map( fn( string $id ): ?array => $this->one( 'characters', 'character', $id ), array_values( array_unique( $ids ) ) );
		return array_map( array( self::class, 'character_data' ), array_values( array_filter( $found ) ) );
	}

	/**
	 * One collection. Always asks fal, because it decides what is shown first.
	 *
	 * @param string $id Id at fal.
	 * @return array{id:string,type:string,name:string,cover:string,count:int}|null Null if it is gone.
	 */
	public function collection( string $id ): ?array {
		$row = ( new self( $this->connection, true ) )->one( 'collections', 'collection', $id );
		return $row ? self::collection_data( $row ) : null;
	}

	/**
	 * One page of the collections. Those that fal keeps for a character are left out, because
	 * the characters have their own list.
	 *
	 * @param int $page Page, from 1.
	 * @return array{items:array<int,array<string,mixed>>,more:bool}
	 */
	public function collections( int $page = 1 ): array {
		$result          = $this->page( 'collections', $page, array( self::class, 'collection_data' ) );
		$result['items'] = array_values( array_filter( $result['items'], static fn( array $item ): bool => 'character' !== $item['type'] ) );
		return $result;
	}

	/**
	 * Pictures of a collection.
	 *
	 * @param string $collection Id at fal.
	 * @param string $cursor     Where to go on, from the answer before.
	 * @return array{items:array<int,array<string,mixed>>,cursor:string}
	 */
	public function pictures( string $collection, string $cursor = '' ): array {
		$query = array(
			'limit'         => self::PER_PAGE,
			'collection_id' => $collection,
		) + ( '' === $cursor ? array() : array( 'cursor' => $cursor ) );
		$data  = $this->get( 'assets', $query );
		$items = array();
		foreach ( self::rows( $data, 'assets' ) as $row ) {
			$url = self::text( $row, 'url' );
			if ( 'image' !== self::text( $row, 'type' ) || ! Importer::allowed( $url ) ) {
				continue;
			}
			$items[] = array(
				'id'     => self::text( $row, 'asset_id' ),
				'title'  => self::text( $row, 'title' ),
				'url'    => $url,
				'width'  => (int) ( $row['width'] ?? 0 ),
				'height' => (int) ( $row['height'] ?? 0 ),
			);
		}
		return array(
			'items'  => $items,
			'cursor' => empty( $data['has_more'] ) ? '' : self::text( $data, 'next_cursor' ),
		);
	}

	/**
	 * One object that may be gone.
	 *
	 * @param string $name Part of the address.
	 * @param string $key  Field of the answer that holds it.
	 * @param string $id   Id at fal.
	 * @return array<string,mixed>|null
	 * @throws \RuntimeException With a text for people.
	 */
	private function one( string $name, string $key, string $id ): ?array {
		try {
			$row = $this->get( 'assets/' . $name . '/' . rawurlencode( $id ), array() )[ $key ] ?? null;
		} catch ( \RuntimeException $e ) {
			if ( in_array( $e->getCode(), array( 404, 410 ), true ) ) {
				return null;
			}
			throw $e;
		}
		return is_array( $row ) ? $row : null;
	}

	/**
	 * One page of a list without a total: one more row than shown tells whether there is a next page.
	 *
	 * @param string   $name   Last part of the address and key of the answer.
	 * @param int      $page   Page, from 1.
	 * @param callable $format Turns one row into its answer.
	 * @return array{items:array<int,array<string,mixed>>,more:bool}
	 */
	private function page( string $name, int $page, callable $format ): array {
		$rows = self::rows(
			$this->get(
				'assets/' . $name,
				array(
					'limit'  => self::PER_PAGE + 1,
					'offset' => ( max( 1, $page ) - 1 ) * self::PER_PAGE,
				)
			),
			$name
		);
		return array(
			'items' => array_map( $format, array_slice( $rows, 0, self::PER_PAGE ) ),
			'more'  => count( $rows ) > self::PER_PAGE,
		);
	}

	/**
	 * What is used of a character.
	 *
	 * @param array<string,mixed> $row Row of fal.
	 * @return array{id:string,name:string,description:string,cover:string,images:string[],updated:string}
	 */
	private static function character_data( array $row ): array {
		$cover  = self::text( $row, 'cover_image_url' );
		$images = array_filter( array_merge( array( $cover ), (array) ( $row['reference_images'] ?? array() ) ), 'is_string' );
		return array(
			'id'          => self::text( $row, 'id' ),
			'name'        => self::text( $row, 'name' ),
			'description' => self::text( $row, 'description' ),
			'cover'       => Importer::allowed( $cover ) ? $cover : '',
			'images'      => array_values( array_unique( array_filter( $images, array( Importer::class, 'allowed' ) ) ) ),
			'updated'     => self::text( $row, 'updated_at' ),
		);
	}

	/**
	 * What is used of a collection.
	 *
	 * @param array<string,mixed> $row Row of fal.
	 * @return array{id:string,type:string,name:string,cover:string,count:int}
	 */
	private static function collection_data( array $row ): array {
		$cover = self::text( $row, 'cover_image_url' );
		return array(
			'id'    => self::text( $row, 'id' ),
			'type'  => self::text( $row, 'type' ),
			'name'  => self::text( $row, 'name' ),
			'cover' => Importer::allowed( $cover ) ? $cover : '',
			'count' => (int) ( $row['asset_count'] ?? 0 ),
		);
	}

	/**
	 * Rows of an answer.
	 *
	 * @param array<string,mixed> $data Answer.
	 * @param string              $key  Name of the list.
	 * @return array<int,array<string,mixed>>
	 */
	private static function rows( array $data, string $key ): array {
		return array_values( array_filter( (array) ( $data[ $key ] ?? array() ), 'is_array' ) );
	}

	/**
	 * A text field of a row.
	 *
	 * @param array<string,mixed> $row Row.
	 * @param string              $key Field.
	 */
	private static function text( array $row, string $key ): string {
		return is_scalar( $row[ $key ] ?? null ) ? (string) $row[ $key ] : '';
	}

	/**
	 * One request, answered from the cache where possible.
	 *
	 * @param string                   $path  Path after the version.
	 * @param array<string,int|string> $query Query.
	 * @return array<string,mixed>
	 * @throws \RuntimeException With a text for people; its code is the HTTP status, if there was one.
	 */
	private function get( string $path, array $query ): array {
		$url    = Fal::API . $path . ( $query ? '?' . http_build_query( $query ) : '' );
		$cache  = 'anh_fal_' . md5( $this->connection->id . wp_hash( $this->connection->get( 'key' ) ) . $url );
		$stored = $this->fresh ? false : get_transient( $cache );
		if ( is_array( $stored ) ) {
			return $stored;
		}
		try {
			$data = Fal::call( 'GET', $url, $this->connection );
		} catch ( \RuntimeException $e ) {
			$status = preg_match( '/^HTTP (\d{3})\b/', $e->getMessage(), $found ) ? (int) $found[1] : 0;
			throw new \RuntimeException( self::explain( Secrets::mask( $e->getMessage(), $this->connection ) ), $status ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.
		}
		set_transient( $cache, $data, self::CACHE );
		return $data;
	}

	/**
	 * What an error of fal means.
	 *
	 * @param string $error Masked message of the request.
	 */
	public static function explain( string $error ): string {
		if ( preg_match( '/^HTTP 403\b/', $error ) ) {
			return __( 'fal refuses access to characters and collections. Either your fal account has no "Assets" yet, or the key has too few rights: create a key with the scope "API" at fal and enter it in the connection.', 'autonewshost' );
		}
		if ( preg_match( '/^HTTP 401\b/', $error ) ) {
			return __( 'fal does not accept the key. Check it in the connection.', 'autonewshost' );
		}
		if ( preg_match( '/^HTTP 429\b/', $error ) ) {
			return __( 'fal gets too many requests at the moment. Try again in a minute.', 'autonewshost' );
		}
		/* translators: %s: error message of the service. */
		return sprintf( __( 'fal does not answer as expected (%s).', 'autonewshost' ), $error );
	}
}
