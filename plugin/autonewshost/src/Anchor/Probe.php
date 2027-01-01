<?php
/**
 * The trial of a person in a studio, without a show.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Render\Avatar\Figure;
use Autonewshost\Staff\Presenters;
use Autonewshost\Startbild\Material;
use Autonewshost\Startbild\Prompts as Startbild;
use Autonewshost\Style\Layers;
use Autonewshost\Style\Prompt;
use Autonewshost\Style\Styles;
use Autonewshost\Studio\Kind;
use Autonewshost\Studio\Repository as Studios;

defined( 'ABSPATH' ) || exit;

/**
 * One start picture of the person in a chosen studio, to see whether the room suits them. It is
 * ordered like every other picture of a draft, through Pictures::price() and Pictures::order(),
 * and so its price stands there before the click. The picture belongs to the draft and to the
 * media library; neither the person nor a show changes, and nothing is assigned to a show. The
 * picture is made the way Startbild makes a start picture of a show.
 */
final class Probe {

	/**
	 * Kind of the order in the draft.
	 */
	public const KIND = 'probe';

	/**
	 * The scene of the studio and the format the trial is made in.
	 */
	public const SCENE  = 'desk';
	public const FORMAT = 'landscape';

	/**
	 * The studios to choose from, with the picture the trial would show.
	 *
	 * @return array<int,array{id:int,title:string,url:string}>
	 */
	public static function studios(): array {
		$list = array();
		foreach ( Studios::all() as $id => $studio ) {
			$image = Material::scene( (int) $id, self::SCENE );
			if ( ! $image ) {
				continue; // Without a picture of the room there is nothing to try.
			}
			$list[] = array(
				'id'    => (int) $id,
				'title' => (string) $studio['title'],
				'url'   => (string) wp_get_attachment_image_url( $image, 'medium' ),
			);
		}
		return $list;
	}

	/**
	 * The request of the trial picture: the person as image 1, the room as image 2. As from
	 * Pictures::request(), so that price and order need nothing of their own.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param array<string,mixed> $input studio.
	 * @return array{kind:string,panels:int,request:array<string,mixed>,style:array<string,mixed>}|\WP_Error
	 */
	public static function request( array $draft, array $input ) {
		if ( ! Pictures::connected() ) {
			return NewsroomGuard::invalid( array( __( 'There is no fal connection with a key that is switched on.', 'autonewshost' ) ) );
		}
		$person = self::picture( $draft );
		if ( ! $person ) {
			return NewsroomGuard::invalid( array( __( 'Choose a picture of the person first.', 'autonewshost' ) ) );
		}
		$studio = absint( NewsroomGuard::text( $input['studio'] ?? 0 ) );
		$room   = $studio > 0 ? Material::scene( $studio, self::SCENE ) : 0;
		if ( ! $room ) {
			return NewsroomGuard::invalid( array( __( 'This studio has no picture yet. Add one to its scenes.', 'autonewshost' ) ) );
		}
		$layers = Layers::studio( $studio );
		$own    = Layers::of( (int) $draft['newsroom_id'], 0, (int) $draft['member_id'] );
		if ( isset( $own[ Prompt::PERSON ] ) ) {
			$layers[ Prompt::PERSON ] = $own[ Prompt::PERSON ];
		}
		$style = Startbild::snapshot( $layers, '', self::SCENE, self::FORMAT, Styles::word( array(), Presenters::style( (int) $draft['member_id'] ) ), null, null, Kind::of( $studio ) );
		if ( mb_strlen( $style['text'] ) > ImageMaker::MAX_PROMPT ) {
			/* translators: 1: number of characters, 2: highest number of characters. */
			return NewsroomGuard::invalid( array( sprintf( __( 'Station style and description are too long together: %1$d of at most %2$d characters. Shorten one of them.', 'autonewshost' ), mb_strlen( $style['text'] ), ImageMaker::MAX_PROMPT ) ) );
		}
		return array(
			'kind'    => self::KIND,
			'panels'  => 0,
			'request' => array(
				'prompt'    => $style['text'],
				'model'     => Pictures::MODEL,
				'format'    => self::FORMAT,
				'templates' => array( $person, $room ),
			),
			'style'   => $style,
		);
	}

	/**
	 * The picture of the person the trial starts from: the marked view from the front, else the
	 * chosen picture, else the newest one of the draft.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function picture( array $draft ): int {
		$figure = Draft::figure( $draft );
		if ( ! empty( $figure[ Figure::FRONT ] ) ) {
			return (int) $figure[ Figure::FRONT ];
		}
		$chosen = (int) $draft['picture'];
		if ( $chosen > 0 && wp_attachment_is_image( $chosen ) ) {
			return $chosen;
		}
		$first = array_key_first( Pictures::all( $draft ) );
		return $first ? (int) $first : 0;
	}
}
