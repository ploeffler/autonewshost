<?php
/**
 * Notes FFmpeg calls instead of running them.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Local\Process;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- own temporary files.

/**
 * Stands where Process runs ffmpeg. Each call is noted with the files it reads, as they are
 * at that moment: the next call may overwrite a text or a picture with the same name. All
 * files lie in the working folder of the call; the sandbox gets the same names.
 */
final class Recorder extends Process {

	/**
	 * Name of the font in the calls. The sandbox brings its own.
	 */
	private const FONT = 'font.ttf';

	/**
	 * Calls in order.
	 *
	 * @var array<int,array{args:string[],files:array<string,string>,texts:array<string,string>}>
	 */
	private array $steps = array();

	/**
	 * Local files by their name in the sandbox.
	 *
	 * @var array<string,string>
	 */
	private array $assets = array();

	/**
	 * Names that an earlier call writes.
	 *
	 * @var array<string,true>
	 */
	private array $made = array();

	public function allowed(): bool {
		return true;
	}

	/**
	 * Notes a call. It returns nothing, so only calls whose output nobody reads may come here.
	 *
	 * @param string[] $command Program and arguments.
	 * @param int      $timeout Seconds, not used.
	 * @param string   $cwd     Working folder with the files.
	 * @param string   $input   Not used.
	 * @throws RenderException If a file is missing.
	 */
	public function run( array $command, int $timeout, string $cwd = '', string $input = '' ): string {
		$dir  = rtrim( $cwd, '/' ) . '/';
		$args = array_map( static fn( string $arg ): string => str_replace( $dir, '', $arg ), array_slice( $command, 1 ) );
		$read = array();
		foreach ( $args as $i => $arg ) {
			if ( '-i' === $arg && 'lavfi' !== ( $args[ $i - 1 ] ?? '' ) ) {
				$read[] = preg_replace( '/^file:/', '', (string) ( $args[ $i + 1 ] ?? '' ) );
			} elseif ( preg_match_all( '/(?:textfile|fontfile)=([A-Za-z0-9._-]+)/', $arg, $found ) ) {
				array_push( $read, ...$found[1] );
			}
		}
		$step = array(
			'args'  => $args,
			'files' => array(),
			'texts' => array(),
		);
		foreach ( array_unique( $read ) as $name ) {
			if ( isset( $this->made[ $name ] ) ) {
				continue;
			}
			if ( self::FONT === $name ) {
				$step['files'][ $name ] = '';
				continue;
			}
			if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $name ) || ! is_file( $dir . $name ) ) {
				throw new RenderException( 'A file for the sandbox is missing.' );
			}
			if ( str_ends_with( $name, '.txt' ) ) {
				$step['texts'][ $name ] = (string) file_get_contents( $dir . $name );
				continue;
			}
			$ending = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			$asset  = 'a-' . md5_file( $dir . $name ) . ( preg_match( '/^[a-z0-9]{1,5}$/D', $ending ) ? '.' . $ending : '' );
			// A copy of its own, as the call after this one may overwrite the file.
			if ( ! isset( $this->assets[ $asset ] ) ) {
				$this->assets[ $asset ] = $this->copy( $dir . $name );
			}
			$step['files'][ $name ] = $asset;
		}
		$last = (string) end( $args );
		if ( '-' !== $last ) {
			$this->made[ $last ] = true;
		}
		foreach ( $args as $arg ) {
			if ( preg_match( '/ametadata=.*:file=([A-Za-z0-9._-]+)/', $arg, $found ) ) {
				$this->made[ $found[1] ] = true;
			}
		}
		$this->steps[] = $step;
		return '';
	}

	/**
	 * The calls as JSON.
	 *
	 * @param string $output Name of the video they write.
	 */
	public function plan( string $output ): string {
		return (string) wp_json_encode(
			array(
				'version' => 1,
				'output'  => $output,
				'steps'   => array_map(
					static fn( array $step ): array => array(
						'args'  => $step['args'],
						'files' => (object) $step['files'],
						'texts' => (object) $step['texts'],
					),
					$this->steps
				),
			)
		);
	}

	/**
	 * Files to send by their name in the sandbox.
	 *
	 * @return array<string,string>
	 */
	public function assets(): array {
		return $this->assets;
	}

	/**
	 * Removes the copies.
	 */
	public function __destruct() {
		array_map( 'wp_delete_file', array_filter( $this->assets, 'is_file' ) );
	}

	/**
	 * A temporary copy of a file.
	 *
	 * @param string $path File.
	 * @throws RenderException If it cannot be copied.
	 */
	private function copy( string $path ): string {
		$copy = tempnam( get_temp_dir(), 'anh' );
		if ( false === $copy || ! copy( $path, $copy ) ) {
			throw new RenderException( 'A file for the sandbox cannot be copied.' );
		}
		return $copy;
	}
}
