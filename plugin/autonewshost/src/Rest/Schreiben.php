<?php
/**
 * REST routes for the models that write the texts of a newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Ai\Writing;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * The card at the virtual member "Script editor": which connection and model of its newsroom word
 * the texts, and which model stands in. Changing it needs the right to manage staff; a model the
 * administration has not chosen yet may only be chosen by an administrator, because it can cost
 * money (Writing).
 */
final class Schreiben extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$path = '/redaktion/mitarbeiter/(?P<id>\d+)/schreiben';
		return array(
			array( 'GET', $path, Capabilities::VIEW, 'show' ),
			array( 'POST', $path, Capabilities::MANAGE_STAFF, 'save' ),
		);
	}

	/**
	 * The choice of the newsroom and the models of all switched-on connections. `refresh=1` reads
	 * the lists again instead of using the day's cache.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member( $actor, $request, Capabilities::VIEW );
		return is_wp_error( $member ) ? $member : self::data( $actor, $member, rest_sanitize_boolean( $request->get_param( 'refresh' ) ) );
	}

	/**
	 * Stores the choice of the newsroom; an empty `model` removes it, so that the website's counts.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error As from show().
	 */
	public static function save( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member( $actor, $request, Capabilities::MANAGE_STAFF );
		if ( is_wp_error( $member ) ) {
			return $member;
		}
		$saved = Writing::save_newsroom( $member->newsroom_id, self::input( $request ), current_user_can( 'manage_options' ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		NewsroomGuard::log( $actor, 'newsroom', $member->newsroom_id, 'writing_model', $saved );
		return self::data( $actor, $member );
	}

	/**
	 * The choice, the lists and what the actor may do with them.
	 *
	 * @param Actor       $actor   Who asks.
	 * @param StaffMember $member  Virtual member.
	 * @param bool        $refresh Whether the lists are read again.
	 * @return array<string,mixed>
	 */
	private static function data( Actor $actor, StaffMember $member, bool $refresh = false ): array {
		$newsroom = $member->newsroom_id;
		$choice   = Writing::of_newsroom( $newsroom );
		return array(
			'newsroom' => $newsroom,
			'member'   => $member->name,
			'hint'     => Writing::hint( $newsroom ),
			'shows'    => self::show_list( $actor, $newsroom ),
		) + Writing::card( $choice, $newsroom, current_user_can( 'manage_options' ), Matrix::allowed( $actor, Capabilities::MANAGE_STAFF, $newsroom ), $refresh );
	}

	/**
	 * The shows of this newsroom with the model each one writes with, for the accordion per show
	 * (issue #590). The lists of models come once with the card, not with every show. The choice of a
	 * show is changed with the route of that show, which asks for the right to manage shows
	 * (Sendungen::writing_save).
	 *
	 * @param Actor $actor    Who asks.
	 * @param int   $newsroom Newsroom id.
	 * @return array<int,array<string,mixed>>
	 */
	private static function show_list( Actor $actor, int $newsroom ): array {
		$may_edit = Matrix::allowed( $actor, Capabilities::MANAGE_SHOWS, $newsroom );
		$shows    = array();
		foreach ( Repository::shows( $newsroom ) as $id ) {
			$show = Template::get( $id );
			if ( ! $show ) {
				continue;
			}
			$shows[] = array(
				'id'        => $id,
				'title'     => (string) $show['title'],
				'active'    => (bool) ( $show['active'] ?? false ),
				'chosen'    => Writing::of_show( $id ),
				'effective' => Writing::chosen( $show ),
				'hint'      => Writing::hint( $newsroom, $id ),
				'can'       => array( 'edit' => $may_edit ),
			);
		}
		return $shows;
	}

	/**
	 * The member of the route, if the actor holds the right in its newsroom.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @param string           $cap     Capability.
	 * @return StaffMember|\WP_Error
	 */
	private static function member( Actor $actor, \WP_REST_Request $request, string $cap ) {
		$member = Repository::member( self::id( $request ) );
		if ( ! $member ) {
			return self::missing();
		}
		return NewsroomGuard::deny( $actor, $cap, $member->newsroom_id ) ?? $member;
	}
}
