<?php
/**
 * Changes to presenters and to the roles of people.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Show\Formats;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Access;
use Autonewshost\Staff\Presenters;
use Autonewshost\Writing\Persons;

defined( 'ABSPATH' ) || exit;

/**
 * Every method checks the actor's rights and the input. The nonce is checked
 * by the caller that takes the HTTP request. Input is unslashed.
 */
final class StaffActions {

	/**
	 * Voice, way of speaking, looks and days on air of a presenter.
	 *
	 * @param Actor               $actor Who acts.
	 * @param int                 $id    Staff id.
	 * @param array<string,mixed> $input voice, appearance, weekdays; speaking_style and motion_prompt (stay if left out).
	 * @return int|\WP_Error Staff id.
	 */
	public static function save_presenter( Actor $actor, int $id, array $input ) {
		$member = Repository::member( $id );
		if ( ! $member || Roles::PRESENTER !== $member->role ) {
			return NewsroomGuard::invalid( array( __( 'This presenter does not exist.', 'autonewshost' ) ) );
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, $member->newsroom_id );
		if ( $denied ) {
			return $denied;
		}
		$speaking = isset( $input['speaking_style'] ) ? NewsroomGuard::text( $input['speaking_style'] ) : null;
		$motion   = isset( $input['motion_prompt'] ) ? NewsroomGuard::text( $input['motion_prompt'] ) : null;
		$looks    = NewsroomGuard::text( $input['appearance'] ?? '' );
		$errors   = array_merge(
			NewsroomActions::too_long( __( 'Way of speaking', 'autonewshost' ), (string) $speaking, Presenters::MAX_SPEAKING ),
			NewsroomActions::too_long( __( 'Expression and movement', 'autonewshost' ), (string) $motion, Repository::MAX_MOTION ),
			Persons::errors( __( 'Expression and movement', 'autonewshost' ), (string) $motion, Repository::motion_prompt( $id ) ),
			Persons::errors( __( 'Way of speaking', 'autonewshost' ), (string) $speaking, Presenters::speaking_style( $id ) ),
			Persons::errors( __( 'Description of the looks', 'autonewshost' ), $looks, Presenters::appearance( $id ) )
		);
		if ( $errors ) {
			return NewsroomGuard::invalid( $errors );
		}
		Repository::save_staff(
			array(
				'id'    => $id,
				'voice' => NewsroomGuard::text( $input['voice'] ?? '' ),
			)
		);
		Presenters::save( $id, $looks, (array) ( $input['weekdays'] ?? array() ) );
		if ( null !== $speaking ) {
			Presenters::save_speaking_style( $id, $speaking );
		}
		if ( null !== $motion ) {
			Repository::save_motion_prompt( $id, $motion );
		}
		NewsroomGuard::log( $actor, 'staff', $id, 'presenter_updated' );
		return $id;
	}

	/**
	 * Which presenters a show has, how they alternate and how many speak in one episode.
	 *
	 * @param Actor               $actor Who acts.
	 * @param int                 $id    Show id.
	 * @param array<string,mixed> $input presenters (ids), mode, count (per episode; stays if left out).
	 * @return int|\WP_Error Show id.
	 */
	public static function save_show( Actor $actor, int $id, array $input ) {
		$show = Template::get( $id );
		if ( ! $show ) {
			return NewsroomGuard::invalid( array( __( 'This show does not exist.', 'autonewshost' ) ) );
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SHOWS, (int) $show['newsroom_id'] );
		if ( $denied ) {
			return $denied;
		}
		$ids = array_map( 'intval', array_filter( (array) ( $input['presenters'] ?? array() ), 'is_scalar' ) );
		foreach ( $ids as $presenter ) {
			$member = Repository::member( $presenter );
			if ( ! $member || Roles::PRESENTER !== $member->role || (int) $show['newsroom_id'] !== $member->newsroom_id ) {
				return NewsroomGuard::invalid( array( __( 'Choose presenters of the newsroom of this show.', 'autonewshost' ) ) );
			}
		}
		$range = Formats::presenters( Formats::load()[ $show['format'] ] ?? array() );
		// The format may have changed since the number was stored.
		$count = min( Presenters::of_show( $id )['count'], $range['max'] );
		if ( isset( $input['count'] ) ) {
			$count = NewsroomGuard::text( $input['count'] );
			if ( ! ctype_digit( $count ) || (int) $count < $range['min'] || (int) $count > $range['max'] ) {
				/* translators: %d: highest number of presenters. */
				return NewsroomGuard::invalid( array( sprintf( __( 'Presenters per episode: this format allows %d at most.', 'autonewshost' ), $range['max'] ) ) );
			}
		}
		Presenters::save_show( $id, $ids, sanitize_key( NewsroomGuard::text( $input['mode'] ?? '' ) ), (int) $count );
		NewsroomGuard::log( $actor, 'show', $id, 'presenters_updated' );
		return $id;
	}

	/**
	 * Assigns a person to a newsroom and sets their Autonewshost roles.
	 *
	 * WordPress roles count for the whole site, so beyond the right to manage the
	 * newsroom this needs the WordPress right to promote that user; a newsroom
	 * role alone can never hand out rights.
	 *
	 * @param Actor               $actor    Who acts.
	 * @param int                 $newsroom Newsroom id.
	 * @param array<string,mixed> $input    login or user_id, roles (keys).
	 * @return int|\WP_Error User id.
	 */
	public static function save_access( Actor $actor, int $newsroom, array $input ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSROOMS, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		$user_id = absint( NewsroomGuard::text( $input['user_id'] ?? 0 ) );
		$login   = trim( sanitize_text_field( NewsroomGuard::text( $input['login'] ?? '' ) ) );
		if ( ! $user_id && '' !== $login ) {
			$user    = get_user_by( 'login', $login );
			$user    = $user ? $user : get_user_by( 'email', $login );
			$user_id = $user ? (int) $user->ID : 0;
		}
		if ( ! $user_id || ! get_userdata( $user_id ) || ! Repository::find( $newsroom ) ) {
			return NewsroomGuard::invalid( array( __( 'No such user.', 'autonewshost' ) ) );
		}
		if ( $actor->is_virtual() || ! user_can( $actor->user_id, 'promote_user', $user_id ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'Only people who may change user roles in WordPress can do this.', 'autonewshost' ) );
		}
		if ( ! Membership::has( $user_id, $newsroom ) ) {
			$added = NewsroomActions::add_user( $actor, $newsroom, get_userdata( $user_id )->user_login );
			if ( is_wp_error( $added ) ) {
				return $added;
			}
		}
		$keys = array_map( 'sanitize_key', array_filter( (array) ( $input['roles'] ?? array() ), 'is_string' ) );
		if ( ! Access::set_roles( $user_id, $keys ) ) {
			return NewsroomGuard::invalid( array( __( 'No such user.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log(
			$actor,
			'newsroom',
			$newsroom,
			'roles_changed',
			array(
				'user_id' => $user_id,
				'roles'   => Access::roles( $user_id ),
			)
		);
		return $user_id;
	}
}
