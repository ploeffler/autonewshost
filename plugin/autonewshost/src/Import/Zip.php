<?php
/**
 * Reading a ZIP of pictures without trusting anything in it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Import;

use Autonewshost\Admin\NewsroomGuard;

defined( 'ABSPATH' ) || exit;

/**
 * No name of an entry becomes a path: every picture is written under a name of our own into the
 * folder of the import. Absolute names, names that climb out of the folder and folders are
 * refused, archives inside the archive and encrypted entries too. Only pictures up to the limits
 * are read, and the reading stops once the whole archive has given its share.
 */
final class Zip {

	/**
	 * Endings that make an entry an archive rather than a picture.
	 */
	private const ARCHIVES = array( 'zip', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'xz', 'lz', 'lzma', 'zst', 'cab', 'iso', 'jar', 'war', 'apk', 'docx', 'xlsx', 'pptx', 'epub', 'odt' );

	/**
	 * Endings of the pictures an import takes.
	 */
	private const PICTURES = array( 'png', 'jpg', 'jpeg', 'jpe', 'webp' );

	/**
	 * Most entries an archive may hold, entries of folders and of other systems included.
	 */
	public const MAX_ENTRIES = 200;

	/**
	 * Wire names of the reasons an entry is not taken, for answers and the interface.
	 */
	public const PATH        = 'path';
	public const ARCHIVE     = 'archive';
	public const SIZE        = 'size';
	public const LARGE       = 'large';
	public const ENCRYPTED   = 'encrypted';
	public const TOO_MANY    = 'too_many';
	public const NOT_PICTURE = 'not_picture';

	/**
	 * Whether this server can read ZIP archives.
	 */
	public static function usable(): bool {
		return class_exists( \ZipArchive::class );
	}

	/**
	 * Why an entry of an archive is not taken, empty when it is.
	 *
	 * @param string $name Name of the entry as the archive states it.
	 */
	public static function refusal( string $name ): string {
		if ( '' === trim( $name ) || str_contains( $name, "\0" ) ) {
			return self::PATH;
		}
		// Windows and macOS write both kinds of separators; nothing of them is used.
		$flat = str_replace( '\\', '/', $name );
		if ( str_starts_with( $flat, '/' ) || preg_match( '#^[a-z]:#i', $flat ) ) {
			return self::PATH;
		}
		foreach ( explode( '/', $flat ) as $part ) {
			if ( '..' === $part ) {
				return self::PATH;
			}
		}
		$ending = strtolower( (string) pathinfo( $flat, PATHINFO_EXTENSION ) );
		if ( in_array( $ending, self::ARCHIVES, true ) ) {
			return self::ARCHIVE;
		}
		return in_array( $ending, self::PICTURES, true ) ? '' : self::NOT_PICTURE;
	}

	/**
	 * Whether an entry is noise every archive carries, such as the folder of macOS.
	 *
	 * @param string $name Name of the entry.
	 */
	public static function noise( string $name ): bool {
		$flat = trim( str_replace( '\\', '/', $name ) );
		if ( str_ends_with( $flat, '/' ) ) {
			return true;
		}
		$base = Names::base( $flat );
		return '' === $base || '.' === $base[0] || str_starts_with( $flat, '__MACOSX/' ) || str_contains( $flat, '/__MACOSX/' );
	}

	/**
	 * Writes the pictures of an archive into a folder, each under a name of our own.
	 *
	 * @param string $archive        File of the archive.
	 * @param string $folder         Folder that takes the pictures.
	 * @param int    $max_entries    Most entries an archive may have.
	 * @param int    $max_file_bytes Largest picture.
	 * @param int    $max_total      Largest amount of pictures in one archive.
	 * @return array{files:array<int,array{name:string,path:string,size:int}>,refused:array<int,array{name:string,reason:string}>}|\WP_Error
	 */
	public static function unpack( string $archive, string $folder, int $max_pictures, int $max_file_bytes, int $max_total ) {
		if ( ! self::usable() ) {
			return NewsroomGuard::invalid( array( __( 'This server cannot read ZIP archives. Upload the pictures one by one.', 'autonewshost' ) ) );
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $archive, \ZipArchive::RDONLY ) ) {
			return NewsroomGuard::invalid( array( __( 'The archive could not be read. Is it a complete ZIP file?', 'autonewshost' ) ) );
		}
		$count    = (int) $zip->numFiles; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- a property of the ZipArchive.
		$many     = $count > self::MAX_ENTRIES;
		$pictures = 0;
		for ( $index = 0; ! $many && $index < $count; $index++ ) {
			$name = (string) ( $zip->getNameIndex( $index ) ?: '' );
			if ( ! self::noise( $name ) && '' === self::refusal( $name ) ) {
				++$pictures;
			}
		}
		if ( $many || $pictures > $max_pictures ) {
			$zip->close();
			return NewsroomGuard::invalid( array( self::message( self::TOO_MANY, $many ? self::MAX_ENTRIES : $max_pictures ) ) );
		}
		$files   = array();
		$refused = array();
		$total   = 0;
		for ( $index = 0; $index < $count; $index++ ) {
			$stat = $zip->statIndex( $index );
			$name = is_array( $stat ) ? (string) ( $stat['name'] ?? '' ) : '';
			if ( self::noise( $name ) ) {
				continue;
			}
			$reason = self::refusal( $name );
			if ( '' !== $reason ) {
				$refused[] = array(
					'name'   => Names::base( $name ),
					'reason' => $reason,
				);
				continue;
			}
			if ( (int) ( $stat['size'] ?? 0 ) > $max_file_bytes || $total + (int) ( $stat['size'] ?? 0 ) > $max_total ) {
				$refused[] = array(
					'name'   => Names::base( $name ),
					'reason' => self::SIZE,
				);
				continue;
			}
			// The size in the archive may lie, so the rest of the total limit goes with the read.
			$room   = max( 0, $max_total - $total );
			$stored = self::write( $zip, $name, $folder, min( $max_file_bytes, $room ) );
			if ( is_wp_error( $stored ) ) {
				$refused[] = array(
					'name'   => Names::base( $name ),
					'reason' => (string) $stored->get_error_code(),
				);
				continue;
			}
			if ( $total + $stored['size'] > $max_total ) {
				wp_delete_file( $stored['path'] );
				$refused[] = array(
					'name'   => Names::base( $name ),
					'reason' => self::SIZE,
				);
				continue;
			}
			$total  += $stored['size'];
			$files[] = $stored;
		}
		$zip->close();
		return array(
			'files'   => $files,
			'refused' => $refused,
		);
	}

	/**
	 * One entry, read in parts so that a lie about its size cannot fill the disk.
	 *
	 * @param \ZipArchive $zip           Open archive.
	 * @param string      $name          Name of the entry.
	 * @param string      $folder        Folder that takes the picture.
	 * @param int         $max_file_bytes Most bytes this entry may take, the rest of the total limit included.
	 * @return array{name:string,path:string,size:int}|\WP_Error Error code is the reason.
	 */
	private static function write( \ZipArchive $zip, string $name, string $folder, int $max_file_bytes ) {
		$stream = $zip->getStream( $name );
		if ( ! $stream ) {
			// Without the key an encrypted entry gives no stream.
			return new \WP_Error( self::ENCRYPTED );
		}
		$ending = strtolower( (string) pathinfo( Names::base( $name ), PATHINFO_EXTENSION ) );
		$path   = trailingslashit( $folder ) . bin2hex( random_bytes( 6 ) ) . '.' . $ending;
		$handle = fopen( $path, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- a file of our own folder.
		if ( ! $handle ) {
			fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a file of our own folder.
			return new \WP_Error( self::SIZE );
		}
		$size = 0;
		while ( ! feof( $stream ) ) {
			$part = (string) fread( $stream, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- a file of our own folder.
			if ( '' === $part ) {
				break;
			}
			$size += strlen( $part );
			if ( $size > $max_file_bytes ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a file of our own folder.
				fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a file of our own folder.
				wp_delete_file( $path );
				return new \WP_Error( self::SIZE );
			}
			fwrite( $handle, $part ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- a file of our own folder.
		}
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a file of our own folder.
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a file of our own folder.
		return array(
			'name' => Names::base( $name ),
			'path' => $path,
			'size' => $size,
		);
	}

	/**
	 * What a person reads about a refused entry.
	 *
	 * @param string $reason  One of the constants of this class.
	 * @param int    $maximum Limit that was exceeded, 0 for none.
	 */
	public static function message( string $reason, int $maximum = 0 ): string {
		switch ( $reason ) {
			case self::PATH:
				return __( 'An entry of the archive leads out of its folder. It is not taken.', 'autonewshost' );
			case self::ARCHIVE:
				return __( 'The archive contains an archive. Archives inside archives are not taken.', 'autonewshost' );
			case self::SIZE:
				/* translators: %d: size in megabytes. */
				return sprintf( __( 'A picture in the archive is larger than %d MB or the archive holds more than allowed. It is not taken.', 'autonewshost' ), $maximum >> 20 );
			case self::LARGE:
				/* translators: %d: size in megabytes. */
				return sprintf( __( 'A file did not arrive completely or is larger than %d MB. It is not taken.', 'autonewshost' ), $maximum >> 20 );
			case self::ENCRYPTED:
				return __( 'An entry of the archive is encrypted or damaged. It is not taken.', 'autonewshost' );
			case self::TOO_MANY:
				/* translators: %d: number of entries. */
				return sprintf( __( 'The archive holds more than %d entries. Unpack it and upload the pictures themselves.', 'autonewshost' ), $maximum );
			default:
				return __( 'An entry of the archive is not a picture in the format JPEG, PNG or WebP. It is not taken.', 'autonewshost' );
		}
	}
}
