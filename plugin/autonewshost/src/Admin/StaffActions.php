<?php
/**
 * Changes to presenters and to the roles of people.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\ServiceAccount;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Definitions;
use Autonewshost\Roles\Grants;
use Autonewshost\Show\Formats;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Access;
use Autonewshost\Staff\Presenters;
use Autonewshost\Style\Styles;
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
	 * @param array<string,mixed> $input voice, appearance, weekdays; speaking_style, motion_prompt, style and style_text (stay if left out).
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
		$look     = self::look( $input, Presenters::style( $id ), $errors );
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
		if ( null !== $look ) {
			Presenters::save_style( $id, $look['style'], $look['style_text'] );
		}
		NewsroomGuard::log( $actor, 'staff', $id, 'presenter_updated' );
		return $id;
	}

	/**
	 * Checks the visual style of a person that was sent.
	 *
	 * @param array<string,mixed>                   $input  style and style_text; what is left out stays.
	 * @param array{style:string,style_text:string} $stored Style so far.
	 * @param string[]                              $errors Messages; added to.
	 * @return array{style:string,style_text:string}|null Null if neither was sent.
	 */
	public static function look( array $input, array $stored, array &$errors ): ?array {
		$sent = array_filter( array_intersect_key( $input, $stored ), static fn( $value ): bool => null !== $value );
		if ( ! $sent ) {
			return null;
		}
		$sent  = array_map( array( NewsroomGuard::class, 'text' ), $sent ) + $stored;
		$look  = Styles::sanitize( $sent['style'], $sent['style_text'] );
		$label = __( 'Visual style', 'autonewshost' );
		if ( $sent['style'] !== $look['style'] ) {
			$errors[] = Styles::OWN === $sent['style'] ? __( 'Describe your own visual style, or choose another one.', 'autonewshost' ) : __( 'This visual style does not exist.', 'autonewshost' );
		}
		array_push( $errors, ...Persons::errors( $label, $look['style_text'], $stored['style_text'] ) );
		return $look;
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
	 * Assigns a person to a newsroom and sets their Autonewshost roles there, at least one.
	 * Grants::refusal() decides who may.
	 *
	 * @param Actor               $actor    Who acts.
	 * @param int                 $newsroom Newsroom id.
	 * @param array<string,mixed> $input    login (or e-mail address) or user_id, roles (keys).
	 * @return int|\WP_Error User id.
	 */
	public static function save_access( Actor $actor, int $newsroom, array $input ) {
		$keys    = array_map( 'sanitize_key', array_filter( (array) ( $input['roles'] ?? array() ), 'is_string' ) );
		$keys    = array_values( array_intersect( array_keys( Definitions::all() ), $keys ) );
		$refusal = Grants::refusal( $actor, $newsroom, $keys );
		if ( '' !== $refusal ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, $refusal );
		}
		if ( ! $keys ) {
			return NewsroomGuard::invalid( array( __( 'Choose at least one role. To end the access, remove the person from the newsroom.', 'autonewshost' ) ) );
		}
		$user_id = absint( NewsroomGuard::text( $input['user_id'] ?? 0 ) );
		$login   = trim( sanitize_text_field( NewsroomGuard::text( $input['login'] ?? '' ) ) );
		if ( ! $user_id && '' !== $login ) {
			$user    = get_user_by( 'login', $login );
			$user    = $user ? $user : get_user_by( 'email', $login );
			$user_id = $user ? (int) $user->ID : 0;
		}
		$exists  = $user_id && get_userdata( $user_id ) && ! ServiceAccount::is_service_account( $user_id ) && Repository::find( $newsroom );
		$member  = $exists && Membership::has( $user_id, $newsroom );
		$refusal = $exists ? Grants::refusal( $actor, $newsroom, $keys, $user_id ) : '';
		if ( $member && '' !== $refusal ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, $refusal );
		}
		if ( ! $exists || '' !== $refusal ) {
			// One answer for both: nobody learns here that an account exists and has more rights.
			return NewsroomGuard::invalid(
				array(
					user_can( $actor->user_id, 'promote_users' )
						? __( 'No such user.', 'autonewshost' )
						: __( 'There is no such user, or you may not assign this person.', 'autonewshost' ),
				)
			);
		}
		if ( ! Access::set_roles( $user_id, $newsroom, $keys ) ) {
			return NewsroomGuard::invalid( array( __( 'No such user.', 'autonewshost' ) ) );
		}
		if ( ! $member ) {
			NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'user_added', array( 'user_id' => $user_id ) );
		}
		NewsroomGuard::log(
			$actor,
			'newsroom',
			$newsroom,
			'roles_changed',
			array(
				'user_id' => $user_id,
				'roles'   => Access::roles( $user_id, $newsroom ),
			)
		);
		return $user_id;
	}

	/**
	 * Allows those who manage a newsroom to hand out roles there, or takes that back.
	 *
	 * @param Actor $actor    Who acts, an administrator.
	 * @param int   $newsroom Newsroom id.
	 * @param bool  $on       New state.
	 * @return int|\WP_Error Newsroom id.
	 */
	public static function delegate_roles( Actor $actor, int $newsroom, bool $on ) {
		if ( $actor->is_virtual() || ! user_can( $actor->user_id, 'manage_options' ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
		}
		if ( PostTypes::NEWSROOM !== get_post_type( $newsroom ) ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom does not exist.', 'autonewshost' ) ) );
		}
		Grants::delegate( $newsroom, $on );
		NewsroomGuard::log( $actor, 'newsroom', $newsroom, $on ? 'roles_delegated' : 'roles_not_delegated' );
		return $newsroom;
	}
}
