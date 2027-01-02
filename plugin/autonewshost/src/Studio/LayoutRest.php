<?php
/**
 * REST route for the picture in the studio settings.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\StudioActions;
use Autonewshost\Disclosure\Label;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Rest\Controller;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Startbild\InPicture;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the preview of the studio page draws: the places in pixels, the pictures of the
 * studio, and which way the video is made. The preview changes no setting; it only shows what
 * the stored values do and hands a new place back to the form.
 */
final class LayoutRest extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		return array(
			array( 'GET', '/sendungen/studios/flaechen', Capabilities::VIEW, 'areas' ),
		);
	}

	/**
	 * The picture of a studio: places, colours, pictures and the shows that use it.
	 *
	 * Query: `studio` (id, 0 for the standard studio) and `show` (id, 0 for none).
	 *
	 * @param Actor|null       $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function areas( ?Actor $actor, \WP_REST_Request $request ) {
		if ( ! $actor ) {
			return self::forbidden();
		}
		$id     = absint( $request->get_param( 'studio' ) );
		$chosen = absint( $request->get_param( 'show' ) );
		$studio = $id > 0 ? Repository::get( $id ) : array( 'id' => 0 ) + Repository::defaults();
		if ( ! $studio ) {
			return self::missing();
		}
		foreach ( Repository::shows_of( $id ) as $used ) {
			$room = (int) $used['newsroom_id'];
			if ( null !== NewsroomGuard::deny( $actor, Capabilities::VIEW, $room ) ) {
				return self::forbidden();
			}
		}
		$edit     = $id > 0
			? null === StudioActions::deny( $actor, $id )
			: null === NewsroomGuard::deny( $actor, Capabilities::MANAGE_STUDIO, null );
		$label    = Label::for( Label::KIND_EPISODE, array( 'language' => determine_locale() ) );
		$disclose = (string) $label['overlay'];
		$shows    = array();
		foreach ( Repository::shows_of( $id ) as $show ) {
			$shows[] = array(
				'id'      => (int) $show['id'],
				'title'   => (string) $show['title'],
				'picture' => InPicture::of( (int) $show['id'] ),
			);
		}
		$pictures = array();
		if ( $edit ) {
			$pictures['background'] = Files::describe( (int) $studio['media']['background']['id'] );
			foreach ( Repository::SCENES as $scene ) {
				$pictures['scenes'][ $scene ] = Files::describe( (int) ( $studio['scenes'][ $scene ]['id'] ?? 0 ) );
			}
			$pictures['logo'] = Files::describe( (int) $studio['media']['logo']['id'] );
		}
		$out                = array();
		$out['studio']      = array(
			'id'               => $id,
			'title'            => (string) ( $studio['title'] ?? '' ),
			'background_color' => (string) $studio['background_color'],
			'accent_color'     => (string) $studio['accent_color'],
			'station_name'     => (string) $studio['station_name'],
			'logo_mode'        => (string) $studio['logo_mode'],
			'positions'        => array(
				'presenter_position' => (string) $studio['presenter_position'],
				'source_position'    => (string) $studio['source_position'],
				'subtitle_position'  => (string) $studio['subtitle_position'],
			),
		) + $pictures;
		$out['shows']       = $shows;
		$out['show']        = self::show( $shows, $chosen );
		$out['renderer']    = (string) ( array_key_first( Renderers::all( array() ) ) ?? '' );
		$out['frames']      = (array) ( Layout::table()['frames'] ?? array() );
		$out['formats']     = array(
			'landscape' => Layout::areas( 'landscape', $disclose ),
			'portrait'  => Layout::areas( 'portrait', $disclose ),
		);
		$out['disclosure']  = $disclose;
		$out['scene_names'] = Repository::scene_labels();
		$out['room']        = Room::plan( $studio );
		$out['cut']         = array(
			'list'        => Cut::list(),
			'insert'      => Cut::INSERT,
			'transitions' => Cut::TRANSITIONS,
		);
		// What a new picture of a camera costs can be asked without paying; ordering stays where it is.
		$out['make'] = $edit && null !== Scenes::connection()
			? array( 'model' => (string) array_key_first( ImageMaker::MODELS ) )
			: null;

		return $out;
	}

	/**
	 * The show the preview follows, empty if none is chosen.
	 *
	 * @param array<int,array<string,mixed>> $shows  Shows of the studio.
	 * @param int                            $chosen Chosen show id.
	 * @return array<string,mixed>|null
	 */
	private static function show( array $shows, int $chosen ): ?array {
		foreach ( $shows as $show ) {
			if ( $show['id'] === $chosen ) {
				return $show;
			}
		}
		return null;
	}
}
