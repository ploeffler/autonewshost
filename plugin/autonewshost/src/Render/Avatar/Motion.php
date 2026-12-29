<?php
/**
 * What a video model is told about how somebody speaks.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

defined( 'ABSPATH' ) || exit;

/**
 * Looks come from the picture and the voice from the sound, so the prompt only directs
 * movement and expression. It is English, as the models expect.
 */
final class Motion {

	/**
	 * Who the prompt is about; drivers may replace it by the words of their model.
	 */
	public const PERSON = 'The news anchor';

	public const LANGUAGES = array(
		'de' => 'German',
		'en' => 'English',
	);

	/**
	 * Prompt for one video.
	 *
	 * @param string $language Language code.
	 */
	public static function prompt( string $language ): string {
		$name = self::LANGUAGES[ $language ] ?? '';
		return self::PERSON . ' speaks directly to camera' . ( '' === $name ? '' : ' in ' . $name ) . ', in precise lip sync to the soundtrack. '
			. 'Clearly articulated mouth shapes from the first to the last word; lips close naturally in pauses and when the speech ends. '
			. 'The mouth stays fully visible at all times. Calm, trustworthy expression, natural blinking, subtle head movement, small nods on emphasis. '
			. 'Static locked-off camera, unchanged framing. Face, hair, outfit, desk and studio stay exactly as in the picture. '
			. 'Continuous single take, no music, no on-screen text.';
	}
}
