<?php
/**
 * What the invited person does: look at the invitation, ask for a code, accept.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Einladung;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Redaktion\Address;
use Autonewshost\Roles\Assignments;
use Autonewshost\Roles\Definitions;

defined( 'ABSPATH' ) || exit;

/**
 * Whoever holds a link is a stranger until the address is proven: by the link in the mail, or by a
 * code sent to the address for the copied link. Only then the answers say whether there is an
 * account.
 */
final class Acceptance {

	public const UNKNOWN = 'anh_invitation_unknown';
	public const OVER    = 'anh_invitation_over';
	public const CODE    = 'anh_invitation_code';
	public const LOGIN   = 'anh_invitation_login';
	public const ACCOUNT = 'anh_invitation_account';
	public const MAIL    = 'anh_invitation_mail';
	public const LIMITED = Invitations::LIMITED;

	/**
	 * Tries to accept with the links of one mail, right or wrong.
	 */
	public const MAX_TRIES = 30;

	/**
	 * Codes for the links of one mail, minutes a code is valid, tries for one, seconds between two.
	 */
	public const MAX_CODES    = 5;
	public const CODE_MINUTES = 15;
	public const CODE_TRIES   = 5;
	public const CODE_PAUSE   = 60;

	/**
	 * Shortest password for a new account; WordPress itself takes any.
	 */
	public const PASSWORD_LENGTH = 12;

	/**
	 * The role a new account gets in WordPress. The rights come from the newsroom.
	 */
	private const WP_ROLE = 'subscriber';

	/**
	 * What the invitation says. Changes nothing, except that a wrong code counts as a try.
	 *
	 * @param string $secret Secret of the link.
	 * @param string $code   Code, only for the copied link.
	 * @return array<string,mixed>|\WP_Error `address` and `account` are complete only once `proven` is true.
	 */
	public static function look( string $secret, string $code = '' ) {
		$found = self::open( $secret );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $invitation, $proven ) = $found;
		if ( ! $proven && '' !== trim( $code ) ) {
			$wrong = self::check_code( $invitation, $code );
			if ( $wrong ) {
				return $wrong;
			}
			$proven = true;
		}
		$user = $proven ? get_user_by( 'email', $invitation->email ) : false;
		if ( ! self::stands( $invitation, $user ? (int) $user->ID : 0 ) ) {
			return self::lapsed();
		}
		$inviter = get_userdata( $invitation->inviter );
		return array(
			'site'      => Mail::site(),
			'newsroom'  => Mail::newsroom( $invitation ),
			'role'      => $invitation->role,
			'role_name' => Mail::role( $invitation->role ),
			'inviter'   => (string) $inviter->display_name,
			'message'   => $invitation->message,
			'language'  => $invitation->language,
			'expires'   => $invitation->end,
			'proven'    => $proven,
			'address'   => $proven ? $invitation->email : self::hint( $invitation->email ),
			'account'   => $proven ? (bool) $user : null,
			// Whether the logged-in person is the invited one; null for a visitor.
			'signed_in' => $proven && is_user_logged_in() ? $user && get_current_user_id() === (int) $user->ID : null,
		);
	}

	/**
	 * Sends a code to the address, for somebody with the copied link.
	 *
	 * @param string $secret Secret of the link.
	 * @return array{address:string,minutes:int}|\WP_Error
	 */
	public static function send_code( string $secret ) {
		$found = self::open( $secret );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $invitation, $proven ) = $found;
		if ( $proven ) {
			return NewsroomGuard::invalid( array( __( 'This link needs no code.', 'autonewshost' ) ) );
		}
		if ( ! self::stands( $invitation ) ) {
			return self::lapsed();
		}
		$stored              = (string) get_post_meta( $invitation->id, Store::CODES, true );
		list( $sent, $last ) = array_map( 'intval', explode( '/', $stored . '/0' ) );
		if ( $sent >= self::MAX_CODES ) {
			return self::limited( __( 'No more codes can be sent for this link. Ask for the invitation to be sent again.', 'autonewshost' ) );
		}
		if ( $last > time() - self::CODE_PAUSE || ! Store::swap( $invitation->id, Store::CODES, $stored, ( $sent + 1 ) . '/' . time() ) ) {
			return self::limited( __( 'A code has just been sent. Wait a minute before you ask for another one.', 'autonewshost' ) );
		}
		$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
		update_post_meta( $invitation->id, Store::CODE, self::code_hash( $invitation, $code ) . '/' . ( time() + self::CODE_MINUTES * MINUTE_IN_SECONDS ) . '/0' );
		if ( ! Mail::code( $invitation, $code, self::CODE_MINUTES ) ) {
			return new \WP_Error( self::MAIL, __( 'The mail with the code could not be sent. Try again later or ask the person who invited you.', 'autonewshost' ) );
		}
		return array(
			'address' => self::hint( $invitation->email ),
			'minutes' => self::CODE_MINUTES,
		);
	}

	/**
	 * Accepts the invitation for the logged-in person, or creates an account for the address.
	 *
	 * @param string              $secret Secret of the link.
	 * @param array<string,mixed> $input  `code` for the copied link; `login` and `password` for a new account.
	 * @return array{user_id:int,created:bool,login:string,newsroom:string,link:string}|\WP_Error
	 */
	public static function accept( string $secret, array $input = array() ) {
		$found = self::open( $secret );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $invitation, $proven ) = $found;
		if ( ! Store::count_try( $invitation->id, self::MAX_TRIES ) ) {
			return self::limited( __( 'Too many tries with this link. Ask for the invitation to be sent again.', 'autonewshost' ) );
		}
		$wrong = $proven ? null : self::check_code( $invitation, NewsroomGuard::text( $input['code'] ?? '' ) );
		if ( $wrong ) {
			return $wrong;
		}
		$user = get_user_by( 'email', $invitation->email );
		if ( ! self::stands( $invitation, $user ? (int) $user->ID : 0 ) ) {
			if ( Store::close( $invitation->id, Invitation::LAPSED ) ) {
				Store::log( $invitation, 'invitation_lapsed', 0 );
			}
			return self::lapsed();
		}
		if ( $user && ! is_user_logged_in() ) {
			return new \WP_Error( self::LOGIN, __( 'There is an account with this address. Log in with it, then accept the invitation.', 'autonewshost' ) );
		}
		if ( is_user_logged_in() && ( ! $user || get_current_user_id() !== (int) $user->ID ) ) {
			return new \WP_Error( self::ACCOUNT, __( 'You are logged in with an account that has another address. Log out first, then open the link again.', 'autonewshost' ) );
		}
		$account = $user ? array() : self::account( $invitation, $input );
		if ( is_wp_error( $account ) ) {
			return $account;
		}

		// From here on the link is used; a second request at the same time gets no further.
		if ( ! Store::move( $invitation->id, Invitation::OPEN, Invitation::ACCEPTED ) ) {
			return self::over( Invitation::ACCEPTED );
		}
		$user_id = $user ? self::join( (int) $user->ID ) : self::register( $account );
		if ( is_wp_error( $user_id ) ) {
			Store::move( $invitation->id, Invitation::ACCEPTED, Invitation::OPEN );
			return NewsroomGuard::invalid( array( wp_strip_all_tags( $user_id->get_error_message() ) ) );
		}
		$roles = array_merge( Assignments::roles( $user_id, $invitation->newsroom ), array( $invitation->role ) );
		if ( ! Assignments::set( $user_id, $invitation->newsroom, $roles ) ) {
			Store::move( $invitation->id, Invitation::ACCEPTED, Invitation::OPEN );
			return self::lapsed();
		}
		Store::ended( $invitation->id );
		Store::log(
			$invitation,
			'invitation_accepted',
			$user_id,
			array(
				'invited_by' => $invitation->inviter,
				'created'    => ! $user,
			)
		);
		return array(
			'user_id'  => $user_id,
			'created'  => ! $user,
			'login'    => (string) get_userdata( $user_id )->user_login,
			'newsroom' => Mail::newsroom( $invitation ),
			'link'     => Address::url(),
		);
	}

	/**
	 * The invitation of a link, if it waits.
	 *
	 * @param string $secret Secret of the link.
	 * @return array{0:Invitation,1:bool}|\WP_Error With whether the link proves the address.
	 */
	private static function open( string $secret ) {
		$found = Store::find( $secret );
		if ( ! $found ) {
			return new \WP_Error( self::UNKNOWN, __( 'This link is not valid. Perhaps it is incomplete, or the invitation has been sent again: then only the newest mail counts.', 'autonewshost' ) );
		}
		return Invitation::OPEN === $found[0]->state ? $found : self::over( $found[0]->state );
	}

	/**
	 * Whether newsroom and role still exist and the inviting person may still give the role.
	 *
	 * @param Invitation $invitation Invitation.
	 * @param int        $user_id    Account of the address, 0 for none or as long as nobody has proven it.
	 */
	private static function stands( Invitation $invitation, int $user_id = 0 ): bool {
		$newsroom = get_post( $invitation->newsroom );
		if ( ! $newsroom || PostTypes::NEWSROOM !== $newsroom->post_type || ! in_array( $newsroom->post_status, array( 'publish', 'draft' ), true )
			|| ! isset( Definitions::all()[ $invitation->role ] ) || ! get_userdata( $invitation->inviter ) ) {
			return false;
		}
		try {
			return '' === Invitations::refusal( Actor::real( $invitation->inviter ), $invitation->newsroom, array( $invitation->role ), $user_id );
		} catch ( \InvalidArgumentException $error ) {
			return false;
		}
	}

	/**
	 * Checks the code for the copied link. Every check counts, a right code sets the counter back.
	 *
	 * @param Invitation $invitation Invitation.
	 * @param string     $code       Code as entered.
	 * @return \WP_Error|null Null for the right code.
	 */
	private static function check_code( Invitation $invitation, string $code ): ?\WP_Error {
		$code = (string) preg_replace( '/\s+/', '', $code );
		if ( '' === $code ) {
			return new \WP_Error( self::CODE, __( 'Enter the code that was sent to the invited address.', 'autonewshost' ) );
		}
		$stored                       = (string) get_post_meta( $invitation->id, Store::CODE, true );
		list( $hash, $until, $tries ) = explode( '/', $stored . '//' );
		if ( '' === $hash || (int) $until <= time() ) {
			return new \WP_Error( self::CODE, __( 'There is no valid code. Ask for a new one.', 'autonewshost' ) );
		}
		if ( (int) $tries >= self::CODE_TRIES ) {
			return self::limited( __( 'Too many wrong codes. Ask for a new one.', 'autonewshost' ) );
		}
		// Counted before the comparison, so that requests at the same time get no extra tries.
		$counted = $hash . '/' . $until . '/' . ( (int) $tries + 1 );
		if ( ! Store::swap( $invitation->id, Store::CODE, $stored, $counted ) || ! hash_equals( $hash, self::code_hash( $invitation, $code ) ) ) {
			return new \WP_Error( self::CODE, __( 'This code is not right.', 'autonewshost' ) );
		}
		Store::swap( $invitation->id, Store::CODE, $counted, $hash . '/' . $until . '/0' );
		return null;
	}

	/**
	 * Hash of a code. Six digits are guessed quickly, so a key that is not in the database is part of it.
	 *
	 * @param Invitation $invitation Invitation.
	 * @param string     $code       Code.
	 */
	private static function code_hash( Invitation $invitation, string $code ): string {
		return hash_hmac( 'sha256', 'anh_invitation|' . $invitation->id . '|' . $code, wp_salt( 'auth' ) );
	}

	/**
	 * Checks name and password for a new account.
	 *
	 * @param Invitation          $invitation Invitation.
	 * @param array<string,mixed> $input      `login` and `password`.
	 * @return array<string,string>|\WP_Error Fields for wp_insert_user().
	 */
	private static function account( Invitation $invitation, array $input ) {
		$login    = trim( NewsroomGuard::text( $input['login'] ?? '' ) );
		$password = trim( NewsroomGuard::text( $input['password'] ?? '' ) );
		$errors   = array();
		$illegal  = array_map( 'strtolower', (array) apply_filters( 'illegal_user_logins', array() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- filter of WordPress.
		if ( '' === $login || ! validate_username( $login ) || sanitize_user( $login, true ) !== $login || mb_strlen( $login ) > 60 || in_array( strtolower( $login ), $illegal, true ) ) {
			$errors['login'] = __( 'Choose a user name of letters without accents, digits, spaces and the characters . - _ @, at most 60.', 'autonewshost' );
		} elseif ( username_exists( $login ) || ( is_email( $login ) && 0 !== strcasecmp( $login, $invitation->email ) ) ) {
			$errors['login'] = __( 'This user name is not available. Choose another one.', 'autonewshost' );
		}
		if ( mb_strlen( $password ) < self::PASSWORD_LENGTH || strlen( $password ) > 4096 ) {
			/* translators: %d: number of characters. */
			$errors['password'] = sprintf( __( 'Choose a password with at least %d characters.', 'autonewshost' ), self::PASSWORD_LENGTH );
		} elseif ( str_contains( $password, '\\' ) ) {
			$errors['password'] = __( 'The password may not contain the character "\\".', 'autonewshost' );
		}
		return $errors ? NewsroomGuard::invalid( $errors ) : array(
			'user_login' => $login,
			// The login form of WordPress compares the password with slashes.
			'user_pass'  => wp_slash( $password ),
			'user_email' => wp_slash( $invitation->email ),
			'role'       => get_role( self::WP_ROLE ) ? self::WP_ROLE : '',
		);
	}

	/**
	 * Creates the account. It does not matter whether the site lets visitors register.
	 *
	 * @param array<string,string> $account Fields.
	 * @return int|\WP_Error User id.
	 */
	private static function register( array $account ) {
		$user_id = wp_insert_user( $account );
		return is_wp_error( $user_id ) ? $user_id : self::join( $user_id );
	}

	/**
	 * In a network of sites: makes the person a member of this site only.
	 *
	 * @param int $user_id User id.
	 * @return int|\WP_Error User id.
	 */
	private static function join( int $user_id ) {
		if ( ! is_multisite() || ( is_user_member_of_blog( $user_id ) && get_user_meta( $user_id, 'primary_blog', true ) ) ) {
			return $user_id;
		}
		$added = is_user_member_of_blog( $user_id )
			? update_user_meta( $user_id, 'primary_blog', get_current_blog_id() )
			: add_user_to_blog( get_current_blog_id(), $user_id, self::WP_ROLE );
		return is_wp_error( $added ) ? $added : $user_id;
	}

	/**
	 * Address with only its first letter and the domain, for somebody who has not proven it.
	 *
	 * @param string $email Address.
	 */
	private static function hint( string $email ): string {
		return substr( $email, 0, 1 ) . '…' . (string) strrchr( $email, '@' );
	}

	/**
	 * Error for an invitation that has ended.
	 *
	 * @param string $state State.
	 */
	private static function over( string $state ): \WP_Error {
		$messages = array(
			Invitation::ACCEPTED => __( 'This invitation has been accepted already. Log in to work in the newsroom.', 'autonewshost' ),
			Invitation::EXPIRED  => __( 'This invitation has expired. Ask for it to be sent again.', 'autonewshost' ),
			Invitation::REPLACED => __( 'This invitation has been replaced by a newer one. Use the link in the newest mail.', 'autonewshost' ),
		);
		return new \WP_Error( self::OVER, $messages[ $state ] ?? __( 'This invitation is no longer valid. Ask for a new one.', 'autonewshost' ), $state );
	}

	/**
	 * Error for an invitation whose newsroom, role or permission is gone.
	 */
	private static function lapsed(): \WP_Error {
		return new \WP_Error( self::OVER, __( 'This invitation is no longer valid, because the newsroom, the role or the permission to invite you has changed. Ask for a new one.', 'autonewshost' ) );
	}

	/**
	 * Error for too many tries.
	 *
	 * @param string $message Sentence.
	 */
	private static function limited( string $message ): \WP_Error {
		return new \WP_Error( self::LIMITED, $message );
	}
}
