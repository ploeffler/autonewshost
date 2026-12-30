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
 * Makes a plain video per order, as long as its sound, in the colour of the start picture.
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
		$size    = $this->sizes[ ( (int) substr( $remote, 6 ) - 1 ) % count( $this->sizes ) ];
		( new Process() )->run(
			array(
				...$ffmpeg,
				...array( '-loop', '1', '-framerate', '30', '-i', $request->start_picture, '-f', 'lavfi', '-i', 'sine=f=300' ),
				// Services round the length up.
				...array( '-t', (string) ( $request->seconds + 0.4 ), '-vf', 'scale=' . str_replace( 'x', ':', $size ) . ',setsar=1,format=yuv420p', $path ),
			),
			60
		);
	}

	public function cancel( string $remote, string $key ): void {
		$this->cancelled[] = $remote;
	}
}
