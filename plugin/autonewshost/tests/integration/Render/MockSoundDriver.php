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

/**
 * Makes a video per order, as long as its sound: the start picture with some noise, as nothing
 * a camera sees stands still. Class Quality finds nothing wrong with it.
 */
class MockSoundDriver implements SoundDriver {

	public const MODEL = 'mock-15';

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
			( new Process() )->run( array( ...$ffmpeg, '-f', 'lavfi', '-i', 'sine', '-t', (string) ( strlen( $this->sounds[ $remote ][0] ) / 40 ), $path ), 60 );
			return;
		}
		$request = $this->videos[ $remote ];
		$fault   = $this->faults[ $remote ] ?? '';
		$size    = $this->sizes[ ( (int) substr( $remote, 6 ) - 1 ) % count( $this->sizes ) ];
		$sound   = 'other' !== $fault && is_file( $request->sound ) ? array( '-i', $request->sound ) : array( '-f', 'lavfi', '-i', 'aevalsrc=0.5*sin(2000*t)*gt(sin(5*t+t*t)\\,0):s=16000' );
		$filters = array(
			'scale=' . str_replace( 'x', ':', $size ),
			'setsar=1',
			...( 'frozen' === $fault ? array() : array( 'noise=alls=12:allf=t' ) ),
			...( 'black' === $fault ? array( "drawbox=c=black:t=fill:enable='gt(t,1)'" ) : array() ),
			...( 'flicker' === $fault ? array( "drawbox=c=white:t=fill:enable='lt(mod(n,4),2)'" ) : array() ),
			'format=yuv420p',
		);
		( new Process() )->run(
			array(
				...$ffmpeg,
				...array( '-loop', '1', '-framerate', '30', '-i', $request->start_picture ),
				...$sound,
				...( 'silent' === $fault ? array( '-an' ) : array( '-af', 'late' === $fault ? 'adelay=500:all=1,apad' : 'apad' ) ),
				// Services round the length up.
				...array( '-t', (string) ( $request->seconds + ( 'short' === $fault ? -1.0 : 0.4 ) ), '-vf', implode( ',', $filters ), $path ),
			),
			60
		);
	}

	public function cancel( string $remote, string $key ): void {
		$this->cancelled[] = $remote;
	}
}
