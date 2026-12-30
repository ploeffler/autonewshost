<?php
/**
 * Simulated OpenHands environment for tests.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

use Autonewshost\Render\OpenHands\Jobs;

/**
 * Behaves like the file jobs of Cross-Source Fact Check 2.1 (docs/api.md there): a job
 * is queued, runs, and ends with a ZIP attachment or an error. The test moves it on.
 */
class FakeOpenHands implements Jobs {

	/** @var array<int,array<string,mixed>> Requests of job_create(). */
	public array $requests = array();

	/** @var array<string,array<string,mixed>> Jobs by id. */
	public array $jobs = array();

	/** @var string[] */
	public array $checks = array();

	/** @var \WP_Error|null Answer of the next job_create(). */
	public ?\WP_Error $refuses = null;

	public bool $tools = true;

	public bool $api = true;

	public string $off = '';

	public function exists(): bool {
		return $this->api;
	}

	public function videos_off(): string {
		return $this->off;
	}

	public function create( array $request ) {
		$this->requests[] = $request;
		if ( $this->refuses ) {
			return $this->refuses;
		}
		$id                = 'job' . count( $this->requests );
		$this->jobs[ $id ] = array(
			'id'       => $id,
			'status'   => 'queued',
			'note'     => '',
			'error'    => '',
			'started'  => 0,
			'progress' => array(
				'percent' => 0,
				'message' => '',
			),
			'result'   => null,
		);
		return $this->jobs[ $id ];
	}

	public function get( string $id ) {
		return $this->jobs[ $id ] ?? new \WP_Error( 'factchecker_not_found', 'No such job.' );
	}

	public function cancel( string $id ) {
		if ( isset( $this->jobs[ $id ] ) && in_array( $this->jobs[ $id ]['status'], array( 'queued', 'running' ), true ) ) {
			$this->jobs[ $id ]['status'] = 'cancelled';
		}
		return $this->get( $id );
	}

	public function check( string $command ) {
		$this->checks[] = $command;
		return array(
			'present'   => $this->tools,
			'exit_code' => $this->tools ? 0 : 1,
			'output'    => '',
		);
	}

	/** Changes a job, like the agent in the sandbox would. */
	public function change( string $id, array $change ): void {
		$this->jobs[ $id ] = array_merge( $this->jobs[ $id ], $change );
	}

	/** job.json as handed to the job. */
	public function input( int $request = 0 ): array {
		return json_decode( $this->requests[ $request ]['inputs'][0]['text'], true );
	}

	/**
	 * Ends a job with the ZIP the render scripts would write, stored as Factchecker does.
	 */
	public function finish( string $id, ?array $disclosure = null ): int {
		$data = $this->input( (int) substr( $id, 3 ) - 1 );
		$zip  = tempnam( get_temp_dir(), 'fake' );
		unlink( $zip );
		$archive = new ZipArchive();
		$archive->open( $zip, ZipArchive::CREATE );
		$archive->addFromString( 'result.json', wp_json_encode( array( 'disclosure' => $disclosure ?? $data['disclosure'] ) ) );
		// One second of silence.
		$archive->addFromString( 'media.wav', 'RIFF' . pack( 'V', 16036 ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16 ) . 'data' . pack( 'V', 16000 ) . str_repeat( "\0", 16000 ) );
		$archive->addFromString( 'subtitles.vtt', "WEBVTT\n\n00:00.000 --> 00:01.000\n" . $data['disclosure']['spoken'] . "\n" );
		$archive->close();

		$upload = wp_upload_bits( 'episode.zip', null, file_get_contents( $zip ) );
		unlink( $zip );
		$attachment = wp_insert_attachment( array( 'post_mime_type' => 'application/zip' ), $upload['file'] );
		update_post_meta( $attachment, '_fc_job_id', $id );
		$this->change(
			$id,
			array(
				'status' => 'done',
				'result' => array( 'attachment_id' => $attachment ),
			)
		);
		return $attachment;
	}
}
