<?php
/**
 * Where imported pictures wait until a person takes them over.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Every import lies in its own folder outside the media library, under a token that only its
 * person knows. The folder holds an index as JSON and the pictures; nothing there is served by
 * WordPress, and an import that nobody finishes is removed after two hours.
 */
final class Stash {

	public const TTL = 2 * HOUR_IN_SECONDS;

	/**
	 * The folder of all imports of this installation, not reachable over the web.
	 */
	public static function root(): string {
		return trailingslashit( get_temp_dir() . 'anh-import-' . substr( md5( ABSPATH . wp_salt() ), 0, 12 ) );
	}

	/**
	 * The folder of one import; empty for a token that cannot be ours.
	 *
	 * @param string $token Token of the import.
	 */
	public static function folder( string $token ): string {
		return preg_match( '/^[a-f0-9]{32}$/', $token ) ? self::root() . $token : '';
	}

	/**
	 * A new token.
	 */
	public static function token(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Makes the folder of an import; only we may read it.
	 *
	 * @param string $token Token of the import.
	 * @return string Folder, empty when it could not be made.
	 */
	public static function make( string $token ): string {
		$folder = self::folder( $token );
		if ( '' === $folder ) {
			return '';
		}
		if ( ! wp_mkdir_p( $folder ) ) {
			return '';
		}
		@chmod( $folder, 0700 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- a folder of our own.
		return $folder;
	}

	/**
	 * The data of an import of the logged-in person; empty when there is none.
	 *
	 * @param string $token Token.
	 * @return array<string,mixed>
	 */
	public static function read( string $token ): array {
		$folder = self::folder( $token );
		if ( '' === $folder ) {
			return array();
		}
		$file = $folder . '/index.json';
		if ( ! is_file( $file ) ) {
			return array();
		}
		$raw  = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of our own folder.
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return array();
		}
		$data['token'] = $token;
		if ( (int) ( $data['owner'] ?? 0 ) !== get_current_user_id() ) {
			return array();
		}
		if ( (int) ( $data['at'] ?? 0 ) + self::TTL < time() ) {
			self::remove( $token );
			return array();
		}
		return $data;
	}

	/**
	 * Writes the data of an import.
	 *
	 * @param array<string,mixed> $index Data of the import.
	 */
	public static function save( array $index ): bool {
		$folder = self::folder( (string) ( $index['token'] ?? '' ) );
		if ( '' === $folder ) {
			return false;
		}
		$json = (string) wp_json_encode( $index );
		return false !== file_put_contents( $folder . '/index.json', $json ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a file of our own folder.
	}

	/**
	 * Removes an import with its pictures.
	 *
	 * @param string $token Token.
	 */
	public static function remove( string $token ): void {
		$folder = self::folder( $token );
		if ( '' === $folder || ! is_dir( $folder ) ) {
			return;
		}
		foreach ( (array) glob( $folder . '/*' ) as $file ) {
			if ( is_string( $file ) && is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		@rmdir( $folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- a folder of our own.
	}

	/**
	 * The file of one picture; empty when the name does not fit the import.
	 *
	 * @param array<string,mixed> $index Data of the import.
	 * @param string              $key   Key of the picture.
	 */
	public static function path( array $index, string $key ): string {
		$folder = self::folder( (string) ( $index['token'] ?? '' ) );
		foreach ( (array) ( $index['items'] ?? array() ) as $item ) {
			if ( ! is_array( $item ) || (string) ( $item['key'] ?? '' ) !== $key ) {
				continue;
			}
			$file = (string) ( $item['file'] ?? '' );
			if ( '' === $folder || ! preg_match( '/^[a-f0-9]{12}\.(?:png|jpe?g|webp)$/', $file ) ) {
				return '';
			}
			return $folder . '/' . $file;
		}
		return '';
	}

	/**
	 * Removes the imports nobody finished. A folder that has no index yet belongs to an import
	 * that is still running, so only its own age counts for it.
	 */
	public static function cleanup(): void {
		$root = self::root();
		foreach ( (array) glob( $root . '*', GLOB_ONLYDIR ) as $folder ) {
			if ( ! is_string( $folder ) || ! is_dir( $folder ) ) {
				continue;
			}
			$at = (int) @filemtime( $folder . '/index.json' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder of our own.
			if ( $at <= 0 ) {
				$at = (int) @filemtime( $folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder of our own.
			}
			if ( $at > 0 && $at + self::TTL > time() ) {
				continue;
			}
			self::remove( basename( $folder ) );
		}
	}
}
