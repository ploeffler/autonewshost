<?php
/**
 * Where the person sits or stands in a scene of the studio.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Startbild;

use Autonewshost\Admin\NewsroomGuard;

defined( 'ABSPATH' ) || exit;

/**
 * The show has a choice for the scenes with a desk (Settings), each picture may have its own
 * (Pictures), as with the pose. Without any choice every prompt and every state is as if there
 * were none. A picture with two presenters keeps the fixed places of #463.
 */
final class Places {

	/**
	 * The place of the scene, the one nobody has to choose.
	 */
	public const SCENE = 'scene';

	public const LEFT   = 'left';
	public const CENTER = 'center';
	public const RIGHT  = 'right';

	public const KEYS = array( self::SCENE, self::LEFT, self::CENTER, self::RIGHT );

	/**
	 * Scenes the choice of the show is for. In the others the place belongs to the scene.
	 */
	public const SCENES = array( 'total', 'desk', 'screen', 'breaking' );

	/**
	 * Written for a model, so not translated. Seen from the viewer.
	 */
	private const TEXTS = array(
		self::LEFT   => 'The person is on the left half of the picture, seen from the viewer.',
		self::CENTER => 'The person is in the middle of the picture, seen from the viewer.',
		self::RIGHT  => 'The person is on the right half of the picture, seen from the viewer.',
	);

	/**
	 * The part of the scene "screen" that a place in the middle contradicts, and what stands
	 * there instead. The screen stays visible in both.
	 */
	private const SIDEWAYS = 'a little to the side so that the large screen stays visible';
	private const MIDDLE   = 'in the middle so that the large screen stays visible beside the person';

	/**
	 * What applies to one picture.
	 *
	 * @param array<string,mixed> $settings Result of Settings::get().
	 * @param string              $scene    Scene.
	 * @param array<string,mixed> $cell     Entry of the picture: place; left out or empty means as the show says.
	 * @return string One of KEYS, SCENE for the place of the scene.
	 */
	public static function of( array $settings, string $scene, array $cell ): string {
		$usual = in_array( $scene, self::SCENES, true ) ? (string) ( $settings['place'] ?? self::SCENE ) : self::SCENE;
		$place = (string) ( $cell['place'] ?? '' );
		if ( '' === $place ) {
			$place = $usual;
		}
		return in_array( $place, self::KEYS, true ) ? $place : self::SCENE;
	}

	/**
	 * What the prompt says about a chosen place.
	 *
	 * @param string $place Result of of().
	 * @return string Empty for the place of the scene.
	 */
	public static function words( string $place ): string {
		return self::TEXTS[ $place ] ?? '';
	}

	/**
	 * The pose of the scene "screen" without the sideways that a place in the middle contradicts.
	 *
	 * @param string $text Pose of the scene.
	 */
	public static function without_sideways( string $text ): string {
		return str_replace( self::SIDEWAYS, self::MIDDLE, $text );
	}

	/**
	 * What is kept of a place. A text without the building block for the scene does not use the
	 * choice, and a picture in 9:16 has no place.
	 *
	 * @param string $place  Result of of().
	 * @param string $text   Own description of the picture, empty for the usual one.
	 * @param string $format One of Settings::FORMATS.
	 * @return string Empty for the place of the scene.
	 */
	public static function mark( string $place, string $text, string $format ): string {
		if ( self::SCENE === $place || Settings::PORTRAIT === $format || ( '' !== $text && ! Prompts::uses_scene( $text ) ) ) {
			return '';
		}
		return md5( $place );
	}

	/**
	 * Checks what a person has chosen.
	 *
	 * @param array<string,mixed> $input   place; what is left out is not returned.
	 * @param bool                $of_show Whether it is the choice of the show.
	 * @return array<string,mixed>|\WP_Error Values to store.
	 */
	public static function check( array $input, bool $of_show ) {
		if ( ! isset( $input['place'] ) ) {
			return array();
		}
		$place = sanitize_key( is_string( $input['place'] ) ? $input['place'] : '?' );
		if ( $of_show && '' === $place ) {
			$place = self::SCENE;
		}
		if ( '' !== $place && ! in_array( $place, self::KEYS, true ) ) {
			return NewsroomGuard::invalid( array( __( 'There is no such place in the scene.', 'autonewshost' ) ) );
		}
		return array( 'place' => $place );
	}
}
