<?php
/**
 * Reads characters and collections of the fal account.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Fal\Shelf\McpShelf;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Publish\Image\Fal;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the existing fal connection and only reads, which is free: nothing at fal is changed. It asks
 * the MCP server first. Until that way has proven itself with a real account, the public API
 * stays behind it and is asked whenever MCP gives no usable answer.
 * Every method throws a RuntimeException with a text for people when fal gives no answer.
 */
final class Library {

	public const PER_PAGE = 24;

	/**
	 * Collections that fal keeps for an entry, which is listed elsewhere.
	 */
	private const ENTITIES = array( 'character', 'prop', 'environment', 'style', 'scene' );

	/**
	 * Seconds an answer is kept, so that turning pages does not ask again.
	 */
	private const CACHE = 300;

	/**
	 * Pages looked through to find one character.
	 */
	private const MAX_PAGES = 40;

	/**
	 * Marks a cursor of MCP, which the public API cannot read.
	 */
	private const MCP = 'mcp:';

	/**
	 * Way into the library over MCP, made when first needed.
	 *
	 * @var Relay|null
	 */
	private ?Relay $relay = null;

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
		return $this->read(
			'characters ' . $page,
			function () use ( $page ): array {
				$rows = $this->listed( 'list_entities', array( 'types' => array( 'character' ) ), $page );
				return array(
					'items' => array_map( array( self::class, 'entity_data' ), array_slice( $rows, 0, self::PER_PAGE ) ),
					'more'  => count( $rows ) > self::PER_PAGE,
				);
			},
			fn(): array => $this->page( 'characters', $page, array( self::class, 'character_data' ) )
		);
	}

	/**
	 * One character.
	 *
	 * @param string $id Id at fal.
	 * @return array<string,mixed>|null Null if the account has no such character.
	 */
	public function character( string $id ): ?array {
		try {
			return $this->entity( $id );
		} catch ( RelayError $e ) {
			return $this->search( $id );
		}
	}

	/**
	 * One character over the public API, which has no lookup that tells a missing one apart here.
	 *
	 * @param string $id Id at fal.
	 * @return array<string,mixed>|null
	 */
	private function search( string $id ): ?array {
		for ( $page = 1; $page <= self::MAX_PAGES; $page++ ) {
			$found = $this->page( 'characters', $page, array( self::class, 'character_data' ) );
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
		$found = array_map(
			function ( string $id ): ?array {
				try {
					return $this->entity( $id );
				} catch ( RelayError $e ) {
					$row = $this->one( 'characters', 'character', $id );
					return $row ? self::character_data( $row ) : null;
				}
			},
			array_values( array_unique( $ids ) )
		);
		return array_values( array_filter( $found ) );
	}

	/**
	 * One collection. Always asks fal, because it decides what is shown first.
	 *
	 * @param string $id Id at fal.
	 * @return array{id:string,type:string,name:string,cover:string,count:int}|null Null if it is gone.
	 */
	public function collection( string $id ): ?array {
		try {
			for ( $page = 1; $page <= self::MAX_PAGES; $page++ ) {
				$rows = $this->listed( 'list_collections', array(), $page );
				foreach ( $rows as $row ) {
					if ( self::text( $row, 'id' ) === $id ) {
						return self::listed_data( $row );
					}
				}
				if ( count( $rows ) <= self::PER_PAGE ) {
					break;
				}
			}
		} catch ( RelayError $e ) {
			unset( $e ); // The public API is asked below.
		}
		// The list of MCP may not hold every one, so only the public API says that one is gone.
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
		$result          = $this->read(
			'collections ' . $page,
			function () use ( $page ): array {
				$rows = $this->listed( 'list_collections', array(), $page );
				return array(
					'items' => array_map( array( self::class, 'listed_data' ), array_slice( $rows, 0, self::PER_PAGE ) ),
					'more'  => count( $rows ) > self::PER_PAGE,
				);
			},
			fn(): array => $this->page( 'collections', $page, array( self::class, 'collection_data' ) )
		);
		$result['items'] = array_values( array_filter( $result['items'], static fn( array $item ): bool => ! in_array( $item['type'], self::ENTITIES, true ) ) );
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
		if ( str_starts_with( $cursor, self::MCP ) ) {
			try {
				return $this->found( $collection, substr( $cursor, strlen( self::MCP ) ) );
			} catch ( RelayError $e ) {
				throw new \RuntimeException( $e->getMessage(), $e->status ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.
			}
		}
		if ( '' === $cursor ) {
			return $this->read(
				'pictures ' . $collection,
				fn(): array => $this->found( $collection, '' ),
				fn(): array => $this->assets( $collection, '' )
			);
		}
		return $this->assets( $collection, $cursor );
	}

	/**
	 * Pictures of a collection over the public API.
	 *
	 * @param string $collection Id at fal.
	 * @param string $cursor     Where to go on.
	 * @return array{items:array<int,array<string,mixed>>,cursor:string}
	 */
	private function assets( string $collection, string $cursor ): array {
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
	 * Pictures of a collection over MCP.
	 *
	 * @param string $collection Id at fal.
	 * @param string $cursor     Where to go on.
	 * @return array{items:array<int,array<string,mixed>>,cursor:string}
	 * @throws RelayError If there is no usable answer.
	 */
	private function found( string $collection, string $cursor ): array {
		$data = $this->relay()->call(
			'library_search',
			'search_assets',
			array(
				'collectionId' => $collection,
				'mediaTypes'   => array( 'image' ),
				'limit'        => self::PER_PAGE,
			) + ( '' === $cursor ? array() : array( 'cursor' => $cursor ) )
		);
		if ( ! is_array( $data['items'] ?? null ) ) {
			throw Relay::unexpected( false );
		}
		$items = array();
		foreach ( array_filter( $data['items'], 'is_array' ) as $row ) {
			$url = self::text( $row, 'url' );
			// The id of the catalogue is the one the public API uses, so that known pictures stay known.
			$id = self::text( $row, 'assetId' );
			$id = '' === $id ? self::text( $row, 'assetRecordId' ) : $id;
			if ( '' === $id || 'image' !== self::text( $row, 'type' ) || ! Importer::allowed( $url ) ) {
				continue;
			}
			$items[] = array(
				'id'     => $id,
				'title'  => self::text( $row, 'title' ),
				'url'    => $url,
				'width'  => (int) ( $row['width'] ?? 0 ),
				'height' => (int) ( $row['height'] ?? 0 ),
			);
		}
		$next = self::text( $data, 'nextCursor' );
		return array(
			'items'  => $items,
			'cursor' => '' === $next ? '' : self::MCP . $next,
		);
	}

	/**
	 * The way into the library over MCP.
	 */
	private function relay(): Relay {
		$this->relay = $this->relay ?? new Relay( $this->connection );
		return $this->relay;
	}

	/**
	 * One page of a list over MCP, with one row more than shown to tell whether there is a next page.
	 *
	 * @param string              $operation Operation.
	 * @param array<string,mixed> $fields    More fields.
	 * @param int                 $page      Page, from 1.
	 * @return array<int,array<string,mixed>>
	 * @throws RelayError If there is no usable answer.
	 */
	private function listed( string $operation, array $fields, int $page ): array {
		return Relay::rows(
			$this->relay()->call(
				'library_search',
				$operation,
				$fields + array(
					'limit'  => self::PER_PAGE + 1,
					'offset' => ( max( 1, $page ) - 1 ) * self::PER_PAGE,
				)
			)
		);
	}

	/**
	 * One character over MCP.
	 *
	 * @param string $id Id at fal.
	 * @return array<string,mixed>
	 * @throws RelayError If there is no usable answer, also if MCP does not have it.
	 */
	private function entity( string $id ): array {
		$data = $this->relay()->call( 'library_search', 'get_entity', array( 'id' => $id ) );
		$row  = is_array( $data['entity'] ?? null ) ? $data['entity'] : $data;
		if ( self::text( $row, 'id' ) !== $id || ! is_array( $row['references'] ?? null ) || 'character' !== ( $row['type'] ?? 'character' ) ) {
			throw Relay::unexpected( false );
		}
		return self::entity_data( $row );
	}

	/**
	 * Answers a reading call over MCP, else over the public API. Kept like the answers of that one.
	 *
	 * @param string   $what What is asked, for the cache.
	 * @param callable $mcp  Asks MCP.
	 * @param callable $old  Asks the public API.
	 * @return array<string,mixed>
	 */
	private function read( string $what, callable $mcp, callable $old ): array {
		$cache  = 'anh_fal_mcp_' . md5( $this->connection->id . wp_hash( $this->connection->get( 'key' ) ) . $what );
		$stored = $this->fresh ? false : get_transient( $cache );
		if ( is_array( $stored ) ) {
			return $stored;
		}
		try {
			$data = $mcp();
		} catch ( RelayError $e ) {
			return $old();
		}
		set_transient( $cache, $data, self::CACHE );
		return $data;
	}

	/**
	 * What is used of a character as MCP answers it.
	 *
	 * @param array<string,mixed> $row Row of fal.
	 * @return array{id:string,name:string,description:string,cover:string,images:string[],updated:string}
	 */
	private static function entity_data( array $row ): array {
		$images = array();
		foreach ( (array) ( $row['references'] ?? array() ) as $reference ) {
			if ( is_array( $reference ) && empty( $reference['isCover'] ) ) {
				$images[] = self::text( $reference, 'url' );
			}
		}
		return self::character_data(
			array(
				'cover_image_url'  => McpShelf::cover_of( $row ),
				'reference_images' => $images,
				'updated_at'       => self::text( $row, 'updatedAt' ),
			) + $row
		);
	}

	/**
	 * What is used of a collection as MCP answers it.
	 *
	 * @param array<string,mixed> $row Row of fal.
	 * @return array{id:string,type:string,name:string,cover:string,count:int}
	 */
	private static function listed_data( array $row ): array {
		$first = is_array( $row['previewAssets'][0] ?? null ) ? $row['previewAssets'][0] : array();
		$cover = self::text( $row, 'coverImageUrl' );
		return self::collection_data(
			array(
				'cover_image_url' => '' === $cover ? self::text( $first, 'url' ) : $cover,
				'asset_count'     => $row['assetCount'] ?? 0,
			) + $row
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
