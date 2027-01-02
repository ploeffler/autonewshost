<?php
/**
 * Avatar service that takes a finished sound, for tests; no network.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

use Autonewshost\Render\Avatar\Request;
use Autonewshost\Render\Avatar\SoundDriver;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;

require_once __DIR__ . '/FastFilm.php';

/**
 * Makes a video per order, as long as its sound: the start picture, as nothing a camera sees
 * stands still. Class Quality finds nothing wrong with it.
 *
 * Unless a test says otherwise the picture comes from FastFilm and only the sound is muxed in,
 * so a test that never looks at the picture does not encode one. real() renders the picture for
 * the tests that judge the finished film, small and without grain. Only like_the_service() makes
 * the material the service itself sends: grain, thirty frames a second, the size that was asked
 * for. Both live here, in the tests: the plugin has no switch for it.
 */
class MockSoundDriver implements SoundDriver {

	public const MODEL = 'mock-15';

	/** Whether the picture is really rendered, for the tests that look at it. */
	public bool $real = false;

	/** Whether the film is the service's own material: grain, thirty frames, the size that was asked for. */
	public bool $service_material = false;

	public function real(): self {
		$this->real = true;
		return $this;
	}

	/**
	 * Asks for the material the service itself sends, for the tests that need grain or the full
	 * size: the video service does not render without grain.
	 */
	public function like_the_service(): self {
		$this->real             = true;
		$this->service_material = true;
		return $this;
	}

	/** @var array<string,Request> Orders of videos. */
	public array $videos = array();

	/** @var array<string,array{0:string,1:string}> Orders of sounds: text and voice. */
	public array $sounds = array();

	/** @var string[] */
	public array $cancelled = array();

	/** @var string[] Orders the service is still working on. */
	public array $busy = array();

	/** @var array<string,string> Orders that fail, with the message. */
	public array $broken = array();

	/** @var array<string,string> Videos that are no good: black, frozen, flicker, short, other (sound), late (sound) or silent. */
	public array $faults = array();

	/** Thrown by every order of a sound. */
	public ?\Throwable $mute = null;

	/** Thrown by the next order of a video. */
	public ?\Throwable $refuses = null;

	/** Called before an order of a video is taken. */
	public ?\Closure $before = null;

	public bool $all_busy = false;

	public int $downloads = 0;

	/** @var string[] Size of the videos, one after the other. */
	public array $sizes = array( '320x180' );

	public function id(): string {
		return 'mock-sound';
	}

	public function label(): string {
		return 'Mock';
	}

	public function privacy_url(): string {
		return 'https://example.org/privacy';
	}

	public function models(): array {
		return array(
			self::MODEL => array(
				'label'          => 'Mock 15',
				'usd_per_minute' => 6.0,
				'max_seconds'    => 15,
				'max_known'      => true,
			),
		);
	}

	public function speech(): array {
		return array(
			'voices'       => array(
				'Paid_A' => 'Paid A',
				'Paid_B' => 'Paid B',
				'Paid_C' => 'Paid C',
			),
			'usd_per_1000' => 0.1,
		);
	}

	public function prices_from(): string {
		return '2026-12-29';
	}

	public function speak( string $text, string $language, string $voice, string $key ): string {
		if ( $this->mute ) {
			throw $this->mute;
		}
		$id                  = 'sound-' . ( count( $this->sounds ) + 1 );
		$this->sounds[ $id ] = array( $text, $voice );
		return $id;
	}

	public function submit( Request $request, string $key ): string {
		if ( $this->before ) {
			( $this->before )( $request );
		}
		if ( $this->refuses ) {
			$error         = $this->refuses;
			$this->refuses = null;
			throw $error;
		}
		$id                  = 'video-' . ( count( $this->videos ) + 1 );
		$this->videos[ $id ] = $request;
		return $id;
	}

	public function poll( string $remote, string $key ): Status {
		if ( isset( $this->broken[ $remote ] ) ) {
			return new Status( Status::FAILED, 0, $this->broken[ $remote ] );
		}
		return new Status( $this->all_busy || in_array( $remote, $this->busy, true ) ? Status::RUNNING : Status::DONE, 50 );
	}

	public function download( string $remote, string $key, string $path ): void {
		++$this->downloads;
		$ffmpeg = array( ( new Host() )->ffmpeg(), '-y', '-loglevel', 'error' );
		if ( isset( $this->sounds[ $remote ] ) ) {
			// 40 characters in a second, as fake-piper.php.
			copy( FastFilm::tone( strlen( $this->sounds[ $remote ][0] ) / 40 ), $path );
			return;
		}
		if ( ! $this->real ) {
			$this->hand_out( $remote, $path );
			return;
		}
		$request = $this->videos[ $remote ];
		$fault   = $this->faults[ $remote ] ?? '';
		$size    = $this->sizes[ ( (int) substr( $remote, 6 ) - 1 ) % count( $this->sizes ) ];
		// The service's own material, or a picture for a test: small, without grain, quickly made.
		$material = $this->service_material;
		$size     = $material ? $size : FastFilm::small( $size );
		$moving   = ! $material && 'frozen' !== $fault;
		$sound    = 'other' !== $fault && is_file( $request->sound ) ? array( '-i', $request->sound ) : array( '-f', 'lavfi', '-i', 'aevalsrc=0.5*sin(2000*t)*gt(sin(5*t+t*t)\\,0):s=16000' );
		$before   = array(
			'scale=' . str_replace( 'x', ':', $size ),
			'setsar=1',
		);
		$filters  = array(
			...$before,
			...( $material && 'frozen' !== $fault ? array( 'noise=alls=12:allf=t' ) : array() ),
			...FastFilm::faults( $fault ),
		);
		$inputs   = array( '-loop', '1', '-framerate', (string) ( $material ? 30 : FastFilm::RATE ), '-i', $request->start_picture, ...$sound );
		$graph    = array( '-vf', implode( ',', $filters ), '-map', '0:v' );
		if ( $moving ) {
			// The dot is a second picture: only there is the time of the frame at hand here.
			$inputs = array( ...$inputs, ...FastFilm::dot() );
			$graph  = array( '-filter_complex', '[0:v]' . implode( ',', $before ) . '[bg];[bg][2:v]' . FastFilm::moving() . ',' . implode( ',', FastFilm::faults( $fault ) ) . '[v]', '-map', '[v]' );
		}
		( new Process() )->run(
			array(
				...$ffmpeg,
				...$inputs,
				...$graph,
				...( 'silent' === $fault ? array( '-an' ) : array( '-map', '1:a', '-af', 'late' === $fault ? 'adelay=500:all=1,apad' : 'apad' ) ),
				// Services round the length up.
				...array( '-t', (string) ( $request->seconds + ( 'short' === $fault ? -1.0 : 0.4 ) ) ),
				...( $material ? array() : array( '-preset', 'ultrafast', '-crf', '30' ) ),
				$path,
			),
			60
		);
	}

	/**
	 * Hands out a film of FastFilm and muxes the sound in, without encoding the picture.
	 *
	 * @param string $remote Order of a video.
	 * @param string $path   Where the film goes.
	 */
	private function hand_out( string $remote, string $path ): void {
		$request = $this->videos[ $remote ];
		$fault   = $this->faults[ $remote ] ?? '';
		$size    = $this->sizes[ ( (int) substr( $remote, 6 ) - 1 ) % count( $this->sizes ) ];
		$seconds = $request->seconds + ( 'short' === $fault ? -1.0 : 0.4 );
		$sound   = 'other' !== $fault && is_file( $request->sound ) ? $request->sound : '';
		FastFilm::mux(
			FastFilm::film( $request->start_picture, $seconds, $size, $fault ),
			$sound,
			$seconds,
			$path,
			'late' === $fault ? 'adelay=500:all=1,apad' : 'apad',
			'silent' === $fault
		);
	}

	public function cancel( string $remote, string $key ): void {
		$this->cancelled[] = $remote;
	}
}
