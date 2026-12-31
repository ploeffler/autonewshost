<?php
/**
 * What this server can do.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the programs. Their places come from constants (wp-config.php) or filters, never
 * from the database, so no account of the site can choose what is started.
 */
class Host {

	/**
	 * Constructor.
	 *
	 * @param Process $process Starts programs.
	 */
	public function __construct( private readonly Process $process = new Process() ) {}

	/**
	 * Path of ffmpeg, empty if there is none.
	 */
	public function ffmpeg(): string {
		return $this->program( 'ffmpeg', 'ANH_FFMPEG', 'anh_ffmpeg_path' );
	}

	/**
	 * Path of Piper, empty if there is none.
	 */
	public function piper(): string {
		return $this->program( 'piper', 'ANH_PIPER', 'anh_piper_path' );
	}

	/**
	 * Path of Python 3, empty if there is none. The render scripts of worker/ run with it.
	 */
	public function python(): string {
		return $this->program( 'python3', 'ANH_PYTHON', 'anh_python_path' );
	}

	/**
	 * Folder with the Piper voices (<name>.onnx and <name>.onnx.json).
	 */
	public function voices_dir(): string {
		$home    = (string) getenv( 'HOME' );
		$default = defined( 'ANH_PIPER_VOICES' ) ? (string) ANH_PIPER_VOICES : ( '' === $home ? '' : $home . '/.local/share/anh-render/voices' );
		/**
		 * Filters the folder of the Piper voices.
		 *
		 * @param string $folder ANH_PIPER_VOICES, or the folder of worker/install.py.
		 */
		return rtrim( (string) apply_filters( 'anh_piper_voices_dir', $default ), '/' );
	}

	/**
	 * Names of the installed voices.
	 *
	 * @return string[]
	 */
	public function voices(): array {
		$dir   = $this->voices_dir();
		$found = array();
		if ( '' !== $dir && is_dir( $dir ) ) {
			foreach ( (array) scandir( $dir ) as $file ) {
				if ( preg_match( '/^([A-Za-z0-9_-]+)\.onnx$/', (string) $file, $match ) && is_file( $dir . '/' . $file . '.json' ) ) {
					$found[] = $match[1];
				}
			}
		}
		return $found;
	}

	/**
	 * Font of the texts in a video, empty if there is none.
	 */
	public function font(): string {
		$default = '';
		foreach ( array( '/usr/share/fonts/truetype/dejavu', '/usr/share/fonts/dejavu', '/usr/share/fonts/TTF' ) as $folder ) {
			// Without the check open_basedir would warn.
			if ( @is_file( $folder . '/DejaVuSans-Bold.ttf' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				$default = $folder . '/DejaVuSans-Bold.ttf';
				break;
			}
		}
		/**
		 * Filters the font file of the texts in a video.
		 *
		 * @param string $file DejaVu Sans Bold if installed.
		 */
		$font = (string) apply_filters( 'anh_render_font', $default );
		return '' !== $font && is_file( $font ) ? $font : '';
	}

	/**
	 * What ffmpeg offers here.
	 *
	 * @return array{video:bool,mp3:bool}
	 */
	public function features(): array {
		$ffmpeg = $this->ffmpeg();
		$none   = array(
			'video' => false,
			'mp3'   => false,
		);
		if ( '' === $ffmpeg ) {
			return $none;
		}
		$key    = 'anh_ffmpeg_' . md5( $ffmpeg . '|' . (int) filemtime( $ffmpeg ) );
		$cached = get_transient( $key );
		if ( ! is_array( $cached ) ) {
			try {
				$filters  = $this->process->run( array( $ffmpeg, '-hide_banner', '-filters' ), 20 );
				$encoders = $this->process->run( array( $ffmpeg, '-hide_banner', '-encoders' ), 20 );
			} catch ( RenderException $error ) {
				return $none;
			}
			$cached = array(
				// drawtext puts the disclosure into the picture; without it there is no video.
				'video' => str_contains( $filters, ' drawtext ' ) && str_contains( $encoders, ' libx264 ' ) && str_contains( $encoders, ' aac ' ),
				'mp3'   => str_contains( $encoders, ' libmp3lame ' ),
			);
			set_transient( $key, $cached, HOUR_IN_SECONDS );
		}
		return array(
			'video' => $cached['video'] && '' !== $this->font(),
			'mp3'   => $cached['mp3'],
		);
	}

	/**
	 * Whether the temporary folder has room for an episode.
	 *
	 * @param string $dir Folder.
	 */
	public function has_space( string $dir ): bool {
		if ( ! function_exists( 'disk_free_space' ) ) {
			return true;
		}
		$free = @disk_free_space( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		/**
		 * Filters the free space in bytes needed to start an episode.
		 *
		 * @param int $bytes Default 200 MB.
		 */
		return false === $free || $free >= (int) apply_filters( 'anh_local_render_min_free', 200 * MB_IN_BYTES );
	}

	/**
	 * An executable program.
	 *
	 * @param string $name     Name.
	 * @param string $constant Constant that names the path.
	 * @param string $filter   Filter of the path.
	 */
	private function program( string $name, string $constant, string $filter ): string {
		$path = '';
		if ( defined( $constant ) ) {
			$path = (string) constant( $constant );
		} else {
			$folders = array_merge( explode( PATH_SEPARATOR, (string) getenv( 'PATH' ) ), array( '/usr/local/bin', '/usr/bin' ) );
			foreach ( array_filter( $folders ) as $folder ) {
				if ( @is_executable( $folder . '/' . $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
					$path = $folder . '/' . $name;
					break;
				}
			}
		}
		$path = (string) apply_filters( $filter, $path ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- anh_ffmpeg_path, anh_piper_path.
		return '' !== $path && @is_file( $path ) && is_executable( $path ) ? $path : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
}
