<?php
/**
 * The pose of the person and the picture of the room a start picture is made with.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Startbild;

use Autonewshost\Studio\Repository as Studios;

defined( 'ABSPATH' ) || exit;

/**
 * The show has a choice for the scenes with a desk (Settings), each picture may have its own
 * (Pictures). Without any choice every prompt and every state is as if there were none.
 */
final class Poses {

	/**
	 * Pose of the scene, the one nobody has to choose.
	 */
	public const SCENE = 'scene';

	/**
	 * Own words of a person.
	 */
	public const OWN = 'own';

	/**
	 * Body posture taken over from a picture the person chooses (#460, A8).
	 */
	public const PICTURE = 'picture';

	public const KEYS = array( self::SCENE, 'standing', 'beside', 'chair', 'close', self::OWN, self::PICTURE );

	public const MAX_OWN = 200;

	/**
	 * Scenes the choice of the show is for. In the others the pose belongs to the scene.
	 */
	public const DESK_SCENES = array( 'total', 'desk', 'screen', 'pair', 'breaking' );

	/**
	 * Poses for which desk and table of the scene's picture are left out.
	 */
	private const NO_DESK = array( 'standing', 'beside', 'chair' );

	/**
	 * Written for a model, so not translated. None of them names a desk.
	 */
	private const TEXTS = array(
		'standing'    => 'standing upright, seen from the front, from the head to about the hips, the floor around is free and nothing stands in front of the person',
		'beside'      => 'standing next to the large screen, turned slightly towards the camera, from the head to about the hips, the screen stays visible and nothing stands in front of the person',
		'chair'       => 'seated upright in an armchair, turned slightly, medium shot, nothing stands in front of the person; add an armchair if the studio has none',
		'close'       => 'close view of head and shoulders, the studio behind out of focus',
		self::PICTURE => 'the same body posture as the person in image 3, in the same framing',
	);

	private const PAIR = '; the person is at one side of the picture and the other half stays empty';

	/**
	 * What applies to one picture.
	 *
	 * @param array<string,mixed> $settings Result of Settings::get().
	 * @param string              $scene    Scene.
	 * @param array<string,mixed> $cell     Entry of the picture: pose, own, nodesk, room and pose_image; left
	 *                                      out or empty means as the show says.
	 * @return array{pose:string,own:string,nodesk:bool,room:string,picture:int} `room`: slot of the studio,
	 *                                      empty for the picture of the scene. `picture`: attachment the
	 *                                      posture comes from, 0 for none.
	 */
	public static function of( array $settings, string $scene, array $cell ): array {
		$desk = in_array( $scene, self::DESK_SCENES, true );
		$pose = (string) ( $cell['pose'] ?? '' );
		$from = $cell;
		if ( '' === $pose ) {
			$pose = $desk ? (string) $settings['pose'] : self::SCENE;
			$from = $settings;
		}
		$room = (string) ( $cell['room'] ?? '' );
		if ( '' === $room ) {
			$room = $desk ? (string) $settings['room'] : '';
		}
		$own     = self::OWN === $pose ? (string) ( $from['own'] ?? '' ) : '';
		$picture = self::PICTURE === $pose ? (int) ( $from['pose_image'] ?? 0 ) : 0;
		if ( ! in_array( $pose, self::KEYS, true ) || ( self::OWN === $pose && '' === $own ) || ( self::PICTURE === $pose && $picture <= 0 ) ) {
			$pose    = self::SCENE;
			$picture = 0;
		}
		return array(
			'pose'    => $pose,
			'own'     => $own,
			'nodesk'  => self::OWN === $pose ? ! empty( $from['nodesk'] ) : in_array( $pose, self::NO_DESK, true ),
			'room'    => self::SCENE === $room ? '' : $room,
			'picture' => $picture,
		);
	}

	/**
	 * What the prompt says about a chosen pose.
	 *
	 * @param array{pose:string,own:string,nodesk:bool,picture:int} $choice Result of of().
	 * @param string                                               $scene  Scene.
	 * @param bool                                                 $pair   Whether two presenters are in the
	 *                                                                     picture: then both places are taken.
	 * @return array{text:string,nodesk:bool,picture:int}|null Null for the pose of the scene.
	 */
	public static function words( array $choice, string $scene, bool $pair = false ): ?array {
		if ( self::SCENE === $choice['pose'] ) {
			return null;
		}
		$text = self::OWN === $choice['pose'] ? rtrim( $choice['own'], ' .' ) : self::TEXTS[ $choice['pose'] ];
		return array(
			'text'    => $text . ( 'pair' === $scene && ! $pair ? self::PAIR : '' ),
			'nodesk'  => $choice['nodesk'],
			'picture' => (int) ( $choice['picture'] ?? 0 ),
		);
	}

	/**
	 * The picture that becomes the last template, or 0 where it would repeat one of the others.
	 *
	 * @param array{text:string,nodesk:bool,picture?:int}|null $pose     Result of words().
	 * @param int                                              ...$taken Pictures the prompt uses already.
	 */
	public static function picture_for( ?array $pose, int ...$taken ): int {
		$picture = (int) ( $pose['picture'] ?? 0 );
		// fal drops repeated templates, and a template that is gone is no posture.
		if ( $picture <= 0 || ! wp_attachment_is_image( $picture ) || in_array( $picture, $taken, true ) ) {
			return 0;
		}
		return $picture;
	}

	/**
	 * The picture that becomes image 3, or 0 where the templates of the state leave no third one.
	 *
	 * @param array{text:string,nodesk:bool,picture?:int}|null $pose  Result of words().
	 * @param array<string,mixed>                              $state Result of Material::state().
	 */
	public static function third( ?array $pose, array $state ): int {
		return self::picture_for( $pose, (int) ( $state['picture'] ?? 0 ), (int) ( $state['scene'] ?? 0 ) );
	}

	/**
	 * What is kept of a pose with a picture. A text without the building block for the scene
	 * does not use the choice.
	 *
	 * @param array{pose:string,own:string,nodesk:bool,picture:int} $choice Result of of().
	 * @param string                                               $text   Own description of the picture, empty for the usual one.
	 * @return string Empty for the pose of the scene.
	 */
	public static function mark( array $choice, string $text ): string {
		if ( self::SCENE === $choice['pose'] || ( '' !== $text && ! Prompts::uses_scene( $text ) ) ) {
			return '';
		}
		return md5( (string) wp_json_encode( array( $choice['pose'], $choice['own'], $choice['nodesk'], (int) ( $choice['picture'] ?? 0 ) ) ) );
	}

	/**
	 * Pictures of a studio that can stand for the room.
	 *
	 * @param int $studio Studio.
	 * @return array<string,int> Attachment by slot.
	 */
	public static function rooms( int $studio ): array {
		$data   = $studio > 0 ? Studios::get( $studio ) : array();
		$images = $data ? array( 'background' => $data['media']['background']['id'] ?? 0 ) : array();
		foreach ( $data ? Studios::SCENES : array() as $scene ) {
			$images[ $scene ] = $data['scenes'][ $scene ]['id'] ?? 0;
		}
		return array_map( 'intval', array_filter( $images, static fn( $image ): bool => $image && wp_attachment_is_image( (int) $image ) ) );
	}

	/**
	 * Checks what a person has chosen.
	 *
	 * @param array<string,mixed> $input   pose, own, nodesk, room, pose_image, pose_source; what is left out is not returned.
	 * @param int                 $studio  Studio of the show.
	 * @param bool                $of_show Whether it is the choice of the show: then there is
	 *                                     nothing it could follow.
	 * @param array<string,mixed> $stored  What is stored now.
	 * @return array<string,mixed>|\WP_Error Values to store.
	 */
	public static function check( array $input, int $studio, bool $of_show, array $stored ) {
		$values = array();
		if ( isset( $input['pose'] ) ) {
			$pose = sanitize_key( is_string( $input['pose'] ) ? $input['pose'] : '?' );
			if ( $of_show && '' === $pose ) {
				$pose = self::SCENE;
			}
			if ( '' !== $pose && ! in_array( $pose, self::KEYS, true ) ) {
				return self::error( __( 'There is no such pose.', 'autonewshost' ) );
			}
			if ( $of_show && self::PICTURE === $pose ) {
				return self::error( __( 'A posture from a picture belongs to one picture, not to the whole show.', 'autonewshost' ) );
			}
			$values['pose'] = $pose;
		}
		if ( isset( $input['own'] ) ) {
			$values['own'] = trim( sanitize_text_field( is_string( $input['own'] ) ? $input['own'] : '' ) );
			if ( mb_strlen( $values['own'] ) > self::MAX_OWN ) {
				/* translators: %d: number of characters. */
				return self::error( sprintf( __( 'The pose must not be longer than %d characters.', 'autonewshost' ), self::MAX_OWN ) );
			}
		}
		if ( isset( $input['pose_image'] ) ) {
			$values['pose_image'] = absint( $input['pose_image'] );
		}
		if ( isset( $input['pose_source'] ) ) {
			$source = sanitize_key( is_string( $input['pose_source'] ) ? $input['pose_source'] : '' );
			if ( '' !== $source && ! in_array( $source, array( Shelf::START, Shelf::STUDIO, Shelf::MEDIA ), true ) ) {
				return self::error( __( 'There is no such source of pictures.', 'autonewshost' ) );
			}
			$values['pose_source'] = $source;
		}
		if ( isset( $input['nodesk'] ) ) {
			$values['nodesk'] = filter_var( $input['nodesk'], FILTER_VALIDATE_BOOLEAN );
		}
		if ( isset( $input['room'] ) ) {
			$room = sanitize_key( is_string( $input['room'] ) ? $input['room'] : '?' );
			if ( $of_show && self::SCENE === $room ) {
				$room = '';
			}
			// A choice that was stored before may stay, also when its picture is gone.
			if ( '' !== $room && self::SCENE !== $room && ( $stored['room'] ?? '' ) !== $room && ! isset( self::rooms( $studio )[ $room ] ) ) {
				return self::error( __( 'The studio has no such picture.', 'autonewshost' ) );
			}
			$values['room'] = $room;
		}
		$next = $values + $stored;
		if ( isset( $values['pose'] ) && self::OWN === $values['pose'] && '' === (string) ( $next['own'] ?? '' ) ) {
			return self::error( __( 'Describe the pose in your own words.', 'autonewshost' ) );
		}
		if ( self::PICTURE === (string) ( $next['pose'] ?? self::SCENE ) && (int) ( $next['pose_image'] ?? 0 ) <= 0 ) {
			return self::error( __( 'Choose the picture the posture comes from.', 'autonewshost' ) );
		}
		return $values;
	}

	/**
	 * A refusal of an input.
	 *
	 * @param string $message Message.
	 */
	private static function error( string $message ): \WP_Error {
		return \Autonewshost\Admin\NewsroomGuard::invalid( array( $message ) );
	}
}
