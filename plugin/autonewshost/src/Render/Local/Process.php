<?php
/**
 * Runs a program without a shell.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions, WordPress.WP.AlternativeFunctions -- external programs and their local files.

/**
 * The command is always an array, so no argument is ever read by a shell. Input and
 * output go through files, which cannot block like full pipes.
 */
class Process {

	/**
	 * Whether this server lets PHP start programs.
	 */
	public function allowed(): bool {
		return function_exists( 'proc_open' ) && function_exists( 'proc_get_status' ) && function_exists( 'proc_terminate' ) && function_exists( 'proc_close' );
	}

	/**
	 * Runs a program to its end.
	 *
	 * @param string[] $command Program and arguments.
	 * @param int      $timeout Seconds.
	 * @param string   $cwd     Working folder, empty for the current one.
	 * @param string   $input   Standard input.
	 * @return string Standard output.
	 * @throws RenderException If it cannot start, fails or takes too long.
	 */
	public function run( array $command, int $timeout, string $cwd = '', string $input = '' ): string {
		if ( ! $this->allowed() ) {
			throw new RenderException( 'This server does not allow to start programs.' );
		}
		$name  = basename( (string) ( $command[0] ?? '' ) );
		$files = array();
		foreach ( array( 'in', 'out', 'err' ) as $stream ) {
			$files[ $stream ] = (string) tempnam( sys_get_temp_dir(), 'anh' );
		}
		try {
			file_put_contents( $files['in'], $input );
			// Plugin Check forbids proc_open in general. Here it starts Piper and FFmpeg on the
			// server: the programs come from the site's configuration, never from a request,
			// and the command is an array, so there is no shell.
			$process = proc_open( // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found
				array_values( $command ),
				array(
					0 => array( 'file', $files['in'], 'r' ),
					1 => array( 'file', $files['out'], 'w' ),
					2 => array( 'file', $files['err'], 'w' ),
				),
				$pipes,
				'' === $cwd ? null : $cwd
			);
			if ( ! is_resource( $process ) ) {
				throw new RenderException( esc_html( $name ) . ' could not be started.' );
			}
			$end    = microtime( true ) + max( 1, $timeout );
			$status = proc_get_status( $process );
			while ( $status['running'] ) {
				if ( microtime( true ) > $end ) {
					proc_terminate( $process, 9 );
					proc_close( $process );
					throw new RenderException( esc_html( $name ) . ' took too long.' );
				}
				usleep( 20000 );
				$status = proc_get_status( $process );
			}
			proc_close( $process );
			if ( 0 !== $status['exitcode'] ) {
				$lines = array_slice( preg_split( '/\R/', trim( (string) file_get_contents( $files['err'] ) ) ), -2 );
				throw new RenderException( esc_html( $name . ' failed: ' . mb_substr( implode( ' / ', $lines ), 0, 200 ) ) );
			}
			return (string) file_get_contents( $files['out'] );
		} finally {
			foreach ( $files as $file ) {
				if ( is_file( $file ) ) {
					unlink( $file );
				}
			}
		}
	}
}
