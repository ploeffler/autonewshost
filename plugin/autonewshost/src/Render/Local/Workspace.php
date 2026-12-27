<?php
/**
 * Folders of the work in progress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- local temporary files.

/**
 * One folder per job under the temporary folder of the site, outside the media library.
 * The id is random and checked, so it can never point anywhere else.
 */
final class Workspace {

	private const MAX_AGE = DAY_IN_SECONDS;

	/**
	 * Folder that holds all jobs.
	 */
	public function root(): string {
		/**
		 * Filters the folder for work in progress. It must not be reachable from the web.
		 *
		 * @param string $folder Default: in the temporary folder, separate per site.
		 */
		return rtrim( (string) apply_filters( 'anh_local_render_dir', get_temp_dir() . 'anh-local-' . substr( md5( ABSPATH . wp_salt() ), 0, 12 ) ), '/' );
	}

	/**
	 * Creates the folder of a new job and removes old ones.
	 *
	 * @param array<string,mixed> $job job.json.
	 * @return string Id.
	 * @throws RenderException If it cannot be written.
	 */
	public function create( array $job ): string {
		$this->sweep();
		$id  = bin2hex( random_bytes( 16 ) );
		$dir = $this->root() . '/' . $id;
		if ( ! wp_mkdir_p( $dir ) || false === file_put_contents( $dir . '/job.json', (string) wp_json_encode( $job ) ) ) {
			throw new RenderException( 'The temporary folder cannot be written.' );
		}
		return $id;
	}

	/**
	 * Folder of a job, empty if there is none.
	 *
	 * @param string $id Result of create().
	 */
	public function dir( string $id ): string {
		if ( ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			return '';
		}
		$dir = $this->root() . '/' . $id;
		return is_file( $dir . '/job.json' ) ? $dir : '';
	}

	/**
	 * The job of a folder.
	 *
	 * @param string $dir Folder.
	 * @return array<string,mixed>
	 */
	public function job( string $dir ): array {
		$job = json_decode( (string) file_get_contents( $dir . '/job.json' ), true );
		return is_array( $job ) ? $job : array();
	}

	/**
	 * Removes one job.
	 *
	 * @param string $id Result of create().
	 */
	public function remove( string $id ): void {
		$dir = $this->dir( $id );
		if ( '' !== $dir ) {
			$this->delete( $dir );
		}
	}

	/**
	 * Removes the jobs of an episode.
	 *
	 * @param int $episode_id Episode.
	 */
	public function remove_episode( int $episode_id ): void {
		foreach ( $this->ids() as $id ) {
			$dir = $this->dir( $id );
			if ( '' !== $dir && (int) ( $this->job( $dir )['episode_id'] ?? 0 ) === $episode_id ) {
				$this->delete( $dir );
			}
		}
	}

	/**
	 * Removes folders that nobody has touched for a day.
	 */
	private function sweep(): void {
		foreach ( $this->ids() as $id ) {
			$dir = $this->root() . '/' . $id;
			if ( is_dir( $dir ) && time() - (int) filemtime( $dir ) > self::MAX_AGE ) {
				$this->delete( $dir );
			}
		}
	}

	/**
	 * Names of the job folders.
	 *
	 * @return string[]
	 */
	private function ids(): array {
		$root = $this->root();
		return is_dir( $root ) ? array_values( preg_grep( '/^[a-f0-9]{32}$/D', (array) scandir( $root ) ) ) : array();
	}

	/**
	 * Removes a job folder; it holds only files.
	 *
	 * @param string $dir Folder.
	 */
	private function delete( string $dir ): void {
		foreach ( (array) scandir( $dir ) as $file ) {
			if ( is_file( $dir . '/' . $file ) ) {
				unlink( $dir . '/' . $file );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
}
