<?php
/**
 * Where the files of the own videos are kept.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Video;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- own files that can be too large for the memory.

/**
 * A folder below the uploads that is closed to visitors, with names nobody can guess. The files
 * are not in the media library, because everything there has a public address. Only
 * Rest\Videos hands them out, after checking the rights.
 */
final class Folder {

	/**
	 * Folder below the uploads; Maintenance\Uninstall removes it.
	 */
	public const NAME = 'anh-videos';

	private const PATTERN = '/^[a-f0-9]{40}\.(?:mp4|webm|vtt)$/D';

	/**
	 * Path of the folder, without a slash at the end.
	 */
	private static function root(): string {
		return wp_upload_dir( null, false )['basedir'] . '/' . self::NAME;
	}

	/**
	 * Takes over a file under a new random name. Its content is not changed.
	 *
	 * @param string $source Uploaded file; it is gone afterwards.
	 * @param string $ending mp4 or webm.
	 * @return string Name, empty if it cannot be stored.
	 */
	public static function take( string $source, string $ending ): string {
		$name = self::name( $ending );
		if ( ! self::prepare() || ! @rename( $source, self::root() . '/' . $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return '';
		}
		self::protect( $name );
		return $name;
	}

	/**
	 * Stores a text under a new random name.
	 *
	 * @param string $content Content.
	 * @param string $ending  Ending, vtt.
	 * @return string Name, empty if it cannot be stored.
	 */
	public static function write( string $content, string $ending ): string {
		$name = self::name( $ending );
		if ( ! self::prepare() || strlen( $content ) !== file_put_contents( self::root() . '/' . $name, $content ) ) {
			return '';
		}
		self::protect( $name );
		return $name;
	}

	/**
	 * Path of a file, empty if it is not there.
	 *
	 * @param string $name Result of take() or write().
	 */
	public static function path( string $name ): string {
		$path = self::root() . '/' . $name;
		return preg_match( self::PATTERN, $name ) && is_file( $path ) ? $path : '';
	}

	/**
	 * Removes a file.
	 *
	 * @param string $name Result of take() or write().
	 */
	public static function remove( string $name ): void {
		$path = self::path( $name );
		if ( '' !== $path ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Files that were written before a point in time.
	 *
	 * @param int $before Unix time.
	 * @return string[] Names.
	 */
	public static function older_than( int $before ): array {
		$names = is_dir( self::root() ) ? (array) scandir( self::root() ) : array();
		return array_values( array_filter( $names, static fn( $name ): bool => '' !== self::path( (string) $name ) && (int) filemtime( self::path( (string) $name ) ) < $before ) );
	}

	/**
	 * A name nobody can guess.
	 *
	 * @param string $ending Ending.
	 */
	private static function name( string $ending ): string {
		return bin2hex( random_bytes( 20 ) ) . '.' . $ending;
	}

	/**
	 * Only the account of PHP reads the file, so that a separate web server cannot either.
	 *
	 * @param string $name Name.
	 */
	private static function protect( string $name ): void {
		@chmod( self::root() . '/' . $name, 0600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		touch( self::root() . '/' . $name );
	}

	/**
	 * Creates the folder and closes it to visitors.
	 */
	private static function prepare(): bool {
		$root = self::root();
		if ( ! wp_mkdir_p( $root ) ) {
			return false;
		}
		foreach ( array(
			'index.php' => "<?php\n// Silence is golden.\n",
			'.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
		) as $name => $content ) {
			if ( ! is_file( $root . '/' . $name ) && strlen( $content ) !== file_put_contents( $root . '/' . $name, $content ) ) {
				return false;
			}
		}
		return true;
	}
}
