<?php
/**
 * The render scripts of worker/ on this server.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Avatar\Voiceover;
use Autonewshost\Render\Core\OwnVideos;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Studio\RenderData;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- local temporary files.

/**
 * Where PHP may start programs and the render scripts are installed, a job runs through them,
 * as it does in the sandbox: `python3 worker/anh-render.py job.json --out .`. Then the episode
 * comes with the figures of the worker, chapters and its own subtitles. The scripts build the
 * AI disclosure themselves and refuse a job without it, so the label of the picture is not a
 * question of this route. Without the scripts, or where programs may not be started, the
 * renderer of this server goes on as before.
 */
final class Scripts {

	private const SCRIPT = 'anh-render.py';

	/** Files that have to be there before the scripts can run. */
	private const SOURCES = array( 'install.py', 'anh_render/__main__.py', 'anh_render/cli.py' );

	/**
	 * Constructor.
	 *
	 * @param Process $process Starts programs.
	 * @param Host    $host    Programs.
	 * @param string  $dir     Folder of the scripts, empty if there is none.
	 */
	public function __construct(
		private readonly Process $process = new Process(),
		private readonly Host $host = new Host(),
		private readonly string $dir = ''
	) {}

	/**
	 * The scripts of this installation: worker/ inside the plugin, else next to it in a
	 * checkout of the repository. The same folder as the one of the sandbox.
	 *
	 * @param Process|null $process Starts programs.
	 * @param Host|null    $host    Programs.
	 */
	public static function locate( ?Process $process = null, ?Host $host = null ): self {
		$process ??= new Process();
		$host    ??= new Host( $process );
		if ( ! defined( 'ANH_DIR' ) ) {
			return new self( $process, $host );
		}
		$found      = '';
		$candidates = array( ANH_DIR . 'worker' );
		$root       = dirname( ANH_DIR, 2 );
		if ( is_file( $root . '/plugin/autonewshost/autonewshost.php' ) ) {
			$candidates[] = $root . '/worker';
		}
		foreach ( $candidates as $candidate ) {
			if ( ( new self( $process, $host, $candidate ) )->is_complete() ) {
				$found = $candidate;
				break;
			}
		}
		/**
		 * Filters the folder with the render scripts (the worker/ folder of the repository).
		 *
		 * @param string $found Folder, empty if none was found.
		 */
		return new self( $process, $host, (string) apply_filters( 'anh_worker_dir', $found ) );
	}

	/**
	 * Whether all sources of the scripts are there.
	 */
	public function is_complete(): bool {
		if ( '' === $this->dir ) {
			return false;
		}
		foreach ( array_merge( array( self::SCRIPT ), self::SOURCES ) as $file ) {
			if ( ! is_readable( $this->dir . '/' . $file ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Folder of the scripts.
	 */
	public function dir(): string {
		return $this->dir;
	}

	/**
	 * Whether this server can run the scripts.
	 *
	 * @return string Why not, empty if it can.
	 */
	public function usable(): string {
		if ( ! $this->is_complete() ) {
			return 'The render scripts (folder worker/) are not installed.';
		}
		if ( ! $this->process->allowed() ) {
			return 'This server does not allow to start programs.';
		}
		if ( '' === $this->host->python() ) {
			return 'Python 3 is not installed.';
		}
		return $this->host->voices() ? '' : 'No Piper voice is installed.';
	}

	/**
	 * Renders the job in its folder; the result lies next to job.json afterwards.
	 *
	 * @param string              $dir     Folder of the job.
	 * @param array<string,mixed> $job     job.json.
	 * @param int                 $timeout Seconds for the scripts.
	 * @return array{file:string,videos:array<int,array<string,mixed>>} Media file and what result.json says about the own videos.
	 * @throws RenderException If the scripts cannot run or make no media.
	 */
	public function render( string $dir, array $job, int $timeout ): array {
		$reason = $this->usable();
		if ( '' !== $reason ) {
			throw new RenderException( $reason ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain reason, not output.
		}
		// The media of the studio and the own videos travel next to job.json, as in the sandbox.
		list( $data, $files ) = RenderData::bundle( $job );
		list( $data, $files ) = $this->own_videos( $data, $files, (int) ( $job['show_id'] ?? 0 ) );
		// The moderation's own pictures go next to job.json as "presenter.png", or their figures are missing.
		list( $data, $files ) = Looks::attach( $data, $files );
		$sounds               = array_filter( array_map( static fn( array $segment ): string => (string) ( $segment['audio'] ?? '' ), (array) ( $data['segments'] ?? array() ) ) );
		list( $data, $files ) = Voiceover::attach( $data, $files, $sounds );
		Looks::note( (int) ( $data['episode_id'] ?? 0 ), Looks::hidden( $data ) );
		if ( false === file_put_contents( $dir . '/job.json', (string) wp_json_encode( $data ) ) ) {
			throw new RenderException( 'The temporary folder cannot be written.' );
		}
		foreach ( $files as $file ) {
			$this->put( (string) $file['path'], $dir . '/' . (string) $file['name'] );
		}
		$command = array( $this->host->python(), '-B', $this->dir . '/' . self::SCRIPT, 'job.json', '--out', '.' );
		$voices  = $this->host->voices_dir();
		if ( '' !== $voices ) {
			array_push( $command, '--voices', $voices );
		}
		$this->process->run( $command, $timeout, $dir );
		$result = json_decode( (string) file_get_contents( $dir . '/result.json' ), true );
		if ( ! is_array( $result ) ) {
			throw new RenderException( 'The render scripts wrote no result.' );
		}
		$file = '';
		foreach ( array( 'media.mp4', 'media.mp3' ) as $name ) {
			if ( is_file( $dir . '/' . $name ) ) {
				$file = $name;
				break;
			}
		}
		if ( '' === $file ) {
			throw new RenderException( 'The render scripts made no media file.' );
		}
		return array(
			'file'   => $file,
			'videos' => is_array( $result['videos'] ?? null ) ? $result['videos'] : array(),
		);
	}

	/**
	 * The own videos of the script next to job.json; the scripts cut them themselves.
	 *
	 * @param array<string,mixed>                       $job     job.json.
	 * @param array<int,array{name:string,path:string}> $files   Files that go with it so far.
	 * @param int                                       $show_id Show.
	 * @return array{0:array<string,mixed>,1:array<int,array{name:string,path:string}>} Both.
	 * @throws RenderException If a file is gone.
	 */
	private function own_videos( array $job, array $files, int $show_id ): array {
		$sent = array();
		foreach ( (array) ( $job['segments'] ?? array() ) as $number => $segment ) {
			if ( empty( $segment['video'] ) || ! is_array( $segment['video'] ) ) {
				continue;
			}
			$video = $segment['video'];
			$file  = OwnVideos::file( $video, $show_id );
			$path  = (string) $file['path'];
			if ( ! isset( $sent[ $path ] ) ) {
				$sent[ $path ] = 'own-video-' . ( count( $sent ) + 1 ) . '.' . strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
				$files[]       = array(
					'name' => $sent[ $path ],
					'path' => $path,
				);
			}
			$job['segments'][ $number ]['video'] = array(
				'file'  => $sent[ $path ],
				'title' => mb_substr( (string) ( $video['title'] ?? '' ), 0, 300 ),
				'label' => mb_substr( (string) ( $video['label'] ?? '' ), 0, 500 ),
			) + array_intersect_key( $video, array_flip( array( 'start', 'end', 'sound', 'volume', 'fit', 'cues' ) ) );
		}
		return array( $job, $files );
	}

	/**
	 * Puts a copy of a file next to job.json. A copy, not a link: the renderer of this server
	 * writes into the same folder when the scripts leave the job to it.
	 *
	 * @param string $path   Source.
	 * @param string $target Place next to job.json.
	 * @throws RenderException If it cannot be put there.
	 */
	private function put( string $path, string $target ): void {
		if ( is_file( $target ) ) {
			return;
		}
		if ( ! copy( $path, $target ) ) {
			throw new RenderException( 'A file next to the job cannot be copied.' );
		}
	}
}
