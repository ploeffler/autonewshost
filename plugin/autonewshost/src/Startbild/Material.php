<?php
/**
 * What a start picture is made of, and what has changed since.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Startbild;

use Autonewshost\Anchor\Outfits;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Staff\Presenters;
use Autonewshost\Studio\Repository as Studios;
use Autonewshost\Style\Layers;
use Autonewshost\Style\Prompt;
use Autonewshost\Style\Styles;

defined( 'ABSPATH' ) || exit;

/**
 * The state of the templates is kept with every picture. Comparing it with the present one
 * tells which pictures are outdated and why; that never orders anything.
 */
final class Material {

	/**
	 * Parts of the station style that make sense for a picture whose people and place are given.
	 */
	private const STATION = array( 'imagery', 'rules', 'colors', Prompt::BANS, 'version' );

	/**
	 * Picture of a person for a show: the outfit chosen for it, else the first picture.
	 *
	 * @param int $person Staff id.
	 * @param int $show   Show.
	 * @return array{image:int,outfit:int} Attachments, 0 for none.
	 */
	public static function person( int $person, int $show ): array {
		$outfit = Outfits::of( $person )[ $show ] ?? 0;
		$outfit = $outfit && '' !== Looks::picture( $outfit ) ? $outfit : 0;
		$image  = $outfit ? $outfit : (int) ( Repository::member( $person )->images[0] ?? 0 );
		return array(
			'image'  => '' === Looks::picture( $image ) ? 0 : $image,
			'outfit' => $outfit,
		);
	}

	/**
	 * Picture of a studio for a scene, by the rule of the renderers: the scene, else the desk,
	 * else the background.
	 *
	 * @param int    $studio Studio.
	 * @param string $scene  Scene.
	 * @return int Attachment, 0 for none.
	 */
	public static function scene( int $studio, string $scene ): int {
		$data = $studio > 0 ? Studios::get( $studio ) : array();
		foreach ( $data ? array( $data['scenes'][ $scene ]['id'] ?? 0, $data['scenes'][ Studios::FALLBACK_SCENE ]['id'] ?? 0, $data['media']['background']['id'] ?? 0 ) : array() as $image ) {
			if ( $image && wp_attachment_is_image( (int) $image ) ) {
				return (int) $image;
			}
		}
		return 0;
	}

	/**
	 * The style that goes into the prompt. Names and the newsroom say nothing about the look, and
	 * clothes and room are in the templates. Of the show only its visual style counts.
	 *
	 * @param array<string,mixed> $show   Show.
	 * @param int                 $person Staff id.
	 * @return array<string,array<string,mixed>> For Prompt::snapshot().
	 */
	public static function layers( array $show, int $person ): array {
		$layers = Layers::of( (int) $show['newsroom_id'], (int) $show['id'], $person );
		return array_filter(
			array(
				Prompt::STATION => array_intersect_key( $layers[ Prompt::STATION ] ?? array(), array_flip( self::STATION ) ),
				Prompt::SHOW    => array_intersect_key( $layers[ Prompt::SHOW ] ?? array(), Prompt::STYLES ),
				Prompt::STUDIO  => array_filter( $layers[ Prompt::STUDIO ] ?? array() ),
				Prompt::PERSON  => array_filter( $layers[ Prompt::PERSON ] ?? array() ),
			)
		);
	}

	/**
	 * What the prompt says instead of "photorealistic"; without a visual style that very word.
	 *
	 * @param array<string,mixed> $show   Show.
	 * @param int                 $person Staff id.
	 */
	public static function word( array $show, int $person ): string {
		return Styles::word( $show, Presenters::style( $person ) );
	}

	/**
	 * The templates of a picture with two presenters together: each with her or his own outfit for
	 * the show, else the first picture.
	 *
	 * @param int $one  Staff id, on the left.
	 * @param int $two  Staff id, on the right.
	 * @param int $show Show.
	 * @return array{left:array{image:int,outfit:int},right:array{image:int,outfit:int}}
	 */
	public static function pair( int $one, int $two, int $show ): array {
		return self::group( array( $one, $two ), $show );
	}

	/**
	 * The templates of a picture with several presenters together: each with her or his own outfit for
	 * the show, else the first picture.
	 *
	 * @param int[] $people Staff ids, in the order they sit.
	 * @param int   $show   Show.
	 * @return array<int,array{image:int,outfit:int}> By staff id, in the order they sit.
	 */
	public static function group( array $people, int $show ): array {
		$out = array();
		foreach ( array_values( array_filter( array_map( 'intval', $people ), static fn( int $id ): bool => $id > 0 ) ) as $person ) {
			$out[ $person ] = self::person( $person, $show );
		}
		return $out;
	}

	/**
	 * The style of a picture with two presenters. The description of one person cannot describe both,
	 * so only a description both share goes in; otherwise each face and outfit comes from its template.
	 *
	 * @param array<string,mixed> $show Show.
	 * @param int                 $one  Staff id, on the left.
	 * @param int                 $two  Staff id, on the right.
	 * @return array<string,array<string,mixed>> For Prompt::snapshot().
	 */
	public static function pair_layers( array $show, int $one, int $two ): array {
		return self::group_layers( $show, array( $one, $two ) );
	}

	/**
	 * The style of a picture with several presenters. The description of one person cannot describe all
	 * of them, so only a description all share goes in; otherwise each face and outfit comes from its
	 * template.
	 *
	 * @param array<string,mixed> $show   Show.
	 * @param int[]               $people Staff ids, in the order they sit.
	 * @return array<string,array<string,mixed>> For Prompt::snapshot().
	 */
	public static function group_layers( array $show, array $people ): array {
		$all    = array_values( array_filter( array_map( 'intval', $people ), static fn( int $id ): bool => $id > 0 ) );
		$first  = self::layers( $show, (int) ( $all[0] ?? 0 ) );
		$layers = array_diff_key( $first, array( Prompt::PERSON => true ) );
		$shared = $first[ Prompt::PERSON ] ?? array();
		foreach ( array_slice( $all, 1 ) as $person ) {
			$own = self::layers( $show, $person )[ Prompt::PERSON ] ?? array();
			if ( $shared !== $own ) {
				$shared = array();
				break;
			}
		}
		if ( $shared ) {
			$layers[ Prompt::PERSON ] = $shared;
		}
		return $layers;
	}

	/**
	 * The same for two presenters; a person's own visual style counts only if both have it.
	 *
	 * @param array<string,mixed> $show Show.
	 * @param int                 $one  Staff id, on the left.
	 * @param int                 $two  Staff id, on the right.
	 */
	public static function pair_word( array $show, int $one, int $two ): string {
		return self::group_word( $show, array( $one, $two ) );
	}

	/**
	 * The same for several presenters: a person's own visual style counts only if all have it.
	 *
	 * @param array<string,mixed> $show   Show.
	 * @param int[]               $people Staff ids, in the order they sit.
	 */
	public static function group_word( array $show, array $people ): string {
		$styles = array_values( array_unique( array_map( static fn( int $person ): array => Presenters::style( $person ), array_filter( array_map( 'intval', $people ) ) ), SORT_REGULAR ) );
		return Styles::word( $show, count( $styles ) === 1 ? $styles[0] : array() );
	}

	/**
	 * The present state of the templates of a picture.
	 *
	 * @param array<string,mixed> $show   Show.
	 * @param int                 $person Staff id.
	 * @param string              $scene  Scene.
	 * @param array<string,mixed> $cell   Entry of the picture, for its own pose, room, place and description.
	 * @param string              $format One of Settings::FORMATS.
	 * @return array{picture:int,outfit:int,scene:int,appearance:string,studio:string,style:string,look:string,pose:string,room:string,place:string}
	 *         `look`: visual style of the show, empty for none. `scene`: picture of the room. `pose`, `room`,
	 *         `place`: empty for those of the scene.
	 */
	public static function state( array $show, int $person, string $scene, array $cell = array(), string $format = Settings::LANDSCAPE ): array {
		$choice = Poses::of( Settings::get( (int) $show['id'] ), $scene, $cell );
		$usual  = self::scene( (int) $show['studio_id'], $scene );
		$room   = '' === $choice['room'] ? $usual : Poses::rooms( (int) $show['studio_id'] )[ $choice['room'] ] ?? $usual;
		$layers = self::layers( $show, $person );
		$look   = self::person( $person, (int) $show['id'] );
		$print  = static fn( string $level ): string => md5( (string) wp_json_encode( array_diff_key( $layers[ $level ] ?? array(), array( 'version' => 0 ) ) ) );
		return array(
			'picture'    => $look['image'],
			'outfit'     => $look['outfit'],
			'scene'      => $room,
			'appearance' => $print( Prompt::PERSON ),
			'studio'     => $print( Prompt::STUDIO ),
			'style'      => $print( Prompt::STATION ),
			'look'       => isset( $layers[ Prompt::SHOW ] ) ? $print( Prompt::SHOW ) : '',
			'pose'       => Poses::mark( $choice, (string) ( $cell['text'] ?? '' ) ),
			'room'       => $room === $usual ? '' : $choice['room'],
			'place'      => Places::mark( self::place( $show, $scene, $cell ), (string) ( $cell['text'] ?? '' ), $format ),
		);
	}

	/**
	 * The present state of the templates of a picture with two presenters. Changes of either picture,
	 * outfit or description count, so that a change to one person makes her or his pair pictures
	 * outdated together with her or his own ones, and nobody else's.
	 *
	 * @param array<string,mixed> $show  Show.
	 * @param int                 $one   Staff id, on the left.
	 * @param int                 $two   Staff id, on the right.
	 * @param string              $scene Scene.
	 * @param array<string,mixed> $cell   Entry of the picture, for its own pose, room, place and description.
	 * @param string              $format One of Settings::FORMATS.
	 * @return array<string,mixed> As from state(), with both people together in `picture`, `outfit`
	 *                             and `appearance`.
	 */
	public static function pair_state( array $show, int $one, int $two, string $scene, array $cell = array(), string $format = Settings::LANDSCAPE ): array {
		return self::group_state( $show, array( $one, $two ), $scene, $cell, $format );
	}

	/**
	 * The present state of the templates of a picture with several presenters. Changes of any picture,
	 * outfit or description count, so that a change to one person makes her or his group pictures
	 * outdated together with her or his own ones, and nobody else's.
	 *
	 * @param array<string,mixed> $show   Show.
	 * @param int[]               $people Staff ids, in the order they sit.
	 * @param string              $scene  Scene.
	 * @param array<string,mixed> $cell   Entry of the picture, for its own pose, room, place and description.
	 * @param string              $format One of Settings::FORMATS.
	 * @return array<string,mixed> As from state(), with all people together in `picture`, `outfit`
	 *                             and `appearance`.
	 */
	public static function group_state( array $show, array $people, string $scene, array $cell = array(), string $format = Settings::LANDSCAPE ): array {
		$choice = Poses::of( Settings::get( (int) $show['id'] ), $scene, $cell );
		$usual  = self::scene( (int) $show['studio_id'], $scene );
		$room   = '' === $choice['room'] ? $usual : Poses::rooms( (int) $show['studio_id'] )[ $choice['room'] ] ?? $usual;
		$layers = self::group_layers( $show, $people );
		$look   = self::group( $people, (int) $show['id'] );
		$print  = static fn( string $level ): string => md5( (string) wp_json_encode( array_diff_key( $layers[ $level ] ?? array(), array( 'version' => 0 ) ) ) );
		$person = static function ( int $id ) use ( $show ): string {
			$own = self::layers( $show, $id );
			return md5( (string) wp_json_encode( array_diff_key( $own[ Prompt::PERSON ] ?? array(), array( 'version' => 0 ) ) ) );
		};
		return array(
			'picture'    => md5( implode( ':', array_map( static fn( array $one ): int => $one['image'], $look ) ) ),
			'outfit'     => md5( implode( ':', array_map( static fn( array $one ): int => $one['outfit'], $look ) ) ),
			'scene'      => $room,
			'appearance' => md5( implode( ':', array_map( static fn( int $id ): string => $person( $id ), array_keys( $look ) ) ) ),
			'studio'     => $print( Prompt::STUDIO ),
			'style'      => $print( Prompt::STATION ),
			'look'       => isset( $layers[ Prompt::SHOW ] ) ? $print( Prompt::SHOW ) : '',
			'pose'       => Poses::mark( $choice, (string) ( $cell['text'] ?? '' ) ),
			'room'       => $room === $usual ? '' : $choice['room'],
			'place'      => Places::mark( self::place( $show, $scene, $cell ), (string) ( $cell['text'] ?? '' ), $format ),
		);
	}

	/**
	 * The place of the person in a picture, for the state.
	 *
	 * @param array<string,mixed> $show  Show.
	 * @param string              $scene Scene.
	 * @param array<string,mixed> $cell  Entry of the picture.
	 */
	private static function place( array $show, string $scene, array $cell ): string {
		return Places::of( Settings::get( (int) $show['id'] ), $scene, $cell );
	}

	/**
	 * What has changed between two states.
	 *
	 * @param array<string,mixed> $then State kept with a picture.
	 * @param array<string,mixed> $now  Present state.
	 * @return string[] Keys of state(); a change of the picture through the outfit counts as outfit.
	 */
	public static function changed( array $then, array $now ): array {
		$changed = array();
		if ( ( $then['picture'] ?? 0 ) !== $now['picture'] ) {
			$changed[] = ( $then['outfit'] ?? 0 ) === $now['outfit'] ? 'picture' : 'outfit';
		}
		$room = array( (string) ( $then['room'] ?? '' ), (string) ( $now['room'] ?? '' ) );
		if ( ( $then['scene'] ?? null ) !== $now['scene'] || $room[0] !== $room[1] ) {
			$changed[] = array( '', '' ) === $room ? 'scene' : 'room';
		}
		foreach ( array( 'appearance', 'studio', 'style' ) as $part ) {
			if ( ( $then[ $part ] ?? null ) !== $now[ $part ] ) {
				$changed[] = $part;
			}
		}
		// Pictures from before there were visual styles do not have this part.
		if ( ( $then['look'] ?? '' ) !== $now['look'] ) {
			$changed[] = 'look';
		}
		if ( ( $then['pose'] ?? '' ) !== ( $now['pose'] ?? '' ) ) {
			$changed[] = 'pose';
		}
		// Pictures from before there was a place do not have this part.
		if ( (string) ( $then['place'] ?? '' ) !== (string) ( $now['place'] ?? '' ) ) {
			$changed[] = 'place';
		}
		return $changed;
	}
}
