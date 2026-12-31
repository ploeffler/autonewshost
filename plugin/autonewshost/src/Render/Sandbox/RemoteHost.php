<?php
/**
 * The programs of the sandbox, as the cutting tools see them.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Render\Local\Host;

defined( 'ABSPATH' ) || exit;

/**
 * Only for calls that go into a Recorder: nothing of this is started on this server.
 */
final class RemoteHost extends Host {

	public function ffmpeg(): string {
		return 'ffmpeg';
	}

	/**
	 * Any file that is there: the recorder leaves the font to the sandbox.
	 */
	public function font(): string {
		return __FILE__;
	}

	public function features(): array {
		return array(
			'video' => true,
			'mp3'   => true,
		);
	}
}
