<?php
/**
 * Marker of a service whose sound is raw PCM.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

defined( 'ABSPATH' ) || exit;

/**
 * speak() orders 16 bit PCM, one channel, RATE samples per second, not MP3. It needs no
 * program on this server to become a WAV file.
 */
interface PcmSpeech {

	public const RATE = 24000;
}
