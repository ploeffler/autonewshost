<?php
/**
 * A sandbox on this computer for tests: it runs the command for real, without a provider.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions, WordPress.PHP.DevelopmentFunctions -- local test files and programs.

use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Sandbox\Task;

require_once __DIR__ . '/MockSandboxDriver.php';

/**
 * Needs ffmpeg, ffprobe and python3 on the path, as a sandbox does.
 */
class LocalSandboxDriver extends MockSandboxDriver {

	/** @var array<string,string> Result files by session. */
	public array $results = array();

	/** Called with the folder before the command runs. */
	public ?\Closure $before = null;

	public function start( Task $task, int $budget ): string {
		$id  = parent::start( $task, $budget );
		$dir = get_temp_dir() . 'anh-box-' . wp_generate_password( 12, false );
		foreach ( array( 'in', 'setup', 'out' ) as $folder ) {
			wp_mkdir_p( "$dir/$folder" );
		}
		foreach ( $task->files as $file ) {
			isset( $file['text'] ) ? file_put_contents( $dir . '/' . $file['name'], $file['text'] ) : copy( $file['path'], $dir . '/' . $file['name'] );
		}
		if ( $this->before ) {
			( $this->before )( $dir );
		}
		exec( 'cd ' . escapeshellarg( $dir ) . ' && ' . $task->command . ' 2>&1', $output, $code );
		$done = 0 === $code && is_file( $dir . '/' . $task->result );
		if ( $done ) {
			$this->results[ $id ] = get_temp_dir() . 'box-result-' . wp_generate_password( 12, false );
			copy( $dir . '/' . $task->result, $this->results[ $id ] );
		}
		$this->sessions[ $id ]['status'] = new Status( $done ? Status::DONE : Status::FAILED, 100, implode( ' ', array_slice( $output, -3 ) ) );
		exec( 'rm -rf ' . escapeshellarg( $dir ) );
		return $id;
	}

	public function download( string $session, string $name, string $target, int $max ): void {
		copy( $this->results[ $session ], $target );
	}

	/** Whether this computer can stand in for a sandbox. */
	public static function possible(): bool {
		return '' !== trim( (string) shell_exec( 'command -v ffmpeg' ) ) && '' !== trim( (string) shell_exec( 'command -v python3' ) ) && function_exists( 'imagecreatefrompng' );
	}
}
