<?php
/**
 * Avatar service for tests; no network.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

use Autonewshost\Render\Avatar\Driver;
use Autonewshost\Render\Avatar\Request;
use Autonewshost\Render\Core\Status;

/**
 * Records the calls and hands out the video the test has made.
 */
class MockAvatarDriver implements Driver {

	/** @var Request[] */
	public array $requests = array();

	/** @var string[] */
	public array $cancelled = array();

	public ?\Throwable $refuses = null;

	public string $video = '';

	public function id(): string {
		return 'mock';
	}

	public function label(): string {
		return 'Mock service';
	}

	public function privacy_url(): string {
		return 'https://example.org/privacy';
	}

	public function submit( Request $request, string $key ): string {
		if ( $this->refuses ) {
			throw $this->refuses;
		}
		$this->requests[] = $request;
		return 'order-' . count( $this->requests );
	}

	public function poll( string $remote, string $key ): Status {
		return new Status( Status::DONE, 100, 'done with ' . $key );
	}

	public function download( string $remote, string $key, string $path ): void {
		copy( $this->video, $path );
	}

	public function cancel( string $remote, string $key ): void {
		$this->cancelled[] = $remote;
	}
}
