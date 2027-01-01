<?php
/**
 * Texts for start pictures, with building blocks such as @person.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Startbild;

use Autonewshost\Studio\Kind;
use Autonewshost\Studio\Room;
use Autonewshost\Style\Prompt;
use Autonewshost\Style\Styles;

defined( 'ABSPATH' ) || exit;

/**
 * The person writes one text; the building blocks are replaced here, because models understand
 * "image 1" and not "@person". What must hold for every picture and the bans of the station are
 * added to every text. Names of people are not sent. Written for a model, so not translated.
 */
final class Prompts {

	/**
	 * Text of a picture as long as nobody has written another one.
	 */
	public const TEXT = 'Place @person in @studio. Pose and framing: @scene.';

	/**
	 * The same for a picture that shows two presenters together.
	 */
	public const TEXT_PAIR = 'Place @person and @partner in @studio. Pose and framing: @scene.';

	public const MAX_TEXT = 1000;
	public const MAX_FIX  = 300;

	/**
	 * Building blocks with other spellings.
	 */
	public const BLOCKS = array( 'person', 'studio', 'scene' );

	/**
	 * Building blocks of a picture with two presenters together.
	 */
	public const BLOCKS_PAIR = array( 'person', 'partner', 'studio', 'scene' );

	private const ALIAS = array( 'szene' => 'scene' );

	private const BLOCK = '/(?<![\p{L}\p{N}_.])@([\p{L}\p{N}_]+)/u';

	/**
	 * Pose and framing for each scene.
	 */
	private const POSES = array(
		'total'    => 'seated at the desk, seen from the front with much of the studio around',
		'desk'     => 'seated at the desk, medium shot from the front, upper body and hands visible',
		'screen'   => 'seated at the desk, medium shot, a little to the side so that the large screen stays visible',
		'pair'     => 'seated at one side of the wide desk, medium shot, the other place stays empty',
		'talk'     => 'seated upright in one of the armchairs, turned slightly, medium shot, the other armchair stays empty',
		'round'    => 'seated at the round table, medium shot, the other chairs stay empty',
		'close'    => 'close view of head and shoulders, the studio behind out of focus',
		'breaking' => 'seated upright at the desk with a serious expression, medium shot from the front',
	);

	/**
	 * The same for two presenters who are shown together: both places are taken.
	 */
	private const PAIR_POSES = array(
		'total'    => 'both seated at the desk, seen from the front with much of the studio around',
		'desk'     => 'both seated at the desk side by side, medium shot from the front, upper bodies and hands visible',
		'screen'   => 'both seated at the desk side by side, medium shot, the large screen stays visible beside them',
		'pair'     => 'both seated at the wide desk, one at the left place and one at the right place, medium shot from the front',
		'talk'     => 'both seated in the two armchairs, one on the left and one on the right, turned slightly towards each other, medium shot',
		'round'    => 'both seated at the round table, one on the left and one on the right, medium shot',
		'close'    => 'close view of both heads and shoulders, one on the left and one on the right, the studio behind out of focus',
		'breaking' => 'both seated upright at the desk side by side, medium shot from the front',
	);

	private const TASK = 'Image 1 shows the person, image 2 shows the studio. Make one %1$s picture of this person in this studio, looking into the camera, mouth closed, face fully visible. %2$s';

	/**
	 * The same with a third picture that only shows a body posture.
	 */
	private const TASK_POSE = 'Image 1 shows the person, image 2 shows the studio, image 3 shows a body posture. Make one %1$s picture of this person in this studio, looking into the camera, mouth closed, face fully visible. %2$s';

	/**
	 * Two presenters in one picture: each from her or his own template, the studio as the third.
	 */
	private const TASK_PAIR = 'Image 1 shows the first person, image 2 shows the second person, image 3 shows the studio. Make one %1$s picture of exactly these two people in this studio, both looking into the camera, mouths closed, faces fully visible. %2$s';

	/**
	 * The same with a fourth picture that only shows a body posture.
	 */
	private const TASK_PAIR_POSE = 'Image 1 shows the first person, image 2 shows the second person, image 3 shows the studio, image 4 shows a body posture. Make one %1$s picture of exactly these two people in this studio, both looking into the camera, mouths closed, faces fully visible. %2$s';

	/**
	 * Where the two stand, so that it does not move from picture to picture.
	 */
	private const PLACES = 'The first person is on the left of the picture, the second person on the right. Both places stay the same in every picture of these two.';

	/**
	 * What image 3 is for and what it is never for.
	 */
	private const POSTURE = 'Image 3 serves for the posture only: take over how the body stands or sits and how the camera frames it. Never take over the face, the clothes or the room of image 3: face, hair and outfit stay as in image 1, the room as in image 2.';

	/**
	 * The same for two presenters: the studio is image 3, the posture image 4.
	 */
	private const POSTURE_PAIR = 'Image 4 serves for the posture only: take over how the body stands or sits and how the camera frames it, for both people. Never take over the face, the clothes or the room of image 4: faces, hair and outfits stay as in image 1 and image 2, the room as in image 3.';

	private const KEEP = 'Keep face, hair and outfit exactly as in image 1. Keep room, furniture, colours and light of the studio as in image 2. Match light, shadows and perspective. If a text below contradicts the images, the images count.';

	/**
	 * The same with two people: each face, hair and outfit comes from her or his own template.
	 */
	private const KEEP_PAIR = 'Keep face, hair and outfit of the first person exactly as in image 1, and of the second exactly as in image 2. Keep room, furniture, colours and light of the studio as in image 3. Match light, shadows and perspective. If a text below contradicts the images, the images count.';

	/**
	 * For a pose without a desk: the one thing of the studio that may go.
	 */
	private const KEEP_NO_DESK = 'Keep face, hair and outfit exactly as in image 1. Keep room, colours and light of the studio as in image 2, and its furniture with one exception: leave out every desk and table, even if image 2 shows one. Match light, shadows and perspective. If a text below contradicts the images, the images count.';

	private const KEEP_PAIR_NO_DESK = 'Keep face, hair and outfit of the first person exactly as in image 1, and of the second exactly as in image 2. Keep room, colours and light of the studio as in image 3, and its furniture with one exception: leave out every desk and table, even if image 3 shows one. Match light, shadows and perspective. If a text below contradicts the images, the images count.';

	/**
	 * The same with a visual style: the images say who and what is shown, the style how.
	 */
	private const RESTYLE = 'Show the person and the studio in the visual style given for each of them below, even if image 1 or image 2 looks different. As far as that style allows, the person stays recognisable by the facial features, hair and outfit of image 1, and the studio by the room and furniture of image 2. Match light, shadows and perspective. If a text below contradicts the images in anything but the visual style, the images count.';

	private const RESTYLE_NO_DESK = 'Show the person and the studio in the visual style given for each of them below, even if image 1 or image 2 looks different. As far as that style allows, the person stays recognisable by the facial features, hair and outfit of image 1, and the studio by the room and furniture of image 2, with one exception: leave out every desk and table, even if image 2 shows one. Match light, shadows and perspective. If a text below contradicts the images in anything but the visual style, the images count.';

	private const RESTYLE_PAIR = 'Show the two people and the studio in the visual style given for each of them below, even if one of the images looks different. As far as that style allows, the first person stays recognisable by the facial features, hair and outfit of image 1, the second by those of image 2, and the studio by the room and furniture of image 3. Match light, shadows and perspective. If a text below contradicts the images in anything but the visual style, the images count.';

	private const RESTYLE_PAIR_NO_DESK = 'Show the two people and the studio in the visual style given for each of them below, even if one of the images looks different. As far as that style allows, the first person stays recognisable by the facial features, hair and outfit of image 1, the second by those of image 2, and the studio by the room and furniture of image 3, with one exception: leave out every desk and table, even if image 3 shows one. Match light, shadows and perspective. If a text below contradicts the images in anything but the visual style, the images count.';

	private const ALWAYS      = 'Exactly one person. No text, no logos, no other people.';
	private const ALWAYS_PAIR = 'Exactly two people. No text, no logos, no other people.';
	private const PORTRAIT    = 'Vertical 9:16 picture: recompose the same studio and the same person for this shape. The whole head is in the lower half of the picture, clearly below the middle, and not at the lower edge. The upper half shows only calm, even studio background, because text is placed there.';
	private const FIX         = 'Image 1 is a finished picture of a presenter in a studio, image 2 shows the same person. Change only this in image 1: "%s". Keep everything else exactly as in image 1: person, outfit, pose, studio, light and framing. %s Looking into the camera, mouth closed.';

	/**
	 * The same for a finished picture of two presenters.
	 */
	private const FIX_PAIR   = 'Image 1 is a finished picture of two presenters in a studio, image 2 and image 3 show the two people. Change only this in image 1: "%1$s". Keep everything else exactly as in image 1: both people, their outfits and their places, the studio, light and framing. %2$s Both looking into the camera, mouths closed.';
	private const FACE       = 'The face stays that of image 2.';
	private const FACES_PAIR = 'The faces stay those of image 2 and image 3, the first person on the left, the second on the right.';

	/**
	 * The same with a visual style, so that the photo does not bring back its own look.
	 */
	private const STYLED_FACE = 'Keep the visual style of image 1; image 2 only tells whose facial features they are.';

	private const STYLED_FACES_PAIR = 'Keep the visual style of image 1; images 2 and 3 only tell whose facial features they are.';

	/**
	 * Building blocks in a text that do not exist.
	 *
	 * @param string        $text   Text.
	 * @param string[]|null $blocks Building blocks that are allowed, null for those of one person.
	 * @return string[] With the @.
	 */
	public static function unknown( string $text, ?array $blocks = null ): array {
		$blocks = $blocks ?? self::BLOCKS;
		preg_match_all( self::BLOCK, $text, $found );
		return array_values( array_unique( array_map( static fn( string $name ): string => '@' . $name, array_filter( $found[1], static fn( string $name ): bool => null === self::block( $name, $blocks ) ) ) ) );
	}

	/**
	 * Whether a text has the building block for scene and pose.
	 *
	 * @param string $text Text.
	 */
	public static function uses_scene( string $text ): bool {
		return in_array( 'scene', array_column( self::pieces( $text ), 'block' ), true );
	}

	/**
	 * A text cut into plain parts and building blocks, for the preview.
	 *
	 * @param string        $text   Text.
	 * @param string[]|null $blocks Building blocks that are allowed, null for those of one person.
	 * @return array<int,array{text:string,block:string}> `block` is empty for plain text and "?" for an unknown one.
	 */
	public static function pieces( string $text, ?array $blocks = null ): array {
		$blocks = $blocks ?? self::BLOCKS;
		$pieces = array();
		foreach ( (array) preg_split( self::BLOCK, $text, -1, PREG_SPLIT_DELIM_CAPTURE ) as $i => $part ) {
			if ( 1 === $i % 2 ) {
				$pieces[] = array(
					'text'  => '@' . $part,
					'block' => self::block( $part, $blocks ) ?? '?',
				);
			} elseif ( '' !== $part ) {
				$pieces[] = array(
					'text'  => $part,
					'block' => '',
				);
			}
		}
		return $pieces;
	}

	/**
	 * The whole prompt of a picture with its parts.
	 *
	 * @param array<string,array<string,mixed>> $layers Result of Material::layers().
	 * @param string                            $text   Text of the person, empty for the usual one.
	 * @param string                            $scene  Scene.
	 * @param string                            $format One of Settings::FORMATS.
	 * @param string                            $word   Result of Material::word().
	 * @param array{text:string,nodesk:bool,picture?:int}|null $pose  Result of Poses::words(), null for the pose of the scene.
	 * @param string|null                       $place Result of Places::of(), null for the place of the scene.
	 * @param string|null                       $kind  Kind of the studio, see Studio\Kind; null for a studio with a news desk.
	 * @param array<string,mixed>|null           $studio_plan Studio with its room plan, see Studio\Room; null for none.
	 * @return array<string,mixed> As from Prompt::snapshot().
	 */
	public static function snapshot( array $layers, string $text, string $scene, string $format, string $word = Styles::REAL, ?array $pose = null, ?string $place = null, ?string $kind = null, ?array $studio_plan = null ): array {
		return self::build( $layers, $text, $scene, $format, $word, $pose, $place, false, $kind, $studio_plan );
	}

	/**
	 * The whole prompt of a picture that shows two presenters together, with its parts. The templates
	 * are the two people and the studio, in this order; the places are told to the model as well.
	 *
	 * @param array<string,array<string,mixed>> $layers Result of Material::pair_layers().
	 * @param string                            $text   Text of the person, empty for the usual one.
	 * @param string                            $scene  Scene.
	 * @param string                            $format One of Settings::FORMATS.
	 * @param string                            $word   Result of Material::pair_word().
	 * @param array{text:string,nodesk:bool,picture?:int}|null $pose Result of Poses::words(), null for the pose of the scene.
	 * @param string|null                       $kind  Kind of the studio, see Studio\Kind; null for a studio with a news desk.
	 * @return array<string,mixed> As from Prompt::snapshot().
	 */
	public static function pair_snapshot( array $layers, string $text, string $scene, string $format, string $word = Styles::REAL, ?array $pose = null, ?string $kind = null ): array {
		return self::build( $layers, $text, $scene, $format, $word, $pose, null, true, $kind );
	}

	/**
	 * The prompt of one picture, for one person or for two together.
	 *
	 * @param array<string,array<string,mixed>> $layers Result of Material::layers() or pair_layers().
	 * @param string                            $text   Text of the person, empty for the usual one.
	 * @param string                            $scene  Scene.
	 * @param string                            $format One of Settings::FORMATS.
	 * @param string                            $word   Result of Material::word() or pair_word().
	 * @param array{text:string,nodesk:bool,picture?:int}|null $pose  Result of Poses::words(), null for the pose of the scene.
	 * @param string|null                       $place Result of Places::of(), null for the place of the scene.
	 * @param bool                              $pair  Whether two presenters are in the picture.
	 * @param string|null                       $kind  Kind of the studio, null for one with a news desk.
	 * @param array<string,mixed>|null           $studio_plan Studio with its room plan, null for none.
	 * @return array<string,mixed> As from Prompt::snapshot().
	 */
	private static function build( array $layers, string $text, string $scene, string $format, string $word, ?array $pose, ?string $place, bool $pair, ?string $kind = null, ?array $studio_plan = null ): array {
		$text   = '' === $text ? ( $pair ? self::TEXT_PAIR : self::TEXT ) : $text;
		$pose   = $pose && self::uses_scene( $text ) ? $pose : null;
		$studio = $pair ? 'the studio from image 3' : 'the studio from image 2';
		// Two presenters keep their fixed places, and a picture in 9:16 has none.
		$place = $pair || Settings::PORTRAIT === $format || ! self::uses_scene( $text ) ? null : $place;
		// A studio without a desk says where the person is instead, see Studio\Kind.
		$usual = ( $pair ? self::PAIR_POSES : self::POSES )[ $scene ] ?? self::POSES['desk'];
		if ( null !== $kind && '' !== Kind::pose( $kind, $scene, $pair ) ) {
			$usual = Kind::pose( $kind, $scene, $pair );
		}
		if ( null === $pose && Places::CENTER === $place && 'screen' === $scene ) {
			$usual = Places::without_sideways( $usual );
		}
		$words   = array(
			'person'  => $pair ? 'the first person from image 1' : 'the person from image 1',
			'partner' => 'the second person from image 2',
			'studio'  => $studio,
			'scene'   => $pose['text'] ?? $usual,
		);
		$text    = implode( '', array_map( static fn( array $piece ): string => $words[ $piece['block'] ] ?? $piece['text'], self::pieces( $text, $pair ? self::BLOCKS_PAIR : self::BLOCKS ) ) );
		$keep    = empty( $pose['nodesk'] )
			? array( $pair ? self::KEEP_PAIR : self::KEEP, $pair ? self::RESTYLE_PAIR : self::RESTYLE )
			: array( $pair ? self::KEEP_PAIR_NO_DESK : self::KEEP_NO_DESK, $pair ? self::RESTYLE_PAIR_NO_DESK : self::RESTYLE_NO_DESK );
		$picture = (int) ( $pose['picture'] ?? 0 );
		$task    = $pair
			? sprintf( $picture > 0 ? self::TASK_PAIR_POSE : self::TASK_PAIR, $word, $keep[ self::styled( $layers ) ? 1 : 0 ] )
			: sprintf( $picture > 0 ? self::TASK_POSE : self::TASK, $word, $keep[ self::styled( $layers ) ? 1 : 0 ] );
		$fixed   = array(
			'task' => $task,
			'text' => $text,
		);
		// The room plan says where the place of the person is and where she or he looks; a picture
		// of two presenters keeps the fixed places of #463.
		if ( ! $pair && null !== $studio_plan ) {
			$room_plan = Room::prompt_words( $studio_plan, $scene );
			if ( '' !== $room_plan ) {
				$fixed['room'] = $room_plan;
			}
		}
		if ( '' !== (string) $place ) {
			$fixed['place'] = Places::words( (string) $place );
		}
		if ( $pair ) {
			$fixed['places'] = self::PLACES;
		}
		if ( $picture > 0 ) {
			$fixed['posture'] = $pair ? self::POSTURE_PAIR : self::POSTURE;
		}
		if ( Settings::PORTRAIT === $format ) {
			$fixed['format'] = self::PORTRAIT;
		}
		return self::put_together( $fixed, $layers, $pair ? self::ALWAYS_PAIR : self::ALWAYS );
	}

	/**
	 * The prompt that corrects a finished picture. Only the rules and bans of the station are
	 * added; everything else is in the picture already.
	 *
	 * @param array<string,array<string,mixed>> $layers Result of Material::layers() or pair_layers().
	 * @param string                            $change One sentence.
	 * @param bool                              $pair   Whether two presenters are in the picture.
	 * @return array<string,mixed> As from Prompt::snapshot().
	 */
	public static function fix( array $layers, string $change, bool $pair = false ): array {
		$change = str_replace( array( '"', '“', '”', '„' ), "'", $change );
		$faces  = $pair ? ( self::styled( $layers ) ? self::STYLED_FACES_PAIR : self::FACES_PAIR ) : ( self::styled( $layers ) ? self::STYLED_FACE : self::FACE );
		return self::put_together(
			array( 'task' => sprintf( $pair ? self::FIX_PAIR : self::FIX, $change, $faces ) ),
			array_filter( array( Prompt::STATION => array_intersect_key( $layers[ Prompt::STATION ] ?? array(), array_flip( array( 'rules', Prompt::BANS, 'version' ) ) ) ) ),
			$pair ? self::ALWAYS_PAIR : self::ALWAYS
		);
	}

	/**
	 * Whether the show or the person has a visual style. The word does not tell: some styles are
	 * photorealistic too.
	 *
	 * @param array<string,array<string,mixed>> $layers Result of Material::layers().
	 */
	private static function styled( array $layers ): bool {
		return (bool) array_intersect_key( ( $layers[ Prompt::SHOW ] ?? array() ) + ( $layers[ Prompt::PERSON ] ?? array() ), Prompt::STYLES );
	}

	/**
	 * Puts sentences of the plugin and of the person in front of the style.
	 *
	 * @param array<string,string>              $fixed  Sentences by name.
	 * @param array<string,array<string,mixed>> $layers Style.
	 * @return array<string,mixed>
	 */
	private static function put_together( array $fixed, array $layers, string $always = self::ALWAYS ): array {
		$style = Prompt::snapshot( $layers );
		$parts = array_map( array( self::class, 'part' ), array_keys( $fixed ), $fixed );

		$style['parts'] = array( ...$parts, ...$style['parts'], self::part( 'always', $always ) );
		$style['text']  = implode( "\n", array_column( $style['parts'], 'line' ) );
		return $style;
	}

	/**
	 * One part of the prompt.
	 *
	 * @param string $field Name.
	 * @param string $text  Text.
	 * @return array{level:string,field:string,text:string,line:string,replaces:string[]}
	 */
	private static function part( string $field, string $text ): array {
		return array(
			'level'    => 'text' === $field ? Prompt::EPISODE : Prompt::PLUGIN,
			'field'    => $field,
			'text'     => $text,
			'line'     => $text,
			'replaces' => array(),
		);
	}

	/**
	 * Name of a building block, null if there is none.
	 *
	 * @param string   $name   What stands behind the @.
	 * @param string[] $blocks Building blocks that are allowed.
	 */
	private static function block( string $name, array $blocks = self::BLOCKS ): ?string {
		$name = mb_strtolower( $name );
		$name = self::ALIAS[ $name ] ?? $name;
		return in_array( $name, $blocks, true ) ? $name : null;
	}
}
