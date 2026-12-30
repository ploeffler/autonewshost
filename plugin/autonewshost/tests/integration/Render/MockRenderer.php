<?php
/**
 * Renderer for tests.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\SeveralSpeakers;
use Autonewshost\Render\Core\Status;

/**
 * Says what the test wants to hear and records the calls.
 */
class MockRenderer implements SeveralSpeakers {

	/** @var RenderJob[] */
	public array $jobs = array();

	/** @var string[] */
	public array $cancelled = array();

	public bool $ok = true;

	public string $state = Status::DONE;

	/** @var string[] What available() says it makes. */
	public array $formats = array( Availability::VIDEO, Availability::AUDIO );

	/** Cause that comes with the state. */
	public string $cause = '';

	/** @var \Throwable|null */
	public ?\Throwable $refuses = null;

	/** @var callable|null Builds the result, default: a WAV file with the right disclosure. */
	public $result;

	public function __construct( private readonly string $name = 'mock' ) {}

	public function id(): string {
		return $this->name;
	}

	public function available(): Availability {
		return new Availability( $this->ok, $this->ok ? '' : 'not set up', $this->formats );
	}

	public function submit( RenderJob $job ): string {
		if ( $this->refuses ) {
			throw $this->refuses;
		}
		$this->jobs[] = $job;
		return $this->name . '-' . count( $this->jobs );
	}

	public function poll( string $remote ): Status {
		return new Status( $this->state, 50, '', $this->cause );
	}

	public function fetch( string $remote ): Result {
		$job = end( $this->jobs );
		if ( $this->result ) {
			return ( $this->result )( $job );
		}
		return Result::file( self::wav(), 'episode.wav', self::vtt( $job ), $job->disclosure );
	}

	public function cancel( string $remote ): void {
		$this->cancelled[] = $remote;
	}

	/**
	 * A short silent WAV file.
	 */
	public static function wav( int $samples = 800 ): string {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = wp_tempnam( 'anh.wav' );
		$data = str_repeat( "\0\0", $samples );
		file_put_contents( $file, 'RIFF' . pack( 'V', 36 + strlen( $data ) ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16 ) . 'data' . pack( 'V', strlen( $data ) ) . $data );
		return $file;
	}

	/**
	 * Subtitles of the whole script, the disclosure split over two cues.
	 */
	public static function vtt( RenderJob $job ): string {
		$words = explode( ' ', implode( ' ', array_column( $job->segments, 'text' ) ) );
		$cues  = array( 'WEBVTT' );
		foreach ( array_chunk( $words, 3 ) as $i => $chunk ) {
			$cues[] = sprintf( "00:00:%02d.000 --> 00:00:%02d.900\n%s", $i, $i, implode( ' ', $chunk ) );
		}
		return implode( "\n\n", $cues ) . "\n";
	}

	/**
	 * A ZIP bundle.
	 *
	 * @param array<string,string> $entries Name => content.
	 */
	public static function zip( array $entries ): string {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = wp_tempnam( 'anh.zip' );
		$zip  = new ZipArchive();
		$zip->open( $file, ZipArchive::OVERWRITE );
		foreach ( $entries as $name => $content ) {
			$zip->addFromString( $name, $content );
		}
		$zip->close();
		return $file;
	}

	/**
	 * A complete bundle for a job.
	 *
	 * @param array<string,string> $change Replaced or added entries.
	 */
	public static function bundle( RenderJob $job, array $change = array() ): string {
		$wav   = self::wav();
		$audio = (string) file_get_contents( $wav );
		unlink( $wav );
		return self::zip(
			$change + array(
				'media.wav'     => $audio,
				'subtitles.vtt' => self::vtt( $job ),
				'result.json'   => (string) wp_json_encode(
					array(
						'disclosure' => $job->disclosure,
						'duration'   => 1,
					)
				),
			)
		);
	}
}
