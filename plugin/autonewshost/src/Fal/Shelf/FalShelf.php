<?php
/**
 * The library of a fal account.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal\Shelf;

use Autonewshost\Fal\Library;
use Autonewshost\Fal\PictureUpload;
use Autonewshost\Fal\RelayError;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Publish\Image\Fal;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Avatar\Fitting;
use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.

/**
 * Characters, collections and pictures over https://fal.ai/docs/platform-apis/v1/assets. The
 * mark is the @mention identifier of the character, because a character has no other free field.
 */
final class FalShelf implements Provider {

	private const PER_PAGE  = 100;
	private const MAX_PAGES = 20;
	private const TIMEOUT   = 30;

	/**
	 * Creates the client.
	 *
	 * @param Connection $connection Connection with a key.
	 */
	public function __construct( private readonly Connection $connection ) {
	}

	/** {@inheritDoc} */
	public function upload( int $attachment ): string {
		return PictureUpload::send( $attachment, $this->connection );
	}

	/** {@inheritDoc} */
	public function upload_fitting( int $attachment ): string {
		try {
			list( $bytes, $type ) = Fitting::content( (string) get_attached_file( $attachment ) );
			return FalDriver::store( $bytes, $type, 'image/png' === $type ? 'picture.png' : 'picture.jpg', $this->connection->get( 'key' ), null );
		} catch ( RenderException $e ) {
			$detail = (string) preg_replace( '#https?://\S+#i', '…', Secrets::mask( $e->getMessage(), $this->connection ) );
			/* translators: %s: error message of the service. */
			throw new RelayError( sprintf( __( 'The picture could not be uploaded to fal (%s). No entry was made or changed.', 'autonewshost' ), $detail ) );
		}
	}

	/** {@inheritDoc} */
	public function entry( string $id ): ?array {
		$answer = $this->one( 'assets/characters/' . rawurlencode( $id ) );
		return $answer ? self::to_entry( $answer, 'character' ) : null;
	}

	/** {@inheritDoc} */
	public function find( string $mark ): array {
		$found = $this->rows( 'characters' );
		foreach ( $found['items'] as $row ) {
			if ( 0 === strcasecmp( self::text( $row, 'character_identifier' ), $mark ) ) {
				return array(
					'entry'    => self::to_entry( array( 'character' => $row ), 'character' ),
					'complete' => true,
				);
			}
		}
		return array(
			'entry'    => null,
			'complete' => $found['complete'],
		);
	}

	/** {@inheritDoc} */
	public function find_collection( string $mark ): array {
		$found = $this->collections();
		$made  = null;
		foreach ( $found['items'] as $item ) {
			$made = str_contains( $item['description'], $mark ) ? $item : $made;
		}
		return array(
			'collection' => $made,
			'complete'   => $found['complete'],
		);
	}

	/** {@inheritDoc} */
	public function create( string $mark, string $name, string $description, array $images ): array {
		return self::to_entry(
			$this->request(
				'POST',
				'assets/characters',
				array(
					'name'             => $name,
					'identifier'       => $mark,
					'description'      => $description,
					'reference_images' => $images,
					'cover_image_url'  => $images[0] ?? null,
				),
				$mark
			),
			'character'
		);
	}

	/** {@inheritDoc} */
	public function update( string $id, array $fields ): array {
		$body = array_intersect_key( $fields, array_flip( array( 'name', 'description' ) ) );
		if ( isset( $fields['images'] ) ) {
			$body['reference_images'] = $fields['images'];
		}
		if ( isset( $fields['cover'] ) ) {
			$body['cover_image_url'] = $fields['cover'];
		}
		return self::to_entry( $this->request( 'PATCH', 'assets/characters/' . rawurlencode( $id ), $body ), 'character' );
	}

	/** {@inheritDoc} */
	public function collections(): array {
		$found = $this->rows( 'collections' );
		return array(
			'items'    => array_map( static fn( array $row ): array => self::to_collection( array( 'collection' => $row ) ), $found['items'] ),
			'complete' => $found['complete'],
		);
	}

	/** {@inheritDoc} */
	public function collection( string $id ): ?array {
		$answer = $this->one( 'assets/collections/' . rawurlencode( $id ) );
		return $answer ? self::to_collection( $answer ) : null;
	}

	/** {@inheritDoc} */
	public function create_collection( string $name, string $description, string $within = '' ): array {
		return self::to_collection(
			$this->request(
				'POST',
				'assets/collections',
				array(
					'name'        => $name,
					'description' => $description,
				) + ( '' === $within ? array() : array( 'parent_collection_id' => $within ) ),
				$description
			)
		);
	}

	/** {@inheritDoc} */
	public function describe_collection( string $id, string $description ): array {
		return self::to_collection( $this->request( 'PATCH', 'assets/collections/' . rawurlencode( $id ), array( 'description' => $description ) ) );
	}

	/** {@inheritDoc} */
	public function register( string $url, string $collection, ?callable $saved = null ): string {
		$answer = $this->request(
			'POST',
			'assets/uploads',
			array(
				'url'           => $url,
				'type'          => 'image',
				'collection_id' => $collection,
			),
			'upload'
		);
		$asset  = is_array( $answer['asset'] ?? null ) ? $answer['asset'] : array();
		$vector = self::text( $asset, 'vector_id' );
		$id     = self::text( $asset, 'asset_id' );
		if ( '' === $vector && '' === $id ) {
			throw self::unusable();
		}
		return '' === $vector ? 'asset_id:' . $id : 'vector_id:' . $vector;
	}

	/** {@inheritDoc} */
	public function add( string $picture, string $collection ): void {
		list( $field, $id ) = explode( ':', $picture, 2 ) + array( '', '' );
		$this->request( 'POST', 'assets/collections/' . rawurlencode( $collection ) . '/assets', array( $field => $id ), 'add' );
	}

	/**
	 * Something that may be gone.
	 *
	 * @param string $path Path after the version.
	 * @return array<string,mixed>|null
	 * @throws RelayError If there is no usable answer.
	 */
	private function one( string $path ): ?array {
		try {
			return $this->request( 'GET', $path );
		} catch ( RelayError $e ) {
			if ( 404 === $e->status || 410 === $e->status ) {
				return null;
			}
			throw $e;
		}
	}

	/**
	 * All rows of a list.
	 *
	 * @param string $name Last part of the address and key of the answer.
	 * @return array{items:array<int,array<string,mixed>>,complete:bool}
	 * @throws RelayError If there is no usable answer.
	 */
	private function rows( string $name ): array {
		$items = array();
		for ( $page = 0; $page < self::MAX_PAGES; $page++ ) {
			$answer = $this->request( 'GET', 'assets/' . $name . '?limit=' . self::PER_PAGE . '&offset=' . ( $page * self::PER_PAGE ) );
			if ( ! is_array( $answer[ $name ] ?? null ) ) {
				throw self::unusable();
			}
			array_push( $items, ...array_values( array_filter( $answer[ $name ], 'is_array' ) ) );
			if ( count( $answer[ $name ] ) < self::PER_PAGE ) {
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
	 * What is used of a character.
	 *
	 * @param array<string,mixed> $answer Answer.
	 * @param string              $key    Field that holds it.
	 * @return array{id:string,mark:string,name:string,description:string,cover:string,images:string[]}
	 * @throws RelayError If it is not there.
	 */
	private static function to_entry( array $answer, string $key ): array {
		$row = self::row( $answer, $key );
		return array(
			'id'          => self::text( $row, 'id' ),
			'mark'        => self::text( $row, 'character_identifier' ),
			'name'        => self::text( $row, 'name' ),
			'description' => self::text( $row, 'description' ),
			'cover'       => self::text( $row, 'cover_image_url' ),
			'images'      => array_values( array_unique( array_filter( (array) ( $row['reference_images'] ?? array() ), 'is_string' ) ) ),
		);
	}

	/**
	 * What is used of a collection.
	 *
	 * @param array<string,mixed> $answer Answer.
	 * @return array{id:string,name:string,description:string,own:bool}
	 * @throws RelayError If it is not there.
	 */
	private static function to_collection( array $answer ): array {
		$row = self::row( $answer, 'collection' );
		return array(
			'id'          => self::text( $row, 'id' ),
			'name'        => self::text( $row, 'name' ),
			'description' => self::text( $row, 'description' ),
			// A smart one fills itself, that of a character belongs to the character.
			'own'         => in_array( self::text( $row, 'type' ), array( '', 'manual' ), true ),
		);
	}

	/**
	 * The object in an answer.
	 *
	 * @param array<string,mixed> $answer Answer.
	 * @param string              $key    Field that holds it.
	 * @return array<string,mixed>
	 * @throws RelayError If it is not there.
	 */
	private static function row( array $answer, string $key ): array {
		$row = $answer[ $key ] ?? null;
		if ( ! is_array( $row ) || '' === self::text( $row, 'id' ) ) {
			throw self::unusable();
		}
		return $row;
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
	 * The error for an answer nobody understands. fal may have done what was asked.
	 */
	private static function unusable(): RelayError {
		return new RelayError( Library::explain( '–' ), 0, true );
	}

	/**
	 * One request.
	 *
	 * @param string               $method Method.
	 * @param string               $path   Path after the version.
	 * @param array<string,mixed>  $body   Body, empty for none.
	 * @param string               $repeat What makes a repeated request the same one, together with the body.
	 * @return array<string,mixed>
	 * @throws RelayError If it fails; the message repeats neither key nor address.
	 */
	private function request( string $method, string $path, array $body = array(), string $repeat = '' ): array {
		$content = $body ? (string) wp_json_encode( $body ) : '';
		$headers = array(
			'Authorization' => 'Key ' . $this->connection->get( 'key' ),
			'Accept'        => 'application/json',
		);
		if ( $body ) {
			$headers['Content-Type'] = 'application/json';
		}
		if ( '' !== $repeat ) {
			$headers['Idempotency-Key'] = 'anh-' . hash( 'sha256', $path . "\n" . $repeat . "\n" . $content );
		}
		$answer = wp_safe_remote_request(
			Fal::API . $path,
			array(
				'method'      => $method,
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'headers'     => $headers,
			) + ( $body ? array( 'body' => $content ) : array() )
		);
		$code   = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
		$data   = is_wp_error( $answer ) ? null : json_decode( wp_remote_retrieve_body( $answer ), true );
		if ( $code >= 200 && $code < 300 ) {
			if ( ! is_array( $data ) ) {
				throw self::unusable();
			}
			return $data;
		}
		$detail = is_wp_error( $answer ) ? $answer->get_error_message() : ( $data['error']['message'] ?? '' );
		$detail = Secrets::mask( is_string( $detail ) ? $detail : '', $this->connection );
		$detail = mb_substr( trim( (string) preg_replace( '#https?://\S+#i', '…', sanitize_text_field( $detail ) ) ), 0, 200 );
		$text   = ( $code ? 'HTTP ' . $code : '' ) . ( $code && '' !== $detail ? ': ' : '' ) . $detail;
		throw new RelayError( Library::explain( '' === $text ? '–' : $text ), $code, 0 === $code || 408 === $code || $code >= 500 );
	}
}
