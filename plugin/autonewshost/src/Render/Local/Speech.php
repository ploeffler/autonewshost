<?php
/**
 * Contract of a speech output.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;

defined( 'ABSPATH' ) || exit;

/**
 * The default is Piper on this server. The filter `anh_local_speech` puts another one in
 * its place, e.g. a text-to-speech service; keys and limits are its own business and
 * never part of this plugin.
 */
interface Speech {

	/**
	 * Why it cannot speak now, empty if it can. Must be cheap.
	 */
	public function unavailable_reason(): string;

	/**
	 * Writes one spoken sentence as 16 bit PCM WAV file. All files of an episode need
	 * the same sample rate and number of channels.
	 *
	 * @param string $text     Sentence.
	 * @param string $language de or en.
	 * @param string $voice    Voice of the presenter, may be empty or unknown.
	 * @param string $target   File to write.
	 * @param int    $timeout  Seconds.
	 * @throws RenderException|RenderLimit If it fails or has to wait.
	 */
	public function synthesize( string $text, string $language, string $voice, string $target, int $timeout ): void;
}
