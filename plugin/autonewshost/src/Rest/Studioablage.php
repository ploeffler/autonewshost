<?php
/**
 * REST routes for the area "Szenen": studios that are kept at fal by themselves.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\StudioActions;
use Autonewshost\Fal\Shelf\Shelf;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Studio\FalRows;
use Autonewshost\Studio\Repository;
use Autonewshost\Studio\StudioShelf;

defined( 'ABSPATH' ) || exit;

/**
 * For those who may change the studio. They see nothing else of the fal account.
 */
final class Studioablage extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$shelf = '/sendungen/studios/(?P<id>\d+)/ablage';
		return array(
			array( 'GET', $shelf, Capabilities::MANAGE_STUDIO, 'show' ),
			array( 'POST', $shelf, Capabilities::MANAGE_STUDIO, 'decide' ),
			array( 'POST', $shelf . '/(?P<entry>[a-z]{1,20})', Capabilities::MANAGE_STUDIO, 'decide' ),
		);
	}

	/**
	 * State at fal, and the names of the entries there for the question what happens to them when
	 * the studio or a scene is deleted. These are also given while the shelf is off.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{shelf:array<string,mixed>|null,kept:object,link:string}|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		$studio = Repository::get( self::id( $request ) );
		if ( ! $studio ) {
			return self::missing();
		}
		return StudioActions::deny( $actor, $studio['id'] ) ?? array(
			'shelf' => StudioShelf::data( $studio['id'] ),
			'kept'  => (object) FalRows::kept( $studio ),
			'link'  => Shelf::LINK,
		);
	}

	/**
	 * Compares the studio with fal soon, or takes a decision about one entry; fields as in
	 * StudioShelf::decide().
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{shelf:array<string,mixed>|null,kept:object,link:string}|\WP_Error As from show().
	 */
	public static function decide( Actor $actor, \WP_REST_Request $request ) {
		$id = self::id( $request );
		if ( ! Repository::get( $id ) ) {
			return self::missing();
		}
		$error = StudioShelf::decide( $actor, $id, (string) ( $request->get_url_params()['entry'] ?? '' ), self::input( $request ) );
		return $error ?? self::show( $actor, $request );
	}
}
