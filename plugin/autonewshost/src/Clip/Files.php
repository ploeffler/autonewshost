<?php
/**
 * Where finished clips are kept.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Clip;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- own files.

/**
 * A clip is paid and nobody may see it before its release, so it lies outside the media library,
 * in a folder below the uploads nobody can guess and the web server does not serve. Unlike the
 * folders of the avatar service (Render\Avatar\Folder) it stays until the record goes.
 */
final class Files {

	public const VIDEO     = 'clip.mp4';
	public const SUBTITLES = 'clip.vtt';

	/**
	 * Folder of all clips.
	 */
	public static function root(): string {
		/**
		 * Filters the folder of the finished clips. It has to be permanent and must not be
		 * reachable from the web.
		 *
		 * @param string $folder Default: anh-meldungsclips below the uploads.
		 */
		return rtrim( (string) apply_filters( 'anh_meldung_clips_dir', wp_upload_dir( null, false )['basedir'] . '/anh-meldungsclips' ), '/' );
	}

	/**
	 * Name for a new folder.
	 */
	public static function name(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Path of a folder, created if it is missing.
	 *
	 * @param string $name Result of name().
	 * @throws RenderException If it cannot be created.
	 */
	public static function path( string $name ): string {
		$root = self::root();
		$dir  = $root . '/' . $name;
		if ( ! self::valid( $name ) || ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) ) {
			throw new RenderException( 'The folder of the clip cannot be created.' );
		}
		if ( ! is_file( $root . '/.htaccess' ) ) {
			file_put_contents( $root . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
			file_put_contents( $root . '/index.html', '' );
		}
		return $dir;
	}

	/**
	 * A file of a clip, empty if it is not there.
	 *
	 * @param string $name Folder.
	 * @param string $file VIDEO or SUBTITLES.
	 */
	public static function file( string $name, string $file ): string {
		$path = self::root() . '/' . $name . '/' . $file;
		return self::valid( $name ) && is_file( $path ) ? $path : '';
	}

	/**
	 * Removes a folder with its files.
	 *
	 * @param string $name Result of name().
	 */
	public static function remove( string $name ): void {
		$dir = self::root() . '/' . $name;
		if ( ! self::valid( $name ) || ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) scandir( $dir ) as $file ) {
			if ( is_file( $dir . '/' . $file ) ) {
				wp_delete_file( $dir . '/' . $file );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	/**
	 * Whether this is a name from name().
	 *
	 * @param string $name Name.
	 */
	private static function valid( string $name ): bool {
		return 1 === preg_match( '/^[a-f0-9]{32}$/D', $name );
	}
}
