<?php
/**
 * The order for one episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\I18n\Voices;
use Autonewshost\Render\Avatar\Voiceover;
use Autonewshost\Render\Core\Media;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Render\OpenHands\Excerpts;
use Autonewshost\Render\OpenHands\Package;
use Autonewshost\Studio\RenderData;

defined( 'ABSPATH' ) || exit;

/**
 * The same job.json, media files and render scripts as for OpenHands. There is no agent:
 * install and render are one command.
 */
final class EpisodeTask {

	private const RESULT   = 'out/episode.zip';
	private const PROGRESS = 'out/progress.json';
	private const TIMEOUT  = 3600;

	private const INSTALL = 'python3 setup/install.py';
	private const RENDER  = 'python3 setup/anh-render.py in/job.json --out work --zip ' . self::RESULT . ' --progress ' . self::PROGRESS;

	/**
	 * What install.py fetches from: Python packages and the voices. The sandbox of a
	 * provider is set up for these hosts.
	 */
	public const HOSTS = array( 'pypi.org', 'files.pythonhosted.org', 'huggingface.co', '*.huggingface.co', '*.hf.co' );

	/**
	 * Constructor.
	 *
	 * @param Package|null $package  Default: the scripts of this installation.
	 * @param Excerpts     $excerpts Prepares own videos.
	 */
	public function __construct( private ?Package $package = null, private readonly Excerpts $excerpts = new Excerpts() ) {}

	/**
	 * Whether the render scripts are there.
	 */
	public function ready(): bool {
		return $this->package()->is_complete();
	}

	/**
	 * Short value over the content of the render scripts. It changes when they change, which makes
	 * a prepared sandbox out of date, and it stays the same when only the time of a file moved, as
	 * it does with every update.
	 */
	public function signature(): string {
		$parts = array();
		foreach ( self::script_files() as $path ) {
			$parts[] = basename( $path ) . ':' . (string) md5_file( $path );
		}
		return md5( implode( '|', $parts ) );
	}

	/**
	 * The render scripts of this installation, as Package::locate() finds them.
	 *
	 * @return string[]
	 */
	private static function script_files(): array {
		$found = '';
		foreach ( array( ANH_DIR . 'worker', dirname( ANH_DIR, 2 ) . '/worker' ) as $candidate ) {
			if ( is_readable( $candidate . '/install.py' ) && is_readable( $candidate . '/anh-render.py' ) ) {
				$found = $candidate;
				break;
			}
		}
		/** This filter is documented in src/Render/OpenHands/Package.php */
		$dir   = (string) apply_filters( 'anh_worker_dir', $found );
		$files = array();
		foreach ( array( '/install.py', '/anh-render.py' ) as $name ) {
			if ( is_readable( $dir . $name ) ) {
				$files[] = $dir . $name;
			}
		}
		foreach ( (array) glob( $dir . '/anh_render/*.py' ) as $path ) {
			$files[] = $path;
		}
		return $files;
	}

	/**
	 * The task of a job.
	 *
	 * @param RenderJob         $job    Job.
	 * @param int               $max    Largest result of the provider.
	 * @param array<int,string> $sounds Sound of the service by position of the block, may be empty.
	 * @throws \Autonewshost\Render\Core\RenderException If a file is missing.
	 */
	public function build( RenderJob $job, int $max, array $sounds = array(), string $way = '' ): Task {
		list( $data, $media ) = RenderData::bundle( self::job_data( $job ) );
		list( $data, $media ) = $this->excerpts->add( $data, $media, $job->show_id );
		list( $data, $media ) = Voiceover::attach( $data, $media, $sounds );

		$files = array(
			array(
				'name' => 'in/job.json',
				'text' => (string) wp_json_encode( $data ),
			),
		);
		foreach ( $media as $file ) {
			$files[] = array( 'name' => 'in/' . $file['name'] ) + $file;
		}
		foreach ( $this->package()->files() as $file ) {
			$files[] = array( 'name' => 'setup/' . $file['name'] ) + $file;
		}
		return new Task(
			$files,
			Package::UNPACK . ' && ' . self::INSTALL . self::voice_argument( $job ) . ' && ' . self::RENDER,
			self::RESULT,
			min( $max, Media::max_bytes() ),
			min( self::TIMEOUT, Runner::timeout() ),
			self::HOSTS,
			self::PROGRESS,
			$job->show_id,
			$job->episode_id,
			$job->job_id,
			'episode',
			// The model this episode keeps, so that a change of the choice does not touch it.
			'' === $way ? '' : $job->model( $way )['model']
		);
	}

	/**
	 * Tells install.py to fetch more voices than the two it always has: by the code of the
	 * language for its default voice, else by the name of the model. Only codes and names
	 * from the fixed lists get into the command.
	 *
	 * @param RenderJob $job Job.
	 */
	private static function voice_argument( RenderJob $job ): string {
		$default = Voices::DEFAULTS[ $job->language ] ?? '';
		$names   = array();
		foreach ( $job->people() as $person ) {
			$voice = self::voice( $job->language, $person );
			$voice = '' === $voice ? $default : $voice;
			if ( ! in_array( $voice, array( '', Voices::DEFAULTS['de'], Voices::DEFAULTS['en'] ), true ) ) {
				$names[] = $voice === $default ? $job->language : Voices::model( $voice );
			}
		}
		return $names ? ' ' . implode( ' ', array_unique( $names ) ) : '';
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
	 * The job.json: what the scripts would reject is shortened or left out.
	 *
	 * @param RenderJob $job Job.
	 * @return array<string,mixed>
	 */
	private static function job_data( RenderJob $job ): array {
		$data                       = $job->to_array();
		$data['title']              = mb_substr( $job->title, 0, 200 );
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
	 * The render scripts.
	 */
	private function package(): Package {
		$this->package ??= Package::locate();
		return $this->package;
	}
}
