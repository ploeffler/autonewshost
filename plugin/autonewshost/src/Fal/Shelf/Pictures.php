<?php
/**
 * Pictures of the media library at fal.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal\Shelf;

use Autonewshost\Fal\Importer;
use Autonewshost\Fal\RelayError;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Mirror\Vault;
use Autonewshost\Render\Avatar\Fitting;

defined( 'ABSPATH' ) || exit;

/**
 * Every picture is uploaded once per connection and used again by whoever needs it at fal. The
 * address is stored encrypted, because whoever knows it can load the picture.
 */
final class Pictures {

	/**
	 * What is known about an attachment: connection id => encrypted url, fit, file, asset
	 * and placed. `fit` is the address of a version every video model takes, if the picture itself is
	 * too large for some or of another kind.
	 */
	public const META = '_anh_fal_address';

	/**
	 * Seconds to wait for a picture when looking whether it is there.
	 */
	private const LOOK = 10;

	/**
	 * Address of a picture at fal. Uploads it if the picture or the connection is new.
	 *
	 * @param int        $attachment Attachment.
	 * @param Connection $c          Connection.
	 * @throws RelayError If the upload fails.
	 */
	public static function address( int $attachment, Connection $c ): string {
		$known = self::read( $attachment, $c );
		if ( '' === $known['url'] ) {
			$known['url'] = Shelf::provider( $c )->upload( $attachment );
			self::write( $attachment, $c, $known );
		}
		return $known['url'];
	}

	/**
	 * Address of a picture in a form every video model takes. It is the picture itself if possible.
	 *
	 * @param int        $attachment Attachment.
	 * @param Connection $c          Connection.
	 * @param bool       $check      Whether to look if a known address can still be loaded; if not,
	 *                               the picture is uploaded again.
	 * @throws RelayError If the upload fails.
	 */
	public static function fitting( int $attachment, Connection $c, bool $check = false ): string {
		$type  = Fitting::type( (string) get_attached_file( $attachment ) );
		$field = '' !== $type && get_post_mime_type( $attachment ) === $type ? 'url' : 'fit';
		$known = self::read( $attachment, $c );
		if ( '' !== $known[ $field ] && ( ! $check || self::reachable( $known[ $field ] ) ) ) {
			return $known[ $field ];
		}
		if ( '' !== $known[ $field ] ) {
			// Noted before the upload, so that a failure does not bring the dead address back. The
			// new file is another picture of the library, so it is put into the collections again.
			$known = array(
				$field   => '',
				'asset'  => '',
				'placed' => array(),
			) + $known;
			self::write( $attachment, $c, $known );
		}
		$provider        = Shelf::provider( $c );
		$known[ $field ] = 'url' === $field ? $provider->upload( $attachment ) : $provider->upload_fitting( $attachment );
		self::write( $attachment, $c, $known );
		return $known[ $field ];
	}

	/**
	 * Whether a picture can be loaded. Asks for its first byte only.
	 *
	 * @param string $url Address.
	 */
	private static function reachable( string $url ): bool {
		if ( ! Importer::allowed( $url ) ) {
			return false;
		}
		$answer = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => self::LOOK,
				'redirection'         => 0,
				'limit_response_size' => 1024,
				'headers'             => array( 'Range' => 'bytes=0-0' ),
			)
		);
		return in_array( (int) wp_remote_retrieve_response_code( $answer ), array( 200, 206 ), true );
	}

	/**
	 * Puts a picture into a collection. Does nothing if Autonewshost has put it there before.
	 *
	 * @param int        $attachment Attachment.
	 * @param Connection $c          Connection.
	 * @param string     $collection Id of the collection.
	 * @param bool       $fitting    Whether the version for videos will do, see fitting().
	 * @throws RelayError If it fails.
	 */
	public static function place( int $attachment, Connection $c, string $collection, bool $fitting = false ): void {
		$url   = $fitting ? self::fitting( $attachment, $c ) : self::address( $attachment, $c );
		$known = self::read( $attachment, $c );
		if ( in_array( $collection, $known['placed'], true ) ) {
			return;
		}
		$provider = Shelf::provider( $c );
		if ( '' === $known['asset'] ) {
			$known['asset'] = $provider->register(
				$url,
				$collection,
				static function ( string $asset ) use ( $attachment, $c, &$known ): void {
					$known['asset'] = $asset;
					self::write( $attachment, $c, $known );
				}
			);
		} else {
			$provider->add( $known['asset'], $collection );
		}
		$known['placed'][] = $collection;
		self::write( $attachment, $c, $known );
	}

	/**
	 * Forgets addresses, so that the pictures are uploaded again.
	 *
	 * @param int[]      $attachments Attachments.
	 * @param Connection $c           Connection.
	 */
	public static function forget( array $attachments, Connection $c ): void {
		foreach ( $attachments as $attachment ) {
			$known = self::read( $attachment, $c );
			self::write(
				$attachment,
				$c,
				array(
					'url'   => '',
					'fit'   => '',
					'asset' => '',
				) + $known
			);
		}
	}

	/**
	 * Hash of the file of a picture, empty if there is none fal takes.
	 *
	 * @param int $attachment Attachment.
	 */
	public static function file( int $attachment ): string {
		$file = (string) get_attached_file( $attachment );
		return in_array( get_post_mime_type( $attachment ), array( 'image/jpeg', 'image/png', 'image/webp' ), true ) && is_file( $file ) ? (string) md5_file( $file ) : '';
	}

	/**
	 * Whether a picture was taken from the library of fal, so that it is there already. One that
	 * was made by a model does not count: its template may have been the photo of a real person.
	 *
	 * @param int $attachment Attachment.
	 */
	public static function from_library( int $attachment ): bool {
		return in_array( self::origin( $attachment )['kind'] ?? '', array( 'character', 'collection' ), true );
	}

	/**
	 * Where a picture came from, as noted by the importer.
	 *
	 * @param int $attachment Attachment.
	 * @return array<string,mixed>
	 */
	private static function origin( int $attachment ): array {
		$origin = get_post_meta( $attachment, Importer::META, true );
		return is_array( $origin ) ? $origin : array();
	}

	/**
	 * What is known about a picture. One taken from the library of fal is there already.
	 *
	 * @param int        $attachment Attachment.
	 * @param Connection $c          Connection.
	 * @return array{url:string,fit:string,file:string,asset:string,placed:string[]}
	 */
	private static function read( int $attachment, Connection $c ): array {
		$all   = get_post_meta( $attachment, self::META, true );
		$known = json_decode( Vault::reveal( (string) ( is_array( $all ) ? ( $all[ $c->id ] ?? '' ) : '' ) ), true );
		$file  = self::file( $attachment );
		$empty = array(
			'url'    => '',
			'fit'    => '',
			'file'   => $file,
			'asset'  => '',
			'placed' => array(),
		);
		$known = is_array( $known ) ? $known + $empty : null;
		if ( $known && $known['file'] === $file ) {
			return $known;
		}
		$origin = self::origin( $attachment );
		$url    = (string) ( $origin['url'] ?? '' );
		// The file of a generated picture is not kept for ever, and a part cut out carries the address of the whole.
		if ( ! $known && self::from_library( $attachment ) && Importer::allowed( $url ) ) {
			return array(
				'url'    => $url,
				'asset'  => 'collection' === $origin['kind'] && '' !== (string) ( $origin['id'] ?? '' ) ? 'asset_id:' . $origin['id'] : '',
				'placed' => 'collection' === $origin['kind'] ? array( (string) ( $origin['collection'] ?? '' ) ) : array(),
			) + $empty;
		}
		return $empty;
	}

	/**
	 * Notes what is known about a picture.
	 *
	 * @param int                 $attachment Attachment.
	 * @param Connection          $c          Connection.
	 * @param array<string,mixed> $known      As from read().
	 */
	private static function write( int $attachment, Connection $c, array $known ): void {
		$all = get_post_meta( $attachment, self::META, true );
		$all = is_array( $all ) ? $all : array();

		$all[ $c->id ] = Vault::protect( (string) wp_json_encode( $known ) );
		update_post_meta( $attachment, self::META, wp_slash( $all ) );
	}
}
