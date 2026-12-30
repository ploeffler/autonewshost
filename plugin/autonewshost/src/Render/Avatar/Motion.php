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
 * movement and expression. It is English, as the models expect. A staff member may have
 * directions of their own for that; the rules on mouth, camera and picture always stay.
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
	 * Post meta of a staff member: how this person moves and looks, in English.
	 */
	public const META = 'anh_motion_prompt';

	private const MAX_OWN = 600;
	private const USUAL   = 'Calm, trustworthy expression, natural blinking, subtle head movement, small nods on emphasis.';

	/**
	 * The directions of a staff member, empty if there are none.
	 *
	 * @param int $id Staff id.
	 */
	public static function of( int $id ): string {
		$text = $id > 0 ? get_post_meta( $id, self::META, true ) : '';
		return is_string( $text ) ? self::own( $text ) : '';
	}

	/**
	 * Directions on one line, of limited length and ending like a sentence.
	 *
	 * @param string $text Text.
	 */
	private static function own( string $text ): string {
		$text = trim( mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) ), 0, self::MAX_OWN ) );
		return '' === $text || preg_match( '/[.!?]$/', $text ) ? $text : $text . '.';
	}

	/**
	 * Prompt for one video.
	 *
	 * @param string $language Language code.
	 * @param string $own      Expression and movement of this person, see of(); empty for the usual ones.
	 */
	public static function prompt( string $language, string $own = '' ): string {
		$own  = self::own( $own );
		$name = self::LANGUAGES[ $language ] ?? '';
		return self::PERSON . ' speaks directly to camera' . ( '' === $name ? '' : ' in ' . $name ) . ', in precise lip sync to the soundtrack. '
			. 'Clearly articulated mouth shapes from the first to the last word; lips close naturally in pauses and when the speech ends. '
			. 'The mouth stays fully visible at all times. ' . ( '' === $own ? self::USUAL : $own ) . ' '
			. 'Static locked-off camera, unchanged framing. Face, hair, outfit, desk and studio stay exactly as in the picture. '
			. 'Continuous single take, no music, no on-screen text.';
	}
}
