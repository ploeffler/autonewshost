<?php
/**
 * Simulated sandbox provider for tests.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Sandbox\Driver;
use Autonewshost\Render\Sandbox\Task;

/**
 * Keeps its sessions in memory. The test moves them on.
 */
class MockSandboxDriver implements Driver {

	/** @var array<string,array{task:Task,budget:int,status:Status,stopped:bool,removed:bool}> Sessions by id. */
	public array $sessions = array();

	public bool $on = true;

	public int $ceiling = 400000;

	public ?int $costs = null;

	/** @var \Throwable|null Thrown by the next start(). */
	public ?\Throwable $refuses = null;

	public bool $silent = false;

	public bool $keeps = false;

	public function id(): string {
		return 'mock';
	}

	public function available(): Availability {
		return $this->on ? new Availability( true ) : new Availability( false, 'Switched off.' );
	}

	public function max_result_bytes(): int {
		return 200000000;
	}

	public function ceiling( Task $task ): int {
		return $this->ceiling;
	}

	public function start( Task $task, int $budget ): string {
		if ( $this->refuses ) {
			throw $this->refuses;
		}
		$id                    = 's' . ( count( $this->sessions ) + 1 );
		$this->sessions[ $id ] = array(
			'task'    => $task,
			'budget'  => $budget,
			'status'  => new Status( Status::RUNNING, 0, 'Starting.' ),
			'stopped' => false,
			'removed' => false,
		);
		return $id;
	}

	public function state( string $session, Task $task ): Status {
		if ( $this->silent ) {
			throw new RenderException( 'No connection.' );
		}
		return $this->sessions[ $session ]['status'];
	}

	/** A ZIP as the render scripts would write it, from the job.json that went in. */
	public function download( string $session, string $name, string $target, int $max ): void {
		$data = $this->job( $session );
		unlink( $target );
		$zip = new ZipArchive();
		$zip->open( $target, ZipArchive::CREATE );
		$zip->addFromString( 'result.json', wp_json_encode( array( 'disclosure' => $data['disclosure'] ) ) );
		// One second of silence.
		$zip->addFromString( 'media.wav', 'RIFF' . pack( 'V', 16036 ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16 ) . 'data' . pack( 'V', 16000 ) . str_repeat( "\0", 16000 ) );
		$zip->addFromString( 'subtitles.vtt', "WEBVTT\n\n00:00.000 --> 00:01.000\n" . $data['disclosure']['spoken'] . "\n" );
		$zip->close();
	}

	public function stop( string $session ): void {
		$this->sessions[ $session ]['stopped'] = true;
	}

	public function cost( string $session ): ?int {
		return $this->costs;
	}

	public function remove( string $session ): void {
		if ( $this->keeps ) {
			throw new RenderException( 'Not now.' );
		}
		$this->sessions[ $session ]['removed'] = true;
	}

	/** job.json of a session. */
	public function job( string $session ): array {
		return json_decode( $this->sessions[ $session ]['task']->files[0]['text'], true );
	}
}
