<?php
/**
 * What people of a newsroom do with invitations: list, invite, send again, withdraw.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Einladung;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Definitions;
use Autonewshost\Roles\Grants;

defined( 'ABSPATH' ) || exit;

/**
 * The answers never depend on whether an address has an account: nothing here looks for one.
 */
final class Invitations {

	/**
	 * Mails of one person with invitations within 24 hours, repeated ones included.
	 */
	public const PER_DAY = 20;

	public const MESSAGE_LENGTH = 500;

	/**
	 * Error code: too many invitations or tries.
	 */
	public const LIMITED = 'anh_too_many';

	private const RECENT = 'anh_invitations_';

	/**
	 * Why a person may not give a role in a newsroom, empty if they may. Roles\Grants::refusal()
	 * decides. With a user id the sentence can tell something about that account, so it is not for
	 * strangers. Unknown roles are up to the caller.
	 *
	 * @param Actor    $actor    Who invites.
	 * @param int      $newsroom Newsroom id.
	 * @param string[] $roles    Role keys; empty: whether the person may invite at all.
	 * @param int      $user_id  Who gets the role, 0 if it is not known or has no account.
	 */
	public static function refusal( Actor $actor, int $newsroom, array $roles, int $user_id = 0 ): string {
		if ( $actor->is_virtual() || NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSROOMS, $newsroom ) ) {
			return __( 'You are not allowed to do this.', 'autonewshost' );
		}
		return Grants::refusal( $actor, $newsroom, $roles, $user_id );
	}

	/**
	 * Roles a person may give by invitation.
	 *
	 * @param Actor $actor    Who invites.
	 * @param int   $newsroom Newsroom id.
	 * @return array<int,array{key:string,name:string}>
	 */
	public static function roles( Actor $actor, int $newsroom ): array {
		$roles = array();
		foreach ( array_keys( Definitions::all() ) as $key ) {
			if ( '' === self::refusal( $actor, $newsroom, array( $key ) ) ) {
				$roles[] = array(
					'key'  => $key,
					'name' => Mail::role( $key ),
				);
			}
		}
		return $roles;
	}

	/**
	 * Invites somebody. An earlier invitation to the same address in this newsroom is replaced.
	 *
	 * @param Actor               $actor    Who invites.
	 * @param int                 $newsroom Newsroom id.
	 * @param array<string,mixed> $input    `email`, `role`, optional `message` and `language`.
	 * @return array{invitation:Invitation,link:string,mailed:bool}|\WP_Error `link` is the one to copy, given only here.
	 */
	public static function invite( Actor $actor, int $newsroom, array $input ) {
		$role    = sanitize_key( NewsroomGuard::text( $input['role'] ?? '' ) );
		$denied  = NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSROOMS, $newsroom );
		$known   = isset( Definitions::all()[ $role ] );
		$refusal = $denied || ! $known ? '' : self::refusal( $actor, $newsroom, array( $role ) );
		if ( $denied || '' !== $refusal ) {
			return $denied ?? self::forbidden( $refusal );
		}
		$email    = trim( NewsroomGuard::text( $input['email'] ?? '' ) );
		$message  = trim( sanitize_textarea_field( NewsroomGuard::text( $input['message'] ?? '' ) ) );
		$language = NewsroomGuard::text( $input['language'] ?? '' );
		$language = '' === $language ? Mail::languages()[0] : $language;
		$errors   = array();
		if ( ! Repository::find( $newsroom ) ) {
			$errors[] = __( 'This newsroom does not exist or is switched off.', 'autonewshost' );
		}
		if ( ! is_email( $email ) || sanitize_email( $email ) !== $email || strlen( $email ) > 100 ) {
			$errors['email'] = __( 'Enter a valid e-mail address.', 'autonewshost' );
		}
		if ( ! $known ) {
			$errors['role'] = __( 'Choose a role.', 'autonewshost' );
		}
		if ( mb_strlen( $message ) > self::MESSAGE_LENGTH ) {
			/* translators: %d: number of characters. */
			$errors['message'] = sprintf( __( 'The message may have at most %d characters.', 'autonewshost' ), self::MESSAGE_LENGTH );
		}
		if ( ! in_array( $language, Mail::languages(), true ) ) {
			$errors['language'] = __( 'There are no mails in this language.', 'autonewshost' );
		}
		if ( $errors ) {
			return NewsroomGuard::invalid( $errors );
		}

		$earlier = array_filter( Store::pending( $newsroom ), static fn( Invitation $one ): bool => 0 === strcasecmp( $one->email, $email ) );
		foreach ( $earlier as $one ) {
			if ( '' !== self::refusal( $actor, $newsroom, array( $one->role ) ) ) {
				return self::forbidden( __( 'There is an invitation to this address that you may not change.', 'autonewshost' ) );
			}
		}
		if ( ! self::count( $actor ) ) {
			return self::limited();
		}
		$id         = Store::create( $newsroom, $actor->user_id, $email, $role, $message, $language );
		$invitation = Store::get( $id );
		if ( ! $invitation ) {
			return NewsroomGuard::invalid( array( __( 'The invitation could not be stored.', 'autonewshost' ) ) );
		}
		foreach ( $earlier as $one ) {
			if ( Store::close( $one->id, Invitation::REPLACED ) ) {
				Store::log( $one, 'invitation_replaced', $actor->user_id );
			}
		}
		Store::log( $invitation, 'invitation_created', $actor->user_id );
		return self::send( $actor, $id );
	}

	/**
	 * Sends an invitation again, with new links. The old ones end. Whoever does it is responsible
	 * for the invitation from then on.
	 *
	 * @param Actor $actor    Who sends.
	 * @param int   $newsroom Newsroom id.
	 * @param int   $id       Invitation.
	 * @return array{invitation:Invitation,link:string,mailed:bool}|\WP_Error As from invite().
	 */
	public static function resend( Actor $actor, int $newsroom, int $id ) {
		$invitation = self::changeable( $actor, $newsroom, $id );
		if ( is_wp_error( $invitation ) ) {
			return $invitation;
		}
		if ( ! Repository::find( $newsroom ) || ! isset( Definitions::all()[ $invitation->role ] ) ) {
			return NewsroomGuard::invalid( array( __( 'The newsroom is switched off or the role is gone. Withdraw this invitation.', 'autonewshost' ) ) );
		}
		if ( ! self::count( $actor ) ) {
			return self::limited();
		}
		Store::log( $invitation, 'invitation_resent', $actor->user_id );
		$result = self::send( $actor, $id );
		Store::move( $id, Invitation::EXPIRED, Invitation::OPEN );
		$result['invitation'] = Store::get( $id );
		return $result;
	}

	/**
	 * Withdraws an invitation.
	 *
	 * @param Actor $actor    Who withdraws.
	 * @param int   $newsroom Newsroom id.
	 * @param int   $id       Invitation.
	 * @return true|\WP_Error
	 */
	public static function withdraw( Actor $actor, int $newsroom, int $id ) {
		$invitation = self::changeable( $actor, $newsroom, $id );
		if ( is_wp_error( $invitation ) ) {
			return $invitation;
		}
		if ( ! Store::close( $id, Invitation::WITHDRAWN ) ) {
			return self::over();
		}
		Store::log( $invitation, 'invitation_withdrawn', $actor->user_id );
		return true;
	}

	/**
	 * An invitation of the newsroom that waits or has expired, if the person may change it.
	 *
	 * @param Actor $actor    Who asks.
	 * @param int   $newsroom Newsroom id.
	 * @param int   $id       Invitation.
	 * @return Invitation|\WP_Error
	 */
	private static function changeable( Actor $actor, int $newsroom, int $id ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSROOMS, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		$invitation = Store::get( $id );
		if ( ! $invitation || $newsroom !== $invitation->newsroom || ! $invitation->pending() ) {
			return self::over();
		}
		$refusal = self::refusal( $actor, $newsroom, array( $invitation->role ) );
		return '' === $refusal ? $invitation : self::forbidden( $refusal );
	}

	/**
	 * Makes new links and sends the mail.
	 *
	 * @param Actor $actor Who sends.
	 * @param int   $id    Invitation.
	 * @return array{invitation:Invitation|null,link:string,mailed:bool}
	 */
	private static function send( Actor $actor, int $id ): array {
		$secrets = Store::renew( $id, $actor->user_id );
		$mailed  = Mail::invite( Store::get( $id ), $secrets['mail'] );
		Store::mailed( $id, $mailed );
		return array(
			'invitation' => Store::get( $id ),
			'link'       => Mail::link( $secrets['copy'] ),
			'mailed'     => $mailed,
		);
	}

	/**
	 * Counts a mail of a person.
	 *
	 * @param Actor $actor Who sends.
	 * @return bool False if the day has none left.
	 */
	private static function count( Actor $actor ): bool {
		$name   = self::RECENT . $actor->user_id;
		$recent = array_filter( (array) get_transient( $name ), static fn( $time ): bool => (int) $time > time() - DAY_IN_SECONDS );
		if ( count( $recent ) >= self::PER_DAY ) {
			return false;
		}
		$recent[] = time();
		set_transient( $name, array_values( $recent ), DAY_IN_SECONDS );
		return true;
	}

	/**
	 * Error for somebody without the right.
	 *
	 * @param string $message Sentence.
	 */
	private static function forbidden( string $message ): \WP_Error {
		return new \WP_Error( NewsroomGuard::FORBIDDEN, $message );
	}

	/**
	 * Error for an invitation that is not there any more.
	 */
	private static function over(): \WP_Error {
		return new \WP_Error( 'anh_not_found', __( 'This invitation does not wait any more: it has been accepted, withdrawn or replaced.', 'autonewshost' ) );
	}

	/**
	 * Error for too many mails.
	 */
	private static function limited(): \WP_Error {
		/* translators: %d: number of invitations. */
		return new \WP_Error( self::LIMITED, sprintf( __( 'You can send %d invitations a day. Try again tomorrow.', 'autonewshost' ), self::PER_DAY ) );
	}
}
