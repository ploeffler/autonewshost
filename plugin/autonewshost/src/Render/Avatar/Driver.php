<?php
/**
 * Contract of an external avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Render\Core\Status;

defined( 'ABSPATH' ) || exit;

/**
 * One external service that turns a script into a video of a speaking presenter. Drivers
 * are added with the filter `anh_avatar_drivers`; the plugin brings one for fal.ai. A service
 * that needs a finished sound file implements SoundDriver instead.
 *
 * The key is handed to every call and is never stored by a driver. submit(), poll() and
 * download() throw Render\Core\RenderLimit to wait and Render\Core\RenderException (or
 * anything else) to count a failed attempt. Network calls use the WordPress HTTP API.
 */
interface Driver {

	/**
	 * Short stable id (letters, digits, "_", "-"; at most 40).
	 */
	public function id(): string;

	/**
	 * Name shown to the operator.
	 */
	public function label(): string;

	/**
	 * Privacy policy of the service.
	 */
	public function privacy_url(): string;

	/**
	 * Orders a video.
	 *
	 * @param Request $request What to make.
	 * @param string  $key     Key of the account.
	 * @return string Id of the order at the service, not empty.
	 */
	public function submit( Request $request, string $key ): string;

	/**
	 * State of an order.
	 *
	 * @param string $remote Result of submit().
	 * @param string $key    Key of the account.
	 */
	public function poll( string $remote, string $key ): Status;

	/**
	 * Writes the finished video (MP4) into a file.
	 *
	 * @param string $remote Result of submit().
	 * @param string $key    Key of the account.
	 * @param string $path   File to write.
	 */
	public function download( string $remote, string $key, string $path ): void;

	/**
	 * Stops an order. Best effort.
	 *
	 * @param string $remote Result of submit().
	 * @param string $key    Key of the account.
	 */
	public function cancel( string $remote, string $key ): void;
}
