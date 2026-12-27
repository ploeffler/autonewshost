<?php
/**
 * Renderer on this server.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Renderer;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\Status;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- local temporary files.

/**
 * submit() only writes the job down. Every poll() speaks further sentences for a short
 * time and, when all are there, builds the file, so a long episode needs no long request.
 * Both run only in the background run of the render core, never in a page view.
 *
 * With ffmpeg, x264, drawtext and a font the result is a video with a still picture,
 * otherwise audio (MP3, or WAV without ffmpeg). The subtitles are a VTT file.
 */
final class LocalRenderer implements Renderer {

	public const ID = 'local';

	private const SENTENCE_TIMEOUT = 120;

	private readonly Host $host;
	private readonly Speech $speech;
	private readonly Workspace $work;
	private readonly Composer $composer;

	/**
	 * Constructor.
	 *
	 * @param Host|null    $host    Programs.
	 * @param Process|null $process Starts programs.
	 * @param Speech|null  $speech  Speech output, default Piper.
	 */
	public function __construct( ?Host $host = null, ?Process $process = null, ?Speech $speech = null ) {
		$process    = $process ?? new Process();
		$this->host = $host ?? new Host( $process );
		/**
		 * Filters the speech output of the renderer on this server.
		 *
		 * @param Speech $speech Default: Piper.
		 */
		$filtered       = $speech ?? apply_filters( 'anh_local_speech', new PiperSpeech( $this->host, $process ) );
		$this->speech   = $filtered instanceof Speech ? $filtered : new PiperSpeech( $this->host, $process );
		$this->work     = new Workspace();
		$this->composer = new Composer( $this->host, $process );
	}

	public function id(): string {
		return self::ID;
	}

	public function available(): Availability {
		$reason = $this->speech->unavailable_reason();
		if ( '' !== $reason ) {
			return new Availability( false, $reason, array() );
		}
		$formats = $this->host->features()['video'] ? array( Availability::VIDEO, Availability::AUDIO ) : array( Availability::AUDIO );
		return new Availability( true, '', $formats );
	}

	public function submit( RenderJob $job ): string {
		$root = $this->work->root();
		if ( ! wp_mkdir_p( $root ) || ! $this->host->has_space( $root ) ) {
			throw new RenderException( 'There is not enough space in the temporary folder.' );
		}
		return $this->work->create( $job->to_array() );
	}

	public function poll( string $remote ): Status {
		$dir = $this->work->dir( $remote );
		if ( '' === $dir ) {
			return new Status( Status::FAILED, 0, 'The working files are gone.' );
		}
		if ( is_file( $dir . '/done.json' ) ) {
			return new Status( Status::DONE, 100 );
		}
		touch( $dir );
		$job       = $this->work->job( $dir );
		$sentences = $this->sentences( $job );
		if ( ! $sentences ) {
			return new Status( Status::FAILED, 0, 'There is nothing to speak.' );
		}

		$budget = $this->budget();
		$mixing = $this->compose_timeout();
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( $budget + self::SENTENCE_TIMEOUT + 2 * $mixing ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions
		}
		$end   = microtime( true ) + $budget;
		$parts = array();
		$new   = 0;
		foreach ( $sentences as $number => $sentence ) {
			$part = sprintf( '%s/speech-%05d.wav', $dir, $number );
			if ( ! is_file( $part ) ) {
				// At least one sentence per run, or it would never end.
				if ( $new && microtime( true ) >= $end ) {
					return new Status( Status::RUNNING, (int) ( 80 * $number / count( $sentences ) ), 'speaking' );
				}
				$this->speech->synthesize( $sentence, (string) ( $job['language'] ?? 'de' ), (string) ( $job['presenter']['voice'] ?? '' ), $part . '.tmp.wav', self::SENTENCE_TIMEOUT );
				// Only a complete file gets the final name.
				Wav::info( $part . '.tmp.wav' );
				rename( $part . '.tmp.wav', $part );
				++$new;
			}
			$parts[] = $part;
		}

		$this->compose( $dir, $job, $sentences, $parts, $mixing );
		return new Status( Status::DONE, 100 );
	}

	public function fetch( string $remote ): Result {
		$dir  = $this->work->dir( $remote );
		$done = '' === $dir || ! is_file( $dir . '/done.json' ) ? null : json_decode( (string) file_get_contents( $dir . '/done.json' ), true );
		$file = basename( (string) ( $done['file'] ?? '' ) );
		if ( '' === $file || ! is_file( $dir . '/' . $file ) ) {
			throw new RenderException( 'The result is gone.' );
		}
		// The core deletes what it gets; the original stays in case storing has to be repeated.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$copy = wp_tempnam( $file );
		if ( ! copy( $dir . '/' . $file, $copy ) ) {
			wp_delete_file( $copy );
			throw new RenderException( 'The result cannot be copied.' );
		}
		return Result::file(
			$copy,
			$file,
			(string) file_get_contents( $dir . '/subtitles.vtt' ),
			(array) ( $this->work->job( $dir )['disclosure'] ?? array() )
		);
	}

	public function cancel( string $remote ): void {
		$this->work->remove( $remote );
	}

	/**
	 * All sentences of the script in order.
	 *
	 * @param array<string,mixed> $job job.json.
	 * @return string[]
	 */
	private function sentences( array $job ): array {
		$all = array();
		foreach ( (array) ( $job['segments'] ?? array() ) as $segment ) {
			array_push( $all, ...Text::sentences( (string) ( $segment['text'] ?? '' ) ) );
		}
		return $all;
	}

	/**
	 * Joins the speech and builds subtitles and media.
	 *
	 * @param string              $dir       Folder.
	 * @param array<string,mixed> $job       job.json.
	 * @param string[]            $sentences Sentences.
	 * @param string[]            $parts     Their WAV files.
	 * @param int                 $timeout   Seconds for ffmpeg.
	 */
	private function compose( string $dir, array $job, array $sentences, array $parts, int $timeout ): void {
		$times  = Wav::join( $parts, $dir . '/audio.wav' );
		$spoken = array();
		foreach ( $sentences as $number => $sentence ) {
			$spoken[] = $times[ $number ] + array( 'text' => $sentence );
		}
		file_put_contents( $dir . '/subtitles.vtt', Text::vtt( $spoken ) );

		$label    = (array) ( $job['disclosure'] ?? array() );
		$metadata = array_map( 'strval', (array) ( $label['metadata'] ?? array() ) ) + array(
			'title'   => (string) ( $job['title'] ?? '' ),
			'comment' => (string) ( $label['description'] ?? '' ),
		);
		$features = $this->host->features();
		if ( Availability::VIDEO === ( $job['format'] ?? '' ) && $features['video'] ) {
			$info    = Wav::info( $dir . '/audio.wav' );
			$seconds = $info['bytes'] / ( $info['rate'] * $info['channels'] * 2 );
			$file    = $this->composer->video( $dir, (string) ( $job['title'] ?? '' ), (string) ( $label['overlay'] ?? '' ), $metadata, $seconds, $timeout );
		} elseif ( $features['mp3'] ) {
			$file = $this->composer->mp3( $dir, $metadata, $timeout );
		} else {
			$file = 'audio.wav';
		}
		file_put_contents( $dir . '/done.json', (string) wp_json_encode( array( 'file' => $file ) ) );
	}

	/**
	 * Seconds of speaking per background run.
	 */
	private function budget(): int {
		$limit = (int) ini_get( 'max_execution_time' );
		/**
		 * Filters the seconds one background run speaks before it gives way.
		 *
		 * @param int $seconds Default 40, less if PHP allows only short requests.
		 */
		return max( 0, (int) apply_filters( 'anh_local_render_budget', $limit > 0 ? min( 40, intdiv( $limit, 2 ) ) : 40 ) );
	}

	/**
	 * Longest run of ffmpeg.
	 */
	private function compose_timeout(): int {
		/**
		 * Filters the longest run of ffmpeg in seconds.
		 *
		 * @param int $seconds Default 900.
		 */
		return max( 1, (int) apply_filters( 'anh_local_compose_timeout', 900 ) );
	}
}
