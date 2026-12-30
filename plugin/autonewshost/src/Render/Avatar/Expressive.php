<?php
/**
 * An avatar service whose speech can be faster, higher or in another mood.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

defined( 'ABSPATH' ) || exit;

/**
 * Optional for a SoundDriver. Without it speak() is used and every voice sounds as it is.
 */
interface Expressive {

	/**
	 * What can be set. Speed 1, pitch 0 and the mood "neutral" are the voice as it is.
	 *
	 * @return array{speed:array{0:float,1:float},pitch:array{0:int,1:int},emotions:string[]} Lowest and highest value.
	 */
	public function voice_limits(): array;

	/**
	 * Orders the sound (MP3) of a text, as SoundDriver::speak() does.
	 *
	 * @param string                                          $text     Text.
	 * @param string                                          $language Language code.
	 * @param string                                          $voice    One of speech()['voices'].
	 * @param array{speed?:float,pitch?:int,emotion?:string} $settings Only what differs from the voice as it is.
	 * @param string                                          $key      Key of the account.
	 * @return string Id of the order, not empty.
	 */
	public function speak_as( string $text, string $language, string $voice, array $settings, string $key ): string;
}
