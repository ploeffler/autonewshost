<?php
/**
 * Where the clips of an episode in progress are kept.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- own files.

/**
 * Clips are paid, so they must outlive the temporary folder of a server that is started anew.
 * They lie below the uploads, each episode in a folder nobody can guess, and are removed as
 * soon as the episode is finished or discarded.
 */
final class Folder {

	private const MAX_AGE = 14 * DAY_IN_SECONDS;

	/**
	 * Folder of all episodes.
	 */
	public static function root(): string {
		/**
		 * Filters the folder for the clips of an avatar service. It has to be permanent and
		 * should not be reachable from the web.
		 *
		 * @param string $folder Default: anh-clips below the uploads.
		 */
		return rtrim( (string) apply_filters( 'anh_avatar_clips_dir', wp_upload_dir( null, false )['basedir'] . '/anh-clips' ), '/' );
	}

	/**
	 * Name for the folder of an episode; nothing is created yet.
	 */
	public static function name(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Path of a folder. It is created if it is missing.
	 *
	 * @param string $name Result of name().
	 * @throws RenderException If it cannot be created.
	 */
	public static function path( string $name ): string {
		$dir = self::root() . '/' . $name;
		if ( ! self::valid( $name ) || ( ! is_dir( $dir ) && ! self::create( $dir ) ) ) {
			throw new RenderException( 'The folder of the clips cannot be created.' );
		}
		return $dir;
	}

	/**
	 * Removes the folder of an episode.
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
	 * Creates a folder and removes those nobody has written to for a long time.
	 *
	 * @param string $dir Folder.
	 */
	private static function create( string $dir ): bool {
		$root = self::root();
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! is_file( $root . '/.htaccess' ) ) {
			file_put_contents( $root . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
			file_put_contents( $root . '/index.html', '' );
		}
		foreach ( (array) scandir( $root ) as $name ) {
			if ( self::valid( (string) $name ) && time() - (int) filemtime( $root . '/' . $name ) > self::MAX_AGE ) {
				self::remove( (string) $name );
			}
		}
		return true;
	}

	/**
	 * Whether this is a name from name(), so that it never points anywhere else.
	 *
	 * @param string $name Name.
	 */
	private static function valid( string $name ): bool {
		return 1 === preg_match( '/^[a-f0-9]{32}$/D', $name );
	}
}
