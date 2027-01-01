<?php
/**
 * Taking several pictures or a ZIP of pictures.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Import;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing reaches the media library here: the pictures are checked as a single upload is checked,
 * put into the stash of the import and matched to the places by their names. A person takes the
 * matched ones over afterwards, and the rest stays until it is taken over or dropped.
 */
final class Upload {

	/**
	 * Most pictures one import may carry, a ZIP counted by its entries.
	 */
	public const MAX_FILES = 40;

	/**
	 * Largest picture, as a studio takes it.
	 */
	public const MAX_FILE_BYTES = 20971520;

	/**
	 * Largest ZIP.
	 */
	public const MAX_ARCHIVE_BYTES = 67108864;

	/**
	 * Largest amount of pictures of one import together.
	 */
	public const MAX_TOTAL_BYTES = 104857600;

	/**
	 * The pictures an import takes, as WordPress expects them.
	 */
	public const PICTURES = array(
		'png'          => 'image/png',
		'jpg|jpeg|jpe' => 'image/jpeg',
		'webp'         => 'image/webp',
	);

	/**
	 * Takes the files of a request into a new import.
	 *
	 * @param Actor               $actor   Who imports.
	 * @param string              $group   Group of places, see Targets.
	 * @param array<mixed>        $files   Entries of the field "files", as $_FILES has them.
	 * @param array<string,mixed> $archive Entry of the field "archive", empty for none.
	 * @param string              $source  Source of all pictures, may be empty.
	 * @param string              $rights  Rights of use of all pictures, may be empty.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function take( Actor $actor, string $group, array $files, array $archive, string $source, string $rights ) {
		if ( ! Targets::exists( $group ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose whether the pictures belong to a studio or to a person.', 'autonewshost' ) ) );
		}
		$denied = NewsroomGuard::deny( $actor, Targets::capability( $group ), null );
		if ( $denied ) {
			return $denied;
		}
		$pictures = self::sent( $files );
		$zip      = self::sent_archive( $archive );
		if ( is_wp_error( $zip ) ) {
			return $zip;
		}
		if ( ! $pictures && ! $zip ) {
			return NewsroomGuard::invalid( array( __( 'No file arrived. Choose pictures or a ZIP file.', 'autonewshost' ) ) );
		}
		if ( count( $pictures ) > self::MAX_FILES ) {
			return NewsroomGuard::invalid( array( self::too_many( self::MAX_FILES ) ) );
		}
		Stash::cleanup();
		$token  = Stash::token();
		$folder = Stash::make( $token );
		if ( '' === $folder ) {
			return NewsroomGuard::invalid( array( __( 'The pictures could not be kept for the check. Ask an administrator about the temporary folder of the server.', 'autonewshost' ) ) );
		}
		$items = array();
		$fails = array();
		$total = 0;
		foreach ( $pictures as $file ) {
			if ( $total >= self::MAX_TOTAL_BYTES ) {
				$fails[] = array(
					'name'   => sanitize_file_name( $file['name'] ),
					'reason' => Zip::LARGE,
				);
				continue;
			}
			$item = self::keep( $file, $folder, $fails );
			if ( is_array( $item ) ) {
				$total  += $item['size'];
				$items[] = $item;
			}
		}
		if ( $zip ) {
			$room     = max( 0, self::MAX_FILES - count( $items ) );
			$unpacked = Zip::unpack( $zip['tmp_name'], $folder, $room, self::MAX_FILE_BYTES, max( 0, self::MAX_TOTAL_BYTES - $total ) );
			if ( is_wp_error( $unpacked ) ) {
				Stash::remove( $token );
				return $unpacked;
			}
			$fails = array_merge( $fails, $unpacked['refused'] );
			foreach ( $unpacked['files'] as $file ) {
				$ending = self::check( $file['path'], $file['name'] );
				if ( '' === $ending ) {
					wp_delete_file( $file['path'] );
					$fails[] = array(
						'name'   => $file['name'],
						'reason' => Zip::NOT_PICTURE,
					);
					continue;
				}
				$items[] = self::item( $file['name'], $file['path'], (int) $file['size'], $ending );
			}
		}
		if ( ! $items ) {
			Stash::remove( $token );
			return NewsroomGuard::invalid( array( self::refusal( $fails ) ) );
		}
		$index = array(
			'token'  => $token,
			'owner'  => $actor->user_id,
			'group'  => $group,
			'at'     => time(),
			'source' => $source,
			'rights' => $rights,
			'items'  => self::match( $items, $group ),
		);
		if ( ! Stash::save( $index ) ) {
			Stash::remove( $token );
			return NewsroomGuard::invalid( array( __( 'The pictures could not be kept for the check.', 'autonewshost' ) ) );
		}
		return self::answer( $index, $fails );
	}

	/**
	 * The pictures of a request in the shape of $_FILES, single or many.
	 *
	 * @param array<mixed> $files Entries of the field "files".
	 * @return array<int,array{name:string,tmp_name:string,size:int,error:int}>
	 */
	public static function sent( array $files ): array {
		$flat = array();
		if ( isset( $files['name'] ) && is_array( $files['name'] ) ) {
			foreach ( array_keys( $files['name'] ) as $index ) {
				$flat[] = array(
					'name'     => (string) ( $files['name'][ $index ] ?? '' ),
					'tmp_name' => (string) ( $files['tmp_name'][ $index ] ?? '' ),
					'size'     => (int) ( $files['size'][ $index ] ?? 0 ),
					'error'    => (int) ( $files['error'][ $index ] ?? UPLOAD_ERR_NO_FILE ),
				);
			}
		} elseif ( isset( $files['name'] ) ) {
			$flat[] = array(
				'name'     => (string) $files['name'],
				'tmp_name' => (string) ( $files['tmp_name'] ?? '' ),
				'size'     => (int) ( $files['size'] ?? 0 ),
				'error'    => (int) ( $files['error'] ?? UPLOAD_ERR_NO_FILE ),
			);
		}
		return array_values(
			array_filter(
				$flat,
				static fn( array $file ): bool => UPLOAD_ERR_NO_FILE !== $file['error'] && '' !== $file['name']
			)
		);
	}

	/**
	 * The archive of a request, checked by its ending and its content.
	 *
	 * @param array<string,mixed> $archive Entry of the field "archive".
	 * @return array{name:string,tmp_name:string}|\WP_Error Empty array for none.
	 */
	public static function sent_archive( array $archive ) {
		$tmp = (string) ( $archive['tmp_name'] ?? '' );
		$at  = (int) ( $archive['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_NO_FILE === $at || '' === $tmp ) {
			return array();
		}
		$name = sanitize_file_name( NewsroomGuard::text( $archive['name'] ?? '' ) );
		if ( UPLOAD_ERR_OK !== $at || ! is_file( $tmp ) ) {
			return NewsroomGuard::invalid( array( __( 'The archive did not arrive. It may be larger than this server accepts.', 'autonewshost' ) ) );
		}
		if ( ! Zip::usable() ) {
			return NewsroomGuard::invalid( array( __( 'This server cannot read ZIP archives. Upload the pictures one by one.', 'autonewshost' ) ) );
		}
		if ( filesize( $tmp ) > self::MAX_ARCHIVE_BYTES ) {
			/* translators: %d: size in megabytes. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The archive must not be larger than %d MB.', 'autonewshost' ), self::MAX_ARCHIVE_BYTES >> 20 ) ) );
		}
		$type = wp_check_filetype_and_ext( $tmp, $name, array( 'zip' => 'application/zip' ) );
		if ( 'zip' !== strtolower( (string) ( $type['ext'] ?? '' ) ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose a ZIP file.', 'autonewshost' ) ) );
		}
		return array(
			'name'     => $name,
			'tmp_name' => $tmp,
		);
	}

	/**
	 * One uploaded picture: checked by its content, then written under a name of our own.
	 *
	 * @param array{name:string,tmp_name:string,size:int,error:int} $file   Uploaded file.
	 * @param string                                                $folder Folder of the import.
	 * @param array<int,array{name:string,reason:string}>           $fails  Refused entries, by reference.
	 * @return array<string,mixed>|null
	 */
	private static function keep( array $file, string $folder, array &$fails ): ?array {
		$label = sanitize_file_name( $file['name'] );
		if ( UPLOAD_ERR_OK !== $file['error'] || ! is_file( $file['tmp_name'] ) ) {
			$fails[] = array(
				'name'   => $label,
				'reason' => Zip::LARGE,
			);
			return null;
		}
		$size = (int) filesize( $file['tmp_name'] );
		if ( $size > self::MAX_FILE_BYTES ) {
			$fails[] = array(
				'name'   => $label,
				'reason' => Zip::LARGE,
			);
			return null;
		}
		$ending = self::check( $file['tmp_name'], $label );
		if ( '' === $ending ) {
			$fails[] = array(
				'name'   => $label,
				'reason' => Zip::NOT_PICTURE,
			);
			return null;
		}
		$path = $folder . '/' . bin2hex( random_bytes( 6 ) ) . '.' . $ending;
		if ( ! copy( $file['tmp_name'], $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- from the temporary file of the upload into our own folder.
			$fails[] = array(
				'name'   => $label,
				'reason' => Zip::LARGE,
			);
			return null;
		}
		return self::item( $label, $path, $size, $ending );
	}

	/**
	 * The ending a picture is taken as, checked by its content; empty when it is none.
	 *
	 * @param string $path  File.
	 * @param string $label Name the file came with, for the ending.
	 */
	private static function check( string $path, string $label ): string {
		$name = '' === trim( $label ) ? 'bild.png' : $label;
		$type = wp_check_filetype_and_ext( $path, $name, self::PICTURES );
		if ( ! $type['type'] || ! wp_getimagesize( $path ) ) {
			return '';
		}
		$ending = strtolower( (string) ( $type['ext'] ?? '' ) );
		if ( ! in_array( $ending, array( 'png', 'jpg', 'jpeg', 'webp' ), true ) ) {
			return '';
		}
		return 'jpeg' === $ending ? 'jpg' : $ending;
	}

	/**
	 * A picture of the import.
	 *
	 * @param string $name   Name it came with.
	 * @param string $path   File in the stash.
	 * @param int    $size   Size in bytes.
	 * @param string $ending Ending it was checked as.
	 * @return array{key:string,name:string,file:string,size:int,ending:string,target:string,note:string}
	 */
	private static function item( string $name, string $path, int $size, string $ending ): array {
		return array(
			'key'    => (string) pathinfo( $path, PATHINFO_FILENAME ),
			'name'   => $name,
			'file'   => basename( $path ),
			'size'   => $size,
			'ending' => $ending,
			'target' => '',
			'note'   => '',
		);
	}

	/**
	 * Matches the pictures to the places by their names. A place is taken once; a picture that
	 * asks for a place that is taken stays unassigned.
	 *
	 * @param array<int,array<string,mixed>> $items Pictures.
	 * @param string                         $group Group of places.
	 * @return array<int,array<string,mixed>>
	 */
	public static function match( array $items, string $group ): array {
		$keys = Targets::keys( $group );
		$used = array();
		foreach ( $items as $index => $item ) {
			$items[ $index ]['note'] = (string) ( $item['note'] ?? '' );
			$target                  = Names::target( (string) $item['name'], $keys );
			if ( '' !== $target && isset( $used[ $target ] ) ) {
				$items[ $index ]['note'] = __( 'Another picture already takes this place.', 'autonewshost' );
				$target                  = '';
			}
			if ( '' !== $target ) {
				$used[ $target ] = true;
			}
			$items[ $index ]['target'] = $target;
		}
		return $items;
	}

	/**
	 * The text about too many pictures.
	 *
	 * @param int $maximum Limit.
	 */
	public static function too_many( int $maximum ): string {
		/* translators: %d: number of pictures. */
		return sprintf( __( 'Upload at most %d pictures at once. Unpack the archive and send the pictures in two goes.', 'autonewshost' ), $maximum );
	}

	/**
	 * What a person reads about refused entries.
	 *
	 * @param array<int,array{name:string,reason:string}> $fails Refused entries.
	 */
	private static function refusal( array $fails ): string {
		$reasons = array_unique( array_map( static fn( array $fail ): string => (string) $fail['reason'], $fails ) );
		$text    = array();
		foreach ( $reasons as $reason ) {
			$text[] = Zip::message( $reason, self::MAX_FILE_BYTES );
		}
		return implode( ' ', $text ) ?: __( 'None of the files is a picture in the format JPEG, PNG or WebP.', 'autonewshost' );
	}

	/**
	 * The answer to the browser: what arrived, what it is matched to, what was refused.
	 *
	 * @param array<string,mixed>                         $index Data of the import.
	 * @param array<int,array{name:string,reason:string}> $fails Refused entries.
	 * @return array<string,mixed>
	 */
	public static function answer( array $index, array $fails = array() ): array {
		$files = array();
		foreach ( (array) $index['items'] as $item ) {
			$files[] = array(
				'key'    => (string) $item['key'],
				'name'   => (string) $item['name'],
				'size'   => (int) $item['size'],
				'target' => (string) $item['target'],
				'note'   => (string) $item['note'],
			);
		}
		$errors = array();
		foreach ( $fails as $fail ) {
			$errors[] = array(
				'name'    => (string) $fail['name'],
				'reason'  => (string) $fail['reason'],
				'message' => Zip::message( (string) $fail['reason'], self::MAX_FILE_BYTES ),
			);
		}
		return array(
			'token'   => (string) $index['token'],
			'group'   => (string) $index['group'],
			'source'  => (string) $index['source'],
			'rights'  => (string) $index['rights'],
			'targets' => Targets::catalogue()[ (string) $index['group'] ]['targets'] ?? array(),
			'files'   => $files,
			'errors'  => $errors,
			'limits'  => array(
				'files'       => self::MAX_FILES,
				'file_bytes'  => self::MAX_FILE_BYTES,
				'total_bytes' => self::MAX_TOTAL_BYTES,
			),
		);
	}
}
