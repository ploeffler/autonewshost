<?php
/**
 * Routes of the specialist editors.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Special;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Rest\Controller;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * The editors of a newsroom, their logics and their settings. Reading asks for `anh_view` in the
 * newsroom of the editor, changing for `anh_manage_staff`. The logic of an editor is fixed: it is
 * set once when the editor is created, and a request that wants another one is refused.
 */
final class Api extends Controller {

	/**
	 * Routes: method, path, capability, method of this class.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		return array(
			array( 'GET', '/spezialredakteure', Capabilities::VIEW, 'index' ),
			array( 'GET', '/spezialredakteure/logiken', Capabilities::VIEW, 'logics' ),
			array( 'POST', '/spezialredakteure', Capabilities::MANAGE_STAFF, 'create' ),
			array( 'GET', '/spezialredakteure/(?P<id>\d+)', Capabilities::VIEW, 'one' ),
			array( 'POST', '/spezialredakteure/(?P<id>\d+)', Capabilities::MANAGE_STAFF, 'update' ),
		);
	}

	/**
	 * The editors of one newsroom, or of all newsrooms the person sees.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function index( Actor $actor, \WP_REST_Request $request ) {
		$rooms  = self::newsrooms( $actor );
		$chosen = (int) self::filter( $request, 'newsroom' );
		if ( $chosen && ! isset( $rooms[ $chosen ] ) ) {
			return self::forbidden();
		}
		$editors = array();
		foreach ( $chosen ? array( $chosen ) : array_keys( $rooms ) as $id ) {
			$editors = array_merge( $editors, Repository::all( $id, false ) );
		}
		return self::slice( $request, $editors, static fn( array $editor ): array => self::row( $actor, $editor ) );
	}

	/**
	 * The logics an editor may have, for the choice of the page.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function logics(): array {
		$rows = array();
		foreach ( Logics::all() as $id => $logic ) {
			$rows[] = array(
				'id'     => $id,
				'label'  => $logic['label'],
				'source' => $logic['source'],
			);
		}
		return $rows;
	}

	/**
	 * Creates an editor: name, newsroom and logic. The logic stays for the life of the editor.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function create( Actor $actor, \WP_REST_Request $request ) {
		if ( $actor->is_virtual() ) {
			return self::forbidden();
		}
		$input  = self::input( $request );
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, (int) ( $input['newsroom_id'] ?? 0 ) );
		if ( $denied ) {
			return $denied;
		}
		$id = Repository::create(
			array(
				'newsroom_id' => (int) ( $input['newsroom_id'] ?? 0 ),
				'name'        => NewsroomGuard::text( $input['name'] ?? '' ),
				'logic'       => sanitize_key( NewsroomGuard::text( $input['logic'] ?? '' ) ),
				'settings'    => is_array( $input['settings'] ?? null ) ? $input['settings'] : array(),
			)
		);
		return is_wp_error( $id ) ? $id : self::editor( $actor, (int) $id );
	}

	/**
	 * One editor with its settings and the shows that name it.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function one( Actor $actor, \WP_REST_Request $request ) {
		$editor = self::for_actor( $actor, self::id( $request ), Capabilities::VIEW );
		return is_wp_error( $editor ) ? $editor : self::editor( $actor, (int) $editor['id'] );
	}

	/**
	 * Renames an editor, switches it on or off, and stores its settings. A request that names
	 * another logic is refused, because the logic of an editor never changes.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function update( Actor $actor, \WP_REST_Request $request ) {
		$editor = self::for_actor( $actor, self::id( $request ), Capabilities::MANAGE_STAFF );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}
		if ( $actor->is_virtual() ) {
			return self::forbidden();
		}
		$input = self::input( $request );
		if ( isset( $input['logic'] ) && sanitize_key( NewsroomGuard::text( $input['logic'] ) ) !== $editor['logic'] ) {
			return new \WP_Error( 'anh_special_logic_fixed', __( 'The logic of a specialist editor never changes. Add another editor for another logic.', 'autonewshost' ) );
		}
		$id = (int) $editor['id'];
		if ( isset( $input['name'] ) ) {
			$renamed = Repository::rename( $id, NewsroomGuard::text( $input['name'] ) );
			if ( is_wp_error( $renamed ) ) {
				return $renamed;
			}
		}
		if ( isset( $input['active'] ) ) {
			$active = self::active( $request );
			if ( is_wp_error( $active ) ) {
				return $active;
			}
			Repository::set_active( $id, $active );
		}
		if ( is_array( $input['settings'] ?? null ) ) {
			$saved = Repository::save_settings( $id, $input['settings'] );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}
		return self::editor( $actor, $id );
	}

	/**
	 * An editor in a newsroom where the actor holds a right.
	 *
	 * @param Actor  $actor Who asks.
	 * @param int    $id    Staff post id.
	 * @param string $cap   Capability.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function for_actor( Actor $actor, int $id, string $cap ) {
		$editor = Repository::get( $id );
		if ( ! $editor ) {
			return self::missing();
		}
		$denied = NewsroomGuard::deny( $actor, $cap, (int) $editor['newsroom_id'] );
		return $denied ? $denied : $editor;
	}

	/**
	 * An editor as the pages get it, with the shows that name it.
	 *
	 * @param Actor               $actor  Who asks.
	 * @param int                 $id     Staff post id.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function editor( Actor $actor, int $id ) {
		$editor = Repository::get( $id );
		if ( ! $editor ) {
			return self::missing();
		}
		return self::row( $actor, $editor );
	}

	/**
	 * One row of the list.
	 *
	 * @param Actor               $actor  Who asks.
	 * @param array<string,mixed> $editor Editor.
	 * @return array<string,mixed>
	 */
	private static function row( Actor $actor, array $editor ): array {
		$newsroom = (int) $editor['newsroom_id'];
		return array(
			'id'          => (int) $editor['id'],
			'newsroom_id' => $newsroom,
			'name'        => (string) $editor['name'],
			'logic'       => (string) $editor['logic'],
			'logic_label' => (string) $editor['logic_label'],
			'active'      => (bool) $editor['active'],
			'settings'    => (array) $editor['settings'],
			'shows'       => array_values( Link::shows( (int) $editor['id'] ) ),
			'can'         => self::can( $actor, $newsroom, array( 'edit' => Capabilities::MANAGE_STAFF ) ),
		);
	}
}
