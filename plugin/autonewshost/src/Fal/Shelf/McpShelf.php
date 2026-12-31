<?php
/**
 * The library of a fal account over MCP.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal\Shelf;

use Autonewshost\Fal\Relay;
use Autonewshost\Fal\RelayError;
use Autonewshost\Newsdesk\Connections\Connection;

defined( 'ABSPATH' ) || exit;

/**
 * Characters, collections and pictures over the MCP server of fal. The mark is the handle of the
 * character, which is the same as its @mention identifier.
 *
 * Until this way has proven itself with a real account, the public API stays behind it:
 *
 * - It reads whatever MCP cannot read, and nothing counts as missing before both have not found
 *   it. So nothing is ever made a second time because one way does not see it.
 * - Files are uploaded through the storage of fal, because the upload over MCP cannot ask for a
 *   file without an end date.
 * - A write takes the old way only if it never left over MCP: the server did not let us in, or
 *   its tool is not as expected. Once sent, it is never repeated on the other way.
 */
final class McpShelf implements Provider {

	private const ROWS  = 100;
	private const PAGES = 20;

	/**
	 * Way into the library.
	 *
	 * @var Relay
	 */
	private Relay $relay;

	/**
	 * The way used before.
	 *
	 * @var FalShelf
	 */
	private FalShelf $old;

	/**
	 * Creates the client.
	 *
	 * @param Connection $connection Connection with a key.
	 */
	public function __construct( Connection $connection ) {
		$this->relay = new Relay( $connection );
		$this->old   = new FalShelf( $connection );
	}

	/** {@inheritDoc} */
	public function upload( int $attachment ): string {
		return $this->old->upload( $attachment );
	}

	/** {@inheritDoc} */
	public function upload_fitting( int $attachment ): string {
		return $this->old->upload_fitting( $attachment );
	}

	/** {@inheritDoc} */
	public function entry( string $id ): ?array {
		try {
			return self::to_entry( $this->relay->call( 'library_search', 'get_entity', array( 'id' => $id ) ) );
		} catch ( RelayError | \UnexpectedValueException $e ) {
			return $this->old->entry( $id );
		}
	}

	/** {@inheritDoc} */
	public function find( string $mark ): array {
		try {
			for ( $page = 0; $page < self::PAGES; $page++ ) {
				$rows = Relay::rows(
					$this->relay->call(
						'library_search',
						'list_entities',
						array(
							'types'  => array( 'character' ),
							'limit'  => self::ROWS,
							'offset' => $page * self::ROWS,
						)
					)
				);
				foreach ( $rows as $row ) {
					if ( 0 === strcasecmp( self::mark_of( $row ), $mark ) ) {
						return array(
							'entry'    => self::to_entry( $row ),
							'complete' => true,
						);
					}
				}
				if ( count( $rows ) < self::ROWS ) {
					break;
				}
			}
		} catch ( RelayError | \UnexpectedValueException $e ) {
			return $this->old->find( $mark );
		}
		return $this->old->find( $mark );
	}

	/** {@inheritDoc} */
	public function create( string $mark, string $name, string $description, array $images ): array {
		return self::written(
			fn() => $this->old->create( $mark, $name, $description, $images ),
			fn() => self::to_entry(
				$this->relay->call(
					'library_create',
					'create_entity',
					array(
						'type'            => 'character',
						'name'            => $name,
						'handle'          => $mark,
						'description'     => $description,
						'referenceImages' => $images,
					) + ( $images ? array( 'coverImageUrl' => $images[0] ) : array() )
				)
			)
		);
	}

	/** {@inheritDoc} */
	public function update( string $id, array $fields ): array {
		$body = array( 'id' => $id ) + array_intersect_key( $fields, array_flip( array( 'name', 'description' ) ) );
		if ( isset( $fields['images'] ) ) {
			$body['referenceImages'] = $fields['images'];
		}
		if ( isset( $fields['cover'] ) ) {
			$body['coverImageUrl'] = $fields['cover'];
		}
		return self::written(
			fn() => $this->old->update( $id, $fields ),
			fn() => self::to_entry( $this->relay->call( 'library_update', 'update_entity', $body ) )
		);
	}

	/** {@inheritDoc} */
	public function collections(): array {
		try {
			return $this->listed();
		} catch ( RelayError | \UnexpectedValueException $e ) {
			return $this->old->collections();
		}
	}

	/** {@inheritDoc} */
	public function collection( string $id ): ?array {
		try {
			foreach ( $this->listed()['items'] as $item ) {
				if ( $item['id'] === $id ) {
					return $item;
				}
			}
		} catch ( RelayError | \UnexpectedValueException $e ) {
			return $this->old->collection( $id );
		}
		// MCP reads no single collection, and its list may not hold every one.
		return $this->old->collection( $id );
	}

	/** {@inheritDoc} */
	public function find_collection( string $mark ): array {
		try {
			$found = $this->listed();
			foreach ( $found['items'] as $item ) {
				if ( str_contains( $item['description'], $mark ) ) {
					return array(
						'collection' => $item,
						'complete'   => true,
					);
				}
			}
		} catch ( RelayError | \UnexpectedValueException $e ) {
			return $this->old->find_collection( $mark );
		}
		return $this->old->find_collection( $mark );
	}

	/** {@inheritDoc} */
	public function create_collection( string $name, string $description, string $within = '' ): array {
		return self::written(
			fn() => $this->old->create_collection( $name, $description, $within ),
			fn() => self::to_collection(
				$this->relay->call(
					'library_create',
					'create_collection',
					array(
						'name'        => $name,
						'description' => $description,
					) + ( '' === $within ? array() : array( 'parentCollectionId' => $within ) )
				)
			)
		);
	}

	/** {@inheritDoc} */
	public function describe_collection( string $id, string $description ): array {
		return self::written(
			fn() => $this->old->describe_collection( $id, $description ),
			fn() => self::to_collection(
				$this->relay->call(
					'library_update',
					'update_collection',
					array(
						'id'          => $id,
						'description' => $description,
					)
				)
			)
		);
	}

	/** {@inheritDoc} */
	public function register( string $url, string $collection, ?callable $saved = null ): string {
		try {
			$answer = $this->relay->call(
				'library_create',
				'save_asset',
				array(
					'url'  => $url,
					'type' => 'image',
				)
			);
		} catch ( RelayError $e ) {
			if ( $e->unsent ) {
				return $this->old->register( $url, $collection );
			}
			throw $e;
		}
		$asset = is_array( $answer['asset'] ?? null ) ? $answer['asset'] : $answer;
		$id    = self::text( $asset, 'assetRecordId' );
		if ( '' === $id ) {
			throw Relay::unexpected( true );
		}
		if ( $saved ) {
			$saved( 'record:' . $id );
		}
		$this->add( 'record:' . $id, $collection );
		return 'record:' . $id;
	}

	/** {@inheritDoc} */
	public function add( string $picture, string $collection ): void {
		list( $field, $id ) = explode( ':', $picture, 2 ) + array( '', '' );
		if ( 'record' !== $field ) {
			// Noted by the public API, whose ids MCP does not take.
			$this->old->add( $picture, $collection );
			return;
		}
		$this->relay->call(
			'library_create',
			'set_collection_asset',
			array(
				'collectionId'  => $collection,
				'assetRecordId' => $id,
				'included'      => true,
			)
		);
	}

	/**
	 * All collections as MCP lists them.
	 *
	 * @return array{items:array<int,array{id:string,name:string,description:string,own:bool}>,complete:bool}
	 * @throws RelayError If there is no usable answer.
	 */
	private function listed(): array {
		$items = array();
		for ( $page = 0; $page < self::PAGES; $page++ ) {
			$rows = Relay::rows(
				$this->relay->call(
					'library_search',
					'list_collections',
					array(
						'limit'  => self::ROWS,
						'offset' => $page * self::ROWS,
					)
				)
			);
			foreach ( $rows as $row ) {
				$items[] = self::to_collection( $row );
			}
			if ( count( $rows ) < self::ROWS ) {
				return array(
					'items'    => $items,
					'complete' => true,
				);
			}
		}
		return array(
			'items'    => $items,
			'complete' => false,
		);
	}

	/**
	 * Carries a write out. If its answer cannot be read, fal may have done it.
	 *
	 * @param callable $old   The old way, for a request that never left.
	 * @param callable $write Sends over MCP and reads.
	 * @return array<string,mixed>
	 * @throws RelayError If it fails.
	 */
	private static function written( callable $old, callable $write ): array {
		try {
			return $write();
		} catch ( RelayError $e ) {
			if ( $e->unsent ) {
				return $old();
			}
			throw $e;
		} catch ( \UnexpectedValueException $e ) {
			throw Relay::unexpected( true );
		}
	}

	/**
	 * What is used of a character. Its pictures must be there, else a change here could remove
	 * those that others have added at fal.
	 *
	 * @param array<int|string,mixed> $answer Answer or row.
	 * @return array{id:string,mark:string,name:string,description:string,cover:string,images:string[]}
	 * @throws \UnexpectedValueException If it is no character in a known form.
	 */
	private static function to_entry( array $answer ): array {
		$row = is_array( $answer['entity'] ?? null ) ? $answer['entity'] : $answer;
		if ( '' === self::text( $row, 'id' ) || ! is_array( $row['references'] ?? null ) || 'character' !== ( $row['type'] ?? 'character' ) ) {
			throw new \UnexpectedValueException( 'character' );
		}
		$images = array();
		foreach ( $row['references'] as $reference ) {
			if ( is_array( $reference ) && empty( $reference['isCover'] ) && '' !== self::text( $reference, 'url' ) ) {
				$images[] = self::text( $reference, 'url' );
			}
		}
		$images = array_values( array_unique( $images ) );
		$cover  = self::cover_of( $row );
		return array(
			'id'          => self::text( $row, 'id' ),
			'mark'        => self::mark_of( $row ),
			'name'        => self::text( $row, 'name' ),
			'description' => self::text( $row, 'description' ),
			'cover'       => '' === $cover ? (string) ( $images[0] ?? '' ) : $cover,
			'images'      => $images,
		);
	}

	/**
	 * The cover of a character. Over MCP fal names it in the metadata and as the thumbnail, the
	 * public API as a field of its own.
	 *
	 * @param array<string,mixed> $row Row.
	 */
	public static function cover_of( array $row ): string {
		foreach ( array( $row, $row['metadata'] ?? null ) as $from ) {
			$url = is_array( $from ) ? $from['coverImageUrl'] ?? null : null;
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}
		return is_string( $row['thumbnailUrl'] ?? null ) ? $row['thumbnailUrl'] : '';
	}

	/**
	 * The handle of a character.
	 *
	 * @param array<string,mixed> $row Row.
	 */
	private static function mark_of( array $row ): string {
		return ltrim( self::text( $row, 'handle' ), '@' );
	}

	/**
	 * What is used of a collection. The description must be there, because marks are looked for in it.
	 *
	 * @param array<int|string,mixed> $answer Answer or row.
	 * @return array{id:string,name:string,description:string,own:bool}
	 * @throws \UnexpectedValueException If it is no collection in a known form.
	 */
	private static function to_collection( array $answer ): array {
		$row = is_array( $answer['collection'] ?? null ) ? $answer['collection'] : $answer;
		if ( '' === self::text( $row, 'id' ) || ! array_key_exists( 'description', $row ) ) {
			throw new \UnexpectedValueException( 'collection' );
		}
		return array(
			'id'          => self::text( $row, 'id' ),
			'name'        => self::text( $row, 'name' ),
			'description' => self::text( $row, 'description' ),
			// A smart one fills itself, that of a character belongs to the character.
			'own'         => in_array( self::text( $row, 'type' ), array( '', 'manual' ), true ),
		);
	}

	/**
	 * A text field of a row.
	 *
	 * @param array<int|string,mixed> $row Row.
	 * @param string                  $key Field.
	 */
	private static function text( array $row, string $key ): string {
		return is_scalar( $row[ $key ] ?? null ) ? (string) $row[ $key ] : '';
	}
}
