<?php
/**
 * Rendering in the OpenHands environment of the newsdesk.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\OpenHands;

use Autonewshost\Data\Usage;
use Autonewshost\I18n\Voices;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\Media;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Renderer as Contract;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Render\Core\Status;
use Autonewshost\Studio\RenderData;

defined( 'ABSPATH' ) || exit;

/**
 * One job becomes one file job: job.json as input, the render scripts as setup, one ZIP
 * as result. The newsdesk brings the ZIP into the media library, by the one-time upload of
 * the sandbox or by fetching it, so the job gets no upload token of this plugin. The
 * core unpacks the ZIP, checks the disclosure and removes it.
 */
final class Renderer implements Contract {

	public const ID = 'openhands';

	/**
	 * Set for a while after the newsdesk said there is no usable OpenHands connection,
	 * so that the next renderer is tried.
	 */
	public const UNAVAILABLE = 'anh_openhands_unavailable';

	private const PAUSE      = 600;
	private const RESULT     = 'episode.zip';
	private const MAX_RESULT = 1073741824; // Most the newsdesk takes: 1 GB.
	private const TIMEOUT    = 3600;

	/**
	 * Error codes and post field of the newsdesk, then of Cross-Source Fact Check.
	 */
	private const LIMIT        = array( 'anh_nd_limit', 'factchecker_limit' );
	private const NO_OPENHANDS = array( 'anh_nd_no_openhands', 'factchecker_no_openhands' );
	private const JOB_FIELDS   = array( '_anh_nd_job_id', '_fc_job_id' );

	private const CHECK   = Package::UNPACK . ' && python3 setup/anh-render.py doctor';
	private const INSTALL = 'python3 setup/install.py';
	private const TOOLS   = 'command -v python3 >/dev/null && command -v ffmpeg >/dev/null';

	private const TASK = 'Run exactly this command in the job folder and change no files: '
		. 'python3 setup/anh-render.py in/job.json --out work --zip out/episode.zip --progress out/progress.json' . "\n"
		. 'If it fails, end the job as failed and give the last line of its error output as message.';

	/**
	 * Constructor.
	 *
	 * @param Jobs         $jobs    File jobs.
	 * @param Package|null $package Default: the scripts of this installation.
	 */
	public function __construct( private readonly Jobs $jobs, private ?Package $package = null ) {}

	public function id(): string {
		return self::ID;
	}

	public function available(): Availability {
		if ( ! $this->jobs->exists() ) {
			return new Availability( false, 'Cross-Source Fact Check 2.1 or newer is needed for OpenHands.' );
		}
		if ( ! $this->package()->is_complete() ) {
			return new Availability( false, 'The render scripts (folder worker/) are not installed.' );
		}
		$paused = get_transient( self::UNAVAILABLE );
		return $paused ? new Availability( false, (string) $paused ) : new Availability( true );
	}

	public function submit( RenderJob $job ): string {
		// The media files of the studio travel next to job.json.
		list( $data, $media ) = RenderData::bundle( self::job_data( $job ) );
		$request              = array(
			'caller'  => 'autonewshost',
			'task'    => self::TASK,
			'inputs'  => array_merge(
				array(
					array(
						'name' => 'job.json',
						'text' => (string) wp_json_encode( $data ),
					),
				),
				$media
			),
			'output'  => array(
				'filename'  => self::RESULT,
				'max_bytes' => min( self::MAX_RESULT, Media::max_bytes() ),
			),
			'setup'   => array(
				'check'   => self::CHECK . self::voice_option( $job ),
				'install' => self::INSTALL . self::voice_argument( $job ),
				'files'   => $this->package()->files(),
			),
			'timeout' => min( self::TIMEOUT, Runner::timeout() ),
		);
		$created              = $this->jobs->create( $request );
		if ( is_wp_error( $created ) ) {
			$this->refused( $created );
		}
		$id = (string) ( $created['id'] ?? '' );
		if ( '' === $id ) {
			throw new RenderException( 'OpenHands returned no job id.' );
		}
		// Cost stays 0: the interface reports none per job, the limits are those of the connection.
		Usage::add(
			'render',
			array(
				'purpose'    => 'episode',
				'connection' => self::ID,
				'show_id'    => $job->show_id,
				'episode_id' => $job->episode_id,
				'job_id'     => $job->job_id,
			)
		);
		return $id;
	}

	public function poll( string $remote ): Status {
		$job = $this->jobs->get( $remote );
		if ( is_wp_error( $job ) ) {
			return new Status( Status::FAILED, 0, 'OpenHands: ' . $job->get_error_message() );
		}
		$progress = (int) ( $job['progress']['percent'] ?? 0 );
		$message  = (string) ( $job['progress']['message'] ?? '' );
		switch ( (string) ( $job['status'] ?? '' ) ) {
			case 'queued':
				// The newsdesk leaves a note when a limit or the account holds the job back.
				$note = (string) ( $job['note'] ?? '' );
				return '' === $note
					? new Status( Status::RUNNING, 0, 'Starting.' )
					: new Status( Status::WAITING, 0, 'OpenHands: ' . $note );
			case 'running':
				return new Status( Status::RUNNING, $progress, $message );
			case 'done':
				return empty( $job['result']['attachment_id'] )
					? new Status( Status::FAILED, 0, 'OpenHands delivered no file.' )
					: new Status( Status::DONE, 100 );
			default:
				return new Status( Status::FAILED, $progress, $this->reason( $job ) );
		}
	}

	public function fetch( string $remote ): Result {
		$job = $this->jobs->get( $remote );
		$id  = is_wp_error( $job ) ? 0 : (int) ( $job['result']['attachment_id'] ?? 0 );
		if ( ! $id ) {
			throw new RenderException( 'OpenHands delivered no file.' );
		}
		return Result::attachment( $id );
	}

	public function cancel( string $remote ): void {
		$job = $this->jobs->cancel( $remote );
		if ( is_wp_error( $job ) ) {
			return;
		}
		// A result that arrived but is not wanted must not stay in the media library.
		$id     = (int) ( $job['result']['attachment_id'] ?? 0 );
		$owners = array_map( static fn( string $field ): string => (string) get_post_meta( $id, $field, true ), self::JOB_FIELDS );
		if ( $id && in_array( $remote, $owners, true ) && ! get_post_meta( $id, '_anh_episode_id', true ) ) {
			wp_delete_attachment( $id, true );
		}
	}

	/**
	 * What the check of the sandbox needs beyond the two voices that are always there.
	 *
	 * @param RenderJob $job Job.
	 */
	private static function voice_option( RenderJob $job ): string {
		if ( '' === self::voice_argument( $job ) ) {
			return '';
		}
		$voice = self::voice( $job );
		return ' --voice de_DE-thorsten-medium --voice en_US-joe-medium --voice ' . ( '' === $voice ? Voices::DEFAULTS[ $job->language ] : $voice );
	}

	/**
	 * Tells install.py to fetch one more voice, by the code of the language for its default
	 * voice, else by name; only codes and names from the fixed lists are used.
	 *
	 * @param RenderJob $job Job.
	 */
	private static function voice_argument( RenderJob $job ): string {
		$default = Voices::DEFAULTS[ $job->language ] ?? '';
		$voice   = self::voice( $job );
		if ( '' !== $voice && $voice !== $default ) {
			return ' ' . $voice;
		}
		return '' === $default || in_array( $job->language, array( 'de', 'en' ), true ) ? '' : ' ' . $job->language;
	}

	/**
	 * The voice of the presenter if it is approved for the language, else empty: the default.
	 *
	 * @param RenderJob $job Job.
	 */
	private static function voice( RenderJob $job ): string {
		$voice = (string) ( $job->to_array()['presenter']['voice'] ?? '' );
		return Voices::allowed( $job->language, $voice ) ? $voice : '';
	}

	/**
	 * The job.json of this environment: what the scripts would reject is shortened or left out.
	 *
	 * @param RenderJob $job Job.
	 * @return array<string,mixed>
	 */
	private static function job_data( RenderJob $job ): array {
		$data          = $job->to_array();
		$data['title'] = mb_substr( $job->title, 0, 200 );
		// The sandbox has approved voices only; empty means the default of the language.
		$data['presenter']['voice'] = self::voice( $job );
		$data['sources']            = array_map(
			static fn( array $source ): array => array(
				'title'     => mb_substr( (string) $source['title'], 0, 300 ),
				'publisher' => mb_substr( (string) $source['publisher'], 0, 200 ),
			) + $source,
			array_slice( $job->sources, 0, 500 )
		);
		return $data;
	}

	/**
	 * Turns a refused job into the matching exception.
	 *
	 * @param \WP_Error $error Error of job_create().
	 * @return never
	 * @throws RenderLimit|RenderException Always.
	 */
	private function refused( \WP_Error $error ): void {
		$message = 'OpenHands: ' . $error->get_error_message();
		if ( in_array( $error->get_error_code(), self::LIMIT, true ) ) {
			throw new RenderLimit( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output.
		}
		if ( in_array( $error->get_error_code(), self::NO_OPENHANDS, true ) ) {
			set_transient( self::UNAVAILABLE, $message, self::PAUSE );
		}
		throw new RenderException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output.
	}

	/**
	 * Why a job failed. A sandbox without the tools is named as such.
	 *
	 * @param array<string,mixed> $job Result of Api::job().
	 */
	private function reason( array $job ): string {
		$error = (string) ( $job['error'] ?? '' );
		if ( '' === $error ) {
			$error = 'cancelled' === ( $job['status'] ?? '' ) ? 'The job was cancelled.' : 'The job failed.';
		}
		if ( ! empty( $job['started'] ) && 'failed' === ( $job['status'] ?? '' ) ) {
			$tools = $this->jobs->check( self::TOOLS );
			if ( ! is_wp_error( $tools ) && false === ( $tools['present'] ?? null ) ) {
				$error = 'The sandbox has no FFmpeg or Python 3, and installing them failed. ' . $error;
			}
		}
		return 'OpenHands: ' . $error;
	}

	/**
	 * The render scripts.
	 */
	private function package(): Package {
		$this->package ??= Package::locate();
		return $this->package;
	}
}
