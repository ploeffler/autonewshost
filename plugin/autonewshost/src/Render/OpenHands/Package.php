<?php
/**
 * The render scripts a job takes into the sandbox.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\OpenHands;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the three files of docs/worker.md (install.py, anh-render.py, anh-render.pyz)
 * from the sources under worker/, so there is no built copy that could go stale. All of
 * them go as text: Factchecker keeps the files of a queued job in an option, where binary
 * content does not survive. The archive therefore goes base64 encoded, and self::UNPACK
 * restores it in the sandbox. Its name has one dot only, as
 * Factchecker renames files with two endings.
 */
final class Package {

	/**
	 * Restores anh-render.pyz in the sandbox.
	 */
	public const UNPACK = 'base64 -d setup/anh-render-pyz.b64 > setup/anh-render.pyz';

	private const SCRIPTS = array( 'install.py', 'anh-render.py' );

	/**
	 * Constructor.
	 *
	 * @param string $dir Folder of the worker sources, empty if there is none.
	 */
	public function __construct( private readonly string $dir ) {}

	/**
	 * The sources of this installation: worker/ inside the plugin, else next to it in a
	 * checkout of the repository.
	 */
	public static function locate(): self {
		$found      = '';
		$candidates = array( ANH_DIR . 'worker' );
		$root       = dirname( ANH_DIR, 2 );
		if ( is_file( $root . '/plugin/autonewshost/autonewshost.php' ) ) {
			$candidates[] = $root . '/worker';
		}
		foreach ( $candidates as $candidate ) {
			if ( ( new self( $candidate ) )->is_complete() ) {
				$found = $candidate;
				break;
			}
		}
		/**
		 * Filters the folder with the render scripts (the worker/ folder of the repository).
		 *
		 * @param string $found Folder, empty if none was found.
		 */
		return new self( (string) apply_filters( 'anh_worker_dir', $found ) );
	}

	/**
	 * Whether all sources are there.
	 */
	public function is_complete(): bool {
		if ( '' === $this->dir ) {
			return false;
		}
		foreach ( array_merge( self::SCRIPTS, array( 'anh_render/__main__.py', 'anh_render/cli.py' ) ) as $file ) {
			if ( ! is_readable( $this->dir . '/' . $file ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Entries for setup.files of a job.
	 *
	 * @return array<int,array<string,string>>
	 * @throws RenderException If the package cannot be built.
	 */
	public function files(): array {
		if ( ! $this->is_complete() ) {
			throw new RenderException( 'The render scripts (worker/) are missing.' );
		}
		$files = array();
		foreach ( self::SCRIPTS as $name ) {
			$files[] = array(
				'name' => $name,
				'text' => (string) file_get_contents( $this->dir . '/' . $name ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source.
			);
		}
		$files[] = array(
			'name' => 'anh-render-pyz.b64',
			'text' => base64_encode( $this->archive() ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary input of the job.
		);
		return $files;
	}

	/**
	 * The Python zip application, as worker/build.py makes it.
	 *
	 * @throws RenderException If it cannot be written.
	 */
	private function archive(): string {
		$entries = array( '__main__.py' => $this->dir . '/anh_render/__main__.py' );
		foreach ( (array) glob( $this->dir . '/anh_render/*.py' ) as $path ) {
			$entries[ 'anh_render/' . basename( $path ) ] = $path;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions -- a temporary file and local sources.
		$target = tempnam( sys_get_temp_dir(), 'anh' );
		if ( false === $target || ! class_exists( \ZipArchive::class ) ) {
			throw new RenderException( 'This server cannot create ZIP files.' );
		}
		unlink( $target );
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $target, \ZipArchive::CREATE ) ) {
			throw new RenderException( 'The render package could not be built.' );
		}
		$complete = true;
		foreach ( $entries as $name => $path ) {
			$complete = $zip->addFile( $path, $name ) && $complete;
		}
		$complete = $zip->close() && $complete;
		$bytes    = $complete ? file_get_contents( $target ) : false;
		if ( is_file( $target ) ) {
			unlink( $target );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions
		if ( ! $bytes ) {
			throw new RenderException( 'The render package could not be built.' );
		}
		return $bytes;
	}
}
