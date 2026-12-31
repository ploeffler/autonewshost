<?php
/**
 * Rendering in the OpenHands environment of the newsdesk.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\OpenHands;

use Autonewshost\Data\Usage;
use Autonewshost\I18n\Voices;
use Autonewshost\Render\Avatar\Voiceover;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\Media;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Render\Core\SeveralSpeakers;
use Autonewshost\Render\Core\ShowsVideos;
use Autonewshost\Render\Core\Status;
use Autonewshost\Studio\RenderData;

defined( 'ABSPATH' ) || exit;

/**
 * One job becomes one file job: job.json as input, the render scripts as setup, one ZIP
 * as result. The newsdesk brings the ZIP into the media library, by the one-time upload of
 * the sandbox or by fetching it, so the job gets no upload token of this plugin. The
 * core unpacks the ZIP, checks the disclosure and removes it.
 *
 * A set up avatar service speaks first (Avatar\Voiceover): until the sound is there, the id of
 * the work is "voice:…" and no job exists at OpenHands. The sandbox gets the sound files.
 */
final class Renderer implements SeveralSpeakers, ShowsVideos {

	public const ID = 'openhands';

	/**
	 * Set for a while after the newsdesk said there is no usable OpenHands connection,
	 * so that the next renderer is tried.
	 */
	public const UNAVAILABLE = 'anh_openhands_unavailable';

	private const SPEAKING   = 'voice:';
	private const HELD       = 'anh_ep_ohvoice_';
	private const PAUSE      = 600;
	private const RESULT     = 'episode.zip';
	private const MAX_RESULT = 1073741824; // Most the newsdesk takes: 1 GB.
	private const TIMEOUT    = 3600;

	/**
	 * Error codes and post field of the newsdesk, then of Cross-Source Fact Check.
	 */
	private const LIMIT        = array( 'anh_nd_limit', 'factchecker_limit' );
	private const NO_OPENHANDS = array( 'anh_nd_no_openhands', 'factchecker_no_openhands' );
	private const NO_CREDIT    = 'no_credit'; // Value of `hold`; Cross-Source Fact Check has none.
	private const NO_ANSWER    = 'no_answer'; // Likewise.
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
	 * @param Excerpts     $excerpts Prepares own videos.
	 */
	public function __construct( private readonly Jobs $jobs, private ?Package $package = null, private readonly Excerpts $excerpts = new Excerpts() ) {}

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
		$off = $this->jobs->videos_off();
		if ( '' !== $off ) {
			return new Availability( false, $off );
		}
		$paused = get_transient( self::UNAVAILABLE );
		return $paused ? new Availability( false, (string) $paused ) : new Availability( true );
	}

	public function refuses_videos( array $videos ): string {
		return ''; // The sandbox always has ffmpeg.
	}

	public function submit( RenderJob $job ): string {
		$voice = $this->voice_of( $job );
		if ( Voiceover::WAITING !== $voice['state'] ) {
			return $this->order( $job, $voice['files'] );
		}
		$name = self::HELD . $job->episode_id . '_' . $job->job_id;
		update_option(
			$name,
			array(
				'job'    => get_object_vars( $job ),
				'remote' => '',
			),
			false
		);
		return self::SPEAKING . $name;
	}

	/**
	 * The sound of a job from the service.
	 *
	 * @param RenderJob $job Job.
	 * @return array{state:string,reason:string,files:array<int,string>}
	 */
	private function voice_of( RenderJob $job ): array {
		return ( new Voiceover() )->of( array( 'show_id' => $job->show_id ) + $job->to_array() );
	}

	/**
	 * The id at OpenHands behind an id of submit(), empty if there is no job yet.
	 *
	 * @param string $remote Result of submit().
	 */
	private static function job_id( string $remote ): string {
		return str_starts_with( $remote, self::SPEAKING )
			? (string) ( get_option( substr( $remote, strlen( self::SPEAKING ) ), array() )['remote'] ?? '' )
			: $remote;
	}

	/**
	 * Creates the job at OpenHands.
	 *
	 * @param RenderJob         $job    Job.
	 * @param array<int,string> $sounds Sound of the service by position of the block, may be empty.
	 * @return string Id there.
	 * @throws RenderException|RenderLimit If it is refused.
	 */
	private function order( RenderJob $job, array $sounds ): string {
		// The media files of the studio travel next to job.json.
		list( $data, $media ) = RenderData::bundle( self::job_data( $job ) );
		list( $data, $media ) = $this->excerpts->add( $data, $media, $job->show_id );
		list( $data, $media ) = Voiceover::attach( $data, $media, $sounds );
		$request              = array(
			'caller'  => 'autonewshost',
			'purpose' => 'video',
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
		if ( str_starts_with( $remote, self::SPEAKING ) && '' === self::job_id( $remote ) ) {
			$name = substr( $remote, strlen( self::SPEAKING ) );
			$held = get_option( $name, array() );
			if ( empty( $held['job'] ) ) {
				return new Status( Status::FAILED, 0, 'The order is not known any more.' );
			}
			$prepared = new RenderJob( ...$held['job'] );
			$voice    = $this->voice_of( $prepared );
			if ( Voiceover::WAITING === $voice['state'] ) {
				return new Status( Status::RUNNING, 1, 'speaking' );
			}
			try {
				$held['remote'] = $this->order( $prepared, $voice['files'] );
			} catch ( RenderLimit $limit ) {
				return new Status( Status::WAITING, 1, $limit->getMessage() );
			} catch ( RenderException $error ) {
				return new Status( Status::FAILED, 1, $error->getMessage() );
			}
			update_option( $name, $held, false );
		}
		$job = $this->jobs->get( self::job_id( $remote ) );
		if ( is_wp_error( $job ) ) {
			return new Status( Status::FAILED, 0, 'OpenHands: ' . $job->get_error_message() );
		}
		$progress = (int) ( $job['progress']['percent'] ?? 0 );
		$message  = (string) ( $job['progress']['message'] ?? '' );
		$cause    = match ( $job['hold'] ?? '' ) {
			self::NO_CREDIT => Status::NO_CREDIT,
			self::NO_ANSWER => Status::NO_ANSWER,
			default         => '',
		};
		switch ( (string) ( $job['status'] ?? '' ) ) {
			case 'queued':
				// The newsdesk leaves a note when a limit or the account holds the job back.
				$note = (string) ( $job['note'] ?? '' );
				return '' === $note
					? new Status( Status::RUNNING, 0, 'Starting.' )
					: new Status( Status::WAITING, 0, 'OpenHands: ' . $note, $cause );
			case 'running':
				return new Status( Status::RUNNING, $progress, $message );
			case 'done':
				return empty( $job['result']['attachment_id'] )
					? new Status( Status::FAILED, 0, 'OpenHands delivered no file.' )
					: new Status( Status::DONE, 100 );
			default:
				return new Status( Status::FAILED, $progress, $this->reason( $job ), $cause );
		}
	}

	public function fetch( string $remote ): Result {
		$job = $this->jobs->get( self::job_id( $remote ) );
		$id  = is_wp_error( $job ) ? 0 : (int) ( $job['result']['attachment_id'] ?? 0 );
		if ( ! $id ) {
			throw new RenderException( 'OpenHands delivered no file.' );
		}
		return Result::attachment( $id );
	}

	public function cancel( string $remote ): void {
		$id = self::job_id( $remote );
		if ( str_starts_with( $remote, self::SPEAKING ) ) {
			delete_option( substr( $remote, strlen( self::SPEAKING ) ) );
		}
		if ( '' === $id ) {
			return;
		}
		$remote = $id;
		$job    = $this->jobs->cancel( $remote );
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
		$voices = self::more_voices( $job );
		return $voices ? ' --voice de_DE-thorsten-medium --voice en_US-joe-medium --voice ' . implode( ' --voice ', $voices ) : '';
	}

	/**
	 * Tells install.py to fetch more voices, by the code of the language for its default
	 * voice, else by the name of the model; only codes and names from the fixed lists are used.
	 *
	 * @param RenderJob $job Job.
	 */
	private static function voice_argument( RenderJob $job ): string {
		$names = array_map(
			static fn( string $voice ): string => Voices::DEFAULTS[ $job->language ] === $voice ? $job->language : Voices::model( $voice ),
			self::more_voices( $job )
		);
		return $names ? ' ' . implode( ' ', array_unique( $names ) ) : '';
	}

	/**
	 * The voices of the job that the sandbox does not always have.
	 *
	 * @param RenderJob $job Job.
	 * @return string[]
	 */
	private static function more_voices( RenderJob $job ): array {
		$default = Voices::DEFAULTS[ $job->language ] ?? '';
		$voices  = array();
		foreach ( $job->people() as $person ) {
			$voice    = self::voice( $job->language, $person );
			$voices[] = '' === $voice ? $default : $voice;
		}
		return array_values( array_diff( array_unique( $voices ), array( '', Voices::DEFAULTS['de'], Voices::DEFAULTS['en'] ) ) );
	}

	/**
	 * The voice of a presenter if it is approved for the language, else empty: the default.
	 *
	 * @param string              $language Language of the job.
	 * @param array<string,mixed> $person   Presenter.
	 */
	private static function voice( string $language, array $person ): string {
		$voice = (string) ( $person['voice'] ?? '' );
		return Voices::allowed( $language, $voice ) ? $voice : '';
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
		$data['presenter']['voice'] = self::voice( $job->language, $job->presenter );
		if ( $job->co_presenters ) {
			// The names are shown, so they go as people read them.
			$people                = array_map(
				static fn( array $person ): array => array(
					'name'  => mb_substr( html_entity_decode( (string) $person['name'], ENT_QUOTES, 'UTF-8' ), 0, 200 ),
					'voice' => self::voice( $job->language, $person ),
				) + $person,
				$job->people()
			);
			$data['presenter']     = array_shift( $people );
			$data['co_presenters'] = $people;
		}
		$data['sources'] = array_map(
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
		// Without credit the agent never got to install the tools.
		if ( ! empty( $job['started'] ) && 'failed' === ( $job['status'] ?? '' ) && self::NO_CREDIT !== ( $job['hold'] ?? '' ) ) {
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
