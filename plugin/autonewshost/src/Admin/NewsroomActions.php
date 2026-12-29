<?php
/**
 * Changes to newsrooms, their virtual staff and their real users.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Newsroom\ServiceAccount;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Staff\Presenters;
use Autonewshost\Writing\Persons;

defined( 'ABSPATH' ) || exit;

/**
 * Every method checks the actor's rights and the input. The nonce is checked
 * by the caller that takes the HTTP request. Input is unslashed.
 */
final class NewsroomActions {

	/**
	 * Creates a newsroom ($id 0) or changes it.
	 *
	 * With `virtual_staff` a new newsroom gets one virtual member per role. A real
	 * user who creates a newsroom is assigned to it.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input name, description, ressorts, language, style, virtual_staff.
	 * @param int                 $id    Newsroom id, 0 for a new one.
	 * @return int|\WP_Error Newsroom id.
	 */
	public static function save_newsroom( Actor $actor, array $input, int $id = 0 ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSROOMS, $id ? $id : null );
		if ( $denied ) {
			return $denied;
		}
		$data = array(
			'name'        => sanitize_text_field( NewsroomGuard::text( $input['name'] ?? '' ) ),
			'description' => NewsroomGuard::text( $input['description'] ?? '' ),
			'ressorts'    => NewsroomGuard::lines( $input['ressorts'] ?? '' ),
			'language'    => strtolower( trim( NewsroomGuard::text( $input['language'] ?? '' ) ) ),
			'style'       => is_array( $input['style'] ?? null ) ? array_map( array( NewsroomGuard::class, 'text' ), $input['style'] ) : array(),
		);
		foreach ( array( 'topics_first', 'topics_never' ) as $field ) {
			if ( isset( $input['style'][ $field ] ) ) {
				$data['style'][ $field ] = implode( "\n", NewsroomGuard::lines( $input['style'][ $field ] ) );
			}
		}
		// Whoever saves the tone has seen it; from then on it counts.
		unset( $data['style']['tone_confirmed'] );
		if ( isset( $data['style']['tone'] ) ) {
			$data['style']['tone_confirmed'] = '1';
		}
		$stored = $id ? Repository::find( $id ) : null;
		$errors = array_merge(
			self::style_errors( $data['style'] ),
			Persons::errors( __( 'Tone', 'autonewshost' ), $data['style']['tone'] ?? '', $stored->style['tone'] ?? '' )
		);
		if ( '' === $data['name'] ) {
			$errors[] = __( 'The newsroom needs a name.', 'autonewshost' );
		}
		if ( ! preg_match( '/^([a-z]{2,3})?$/', $data['language'] ) ) {
			$errors[] = __( 'The language of a newsroom must be a code such as de or en.', 'autonewshost' );
		}
		if ( $id && ! $stored ) {
			$errors[] = __( 'This newsroom does not exist or is deactivated.', 'autonewshost' );
		}
		if ( $errors ) {
			return NewsroomGuard::invalid( $errors );
		}
		$saved = Repository::save_newsroom( $id ? array( 'id' => $id ) + $data : $data );
		if ( ! $saved ) {
			return NewsroomGuard::invalid( array( __( 'The newsroom could not be saved.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'newsroom', $saved, $id ? 'updated' : 'created' );
		if ( ! $id ) {
			if ( ! $actor->is_virtual() ) {
				self::assign( $actor->user_id, $saved );
			}
			if ( ! empty( $input['virtual_staff'] ) ) {
				self::add_virtual_staff( $saved );
			}
		}
		return $saved;
	}

	/**
	 * What is wrong with the style and the orientation.
	 *
	 * @param array<string,string> $style Fields sent.
	 * @return string[]
	 */
	private static function style_errors( array $style ): array {
		$labels = array(
			'station_name' => __( 'Station name', 'autonewshost' ),
			'tone'         => __( 'Tone', 'autonewshost' ),
			'greeting'     => __( 'Greeting', 'autonewshost' ),
			'sign_off'     => __( 'Sign-off', 'autonewshost' ),
			'audience'     => __( 'Audience', 'autonewshost' ),
			'region'       => __( 'Region', 'autonewshost' ),
			'topics_first' => __( 'Topics first', 'autonewshost' ),
			'topics_never' => __( 'Topics never', 'autonewshost' ),
		);
		$errors = array();
		foreach ( $labels as $field => $label ) {
			$errors = array_merge( $errors, self::too_long( $label, $style[ $field ] ?? '', Repository::STYLE_FIELDS[ $field ] ) );
		}
		if ( ! in_array( $style['knowledge'] ?? '', array( '', ...Repository::KNOWLEDGE ), true ) ) {
			$errors[] = __( 'Choose one of the levels for the prior knowledge.', 'autonewshost' );
		}
		return $errors;
	}

	/**
	 * The error if a text is too long.
	 *
	 * @param string $label Name of the field.
	 * @param string $text  Text.
	 * @param int    $limit Highest number of characters.
	 * @return string[] Empty if it fits.
	 */
	public static function too_long( string $label, string $text, int $limit ): array {
		if ( mb_strlen( str_replace( "\r\n", "\n", trim( $text ) ) ) <= $limit ) {
			return array();
		}
		/* translators: 1: name of a field, 2: number of characters. */
		return array( sprintf( __( '%1$s: %2$d characters at most.', 'autonewshost' ), $label, $limit ) );
	}

	/**
	 * Activates or deactivates a newsroom. Nothing is deleted; the default
	 * newsroom stays active.
	 *
	 * @param Actor $actor  Who acts.
	 * @param int   $id     Newsroom id.
	 * @param bool  $active New state.
	 * @return int|\WP_Error Newsroom id.
	 */
	public static function set_newsroom_active( Actor $actor, int $id, bool $active ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSROOMS, $id );
		if ( $denied ) {
			return $denied;
		}
		if ( get_post_type( $id ) !== PostTypes::NEWSROOM ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom does not exist.', 'autonewshost' ) ) );
		}
		if ( ! $active && Seeder::DEFAULT_KEY === get_post_meta( $id, Repository::META_KEY, true ) ) {
			return NewsroomGuard::invalid( array( __( 'The default newsroom cannot be deactivated.', 'autonewshost' ) ) );
		}
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => $active ? 'publish' : 'draft',
			)
		);
		NewsroomGuard::log( $actor, 'newsroom', $id, $active ? 'activated' : 'deactivated' );
		return $id;
	}

	/**
	 * Deletes a newsroom with its virtual staff. Sources go to the default newsroom.
	 *
	 * @param Actor $actor     Who acts.
	 * @param int   $id        Newsroom id.
	 * @param bool  $confirmed Whether the actor has confirmed what happens to the sources.
	 * @return int|\WP_Error Id of the deleted newsroom.
	 */
	public static function delete_newsroom( Actor $actor, int $id, bool $confirmed ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSROOMS, $id );
		if ( $denied ) {
			return $denied;
		}
		if ( get_post_type( $id ) !== PostTypes::NEWSROOM ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom does not exist.', 'autonewshost' ) ) );
		}
		if ( Seeder::DEFAULT_KEY === get_post_meta( $id, Repository::META_KEY, true ) ) {
			return NewsroomGuard::invalid( array( __( 'The default newsroom cannot be deleted.', 'autonewshost' ) ) );
		}
		if ( Repository::shows( $id ) ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom still has shows. Move them to another newsroom first, or deactivate the newsroom.', 'autonewshost' ) ) );
		}
		if ( ! $confirmed ) {
			return NewsroomGuard::invalid( array( __( 'Please confirm that the newsroom is to be deleted.', 'autonewshost' ) ) );
		}
		$name    = get_post_field( 'post_title', $id, 'raw' );
		$sources = Feeds::ready() ? count( Feeds::sources_of( $id ) ) : 0;
		if ( ! Repository::delete_newsroom( $id ) ) {
			return NewsroomGuard::invalid( array( __( 'The newsroom could not be deleted.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log(
			$actor,
			'newsroom',
			$id,
			'deleted',
			array(
				'name'          => $name,
				'sources_moved' => $sources,
			)
		);
		return $id;
	}

	/**
	 * Creates a virtual staff member ($id 0) or changes one. The newsroom of an
	 * existing member never changes.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input newsroom_id (new only), name, role, biography, voice, images, duties;
	 *                                   speaking_style is only checked here, StaffActions stores it.
	 * @param int                 $id    Staff id, 0 for a new one.
	 * @return int|\WP_Error Staff id.
	 */
	public static function save_staff( Actor $actor, array $input, int $id = 0 ) {
		$member = $id ? Repository::member( $id ) : null;
		if ( $id && ! $member ) {
			return NewsroomGuard::invalid( array( __( 'This staff member does not exist.', 'autonewshost' ) ) );
		}
		$newsroom = $member ? $member->newsroom_id : (int) NewsroomGuard::text( $input['newsroom_id'] ?? 0 );
		$denied   = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		$data   = array(
			'name'      => sanitize_text_field( NewsroomGuard::text( $input['name'] ?? '' ) ),
			'role'      => sanitize_key( NewsroomGuard::text( $input['role'] ?? '' ) ),
			'biography' => NewsroomGuard::text( $input['biography'] ?? '' ),
			'voice'     => NewsroomGuard::text( $input['voice'] ?? '' ),
			'duties'    => NewsroomGuard::lines( $input['duties'] ?? '' ),
		);
		$errors = self::too_long( __( 'Way of speaking', 'autonewshost' ), NewsroomGuard::text( $input['speaking_style'] ?? '' ), Presenters::MAX_SPEAKING );
		if ( '' === $data['name'] ) {
			$errors[] = __( 'The staff member needs a name.', 'autonewshost' );
		}
		if ( ! Roles::exists( $data['role'] ) ) {
			$errors[] = __( 'Unknown role.', 'autonewshost' );
		}
		if ( ! Repository::find( $newsroom ) ) {
			$errors[] = __( 'This newsroom does not exist or is deactivated.', 'autonewshost' );
		}
		$data['images'] = array();
		foreach ( preg_split( '/[\s,]+/', NewsroomGuard::text( $input['images'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY ) as $image ) {
			if ( ! ctype_digit( $image ) || ! wp_attachment_is_image( (int) $image ) ) {
				/* translators: %s: entered value. */
				$errors[] = sprintf( __( '"%s" is not an image of the media library.', 'autonewshost' ), sanitize_text_field( $image ) );
				continue;
			}
			$data['images'][] = (int) $image;
		}
		if ( $errors ) {
			return NewsroomGuard::invalid( $errors );
		}
		$saved = Repository::save_staff( $data + ( $id ? array( 'id' => $id ) : array( 'newsroom_id' => $newsroom ) ) );
		if ( ! $saved ) {
			return NewsroomGuard::invalid( array( __( 'The staff member could not be saved.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'staff', $saved, $id ? 'updated' : 'created' );
		return $saved;
	}

	/**
	 * Activates or deactivates a virtual staff member.
	 *
	 * @param Actor $actor  Who acts.
	 * @param int   $id     Staff id.
	 * @param bool  $active New state.
	 * @return int|\WP_Error Staff id.
	 */
	public static function set_staff_active( Actor $actor, int $id, bool $active ) {
		$member = Repository::member( $id );
		if ( ! $member ) {
			return NewsroomGuard::invalid( array( __( 'This staff member does not exist.', 'autonewshost' ) ) );
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, $member->newsroom_id );
		if ( $denied ) {
			return $denied;
		}
		Repository::set_active( $id, $active );
		NewsroomGuard::log( $actor, 'staff', $id, $active ? 'activated' : 'deactivated' );
		return $id;
	}

	/**
	 * Assigns a real user, given by login name or e-mail address, to a newsroom.
	 * What the user may do there comes from their WordPress roles.
	 *
	 * @param Actor  $actor    Who acts.
	 * @param int    $newsroom Newsroom id.
	 * @param string $login    Login name or e-mail address.
	 * @return int|\WP_Error User id.
	 */
	public static function add_user( Actor $actor, int $newsroom, string $login ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSROOMS, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		$login = trim( $login );
		$user  = get_user_by( is_email( $login ) ? 'email' : 'login', $login );
		if ( ! $user && is_email( $login ) ) {
			$user = get_user_by( 'login', $login );
		}
		if ( ! $user || ServiceAccount::is_service_account( (int) $user->ID ) || ! Repository::find( $newsroom ) ) {
			return NewsroomGuard::invalid( array( __( 'No such user.', 'autonewshost' ) ) );
		}
		self::assign( (int) $user->ID, $newsroom );
		NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'user_added', array( 'user_id' => (int) $user->ID ) );
		return (int) $user->ID;
	}

	/**
	 * Removes a real user from a newsroom.
	 *
	 * @param Actor $actor    Who acts.
	 * @param int   $newsroom Newsroom id.
	 * @param int   $user_id  User id.
	 * @return int|\WP_Error User id.
	 */
	public static function remove_user( Actor $actor, int $newsroom, int $user_id ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSROOMS, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		if ( ! Membership::has( $user_id, $newsroom ) ) {
			return NewsroomGuard::invalid( array( __( 'This user is not assigned to the newsroom.', 'autonewshost' ) ) );
		}
		// Written directly: Membership::set() would drop assignments to deactivated newsrooms.
		update_user_meta( $user_id, Membership::META, array_values( array_diff( Membership::get( $user_id ), array( $newsroom ) ) ) );
		NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'user_removed', array( 'user_id' => $user_id ) );
		return $user_id;
	}

	/**
	 * Adds a newsroom to a real user. Written directly: Membership::set() would
	 * drop assignments to deactivated newsrooms.
	 *
	 * @param int $user_id  User id.
	 * @param int $newsroom Existing newsroom id.
	 */
	private static function assign( int $user_id, int $newsroom ): void {
		update_user_meta( $user_id, Membership::META, array_values( array_unique( array_merge( Membership::get( $user_id ), array( $newsroom ) ) ) ) );
	}

	/**
	 * One virtual member for every role.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	private static function add_virtual_staff( int $newsroom ): void {
		foreach ( Roles::all() as $role => $label ) {
			Repository::save_staff(
				array(
					'newsroom_id' => $newsroom,
					'role'        => $role,
					/* translators: %s: role, e.g. "Editor". */
					'name'        => sprintf( __( 'Virtual staff: %s', 'autonewshost' ), $label ),
				)
			);
		}
	}
}
