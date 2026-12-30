<?php
/**
 * Where invitations are kept.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Einladung;

use Autonewshost\Data\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Internal post type `anh_invitation`: parent is the newsroom, author the inviting person. Links
 * and codes are stored as hashes only. Maintenance\Uninstall removes every post of an `anh_` type.
 *
 * Two requests may run at the same time, so state and counters change with swap(), which only one
 * of them wins.
 */
final class Store {

	public const TYPE = 'anh_invitation';

	/**
	 * Days a link can be used.
	 */
	public const DAYS = 7;

	public const TRIES = '_anh_invitation_tries';
	public const CODE  = '_anh_invitation_code';
	public const CODES = '_anh_invitation_codes';

	private const EMAIL    = '_anh_invitation_email';
	private const ROLE     = '_anh_invitation_role';
	private const MESSAGE  = '_anh_invitation_message';
	private const LANGUAGE = '_anh_invitation_language';
	private const STATE    = '_anh_invitation_state';
	private const END      = '_anh_invitation_end';
	private const SENT     = '_anh_invitation_sent';
	private const MAILED   = '_anh_invitation_mailed';
	private const LINKS    = '_anh_invitation_links';

	/**
	 * Most entries handled in one run of the cleanup; the next run goes on.
	 */
	private const BATCH = 500;

	/**
	 * Registers the post type.
	 */
	public static function register(): void {
		register_post_type(
			self::TYPE,
			array(
				'public'              => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'rewrite'             => false,
				'query_var'           => false,
				'can_export'          => false,
				'delete_with_user'    => false,
				'supports'            => false,
				// Own capability type that no role has.
				'capability_type'     => self::TYPE,
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Creates an invitation. It cannot be used before renew() has given it links.
	 *
	 * @param int    $newsroom Newsroom id.
	 * @param int    $inviter  User id.
	 * @param string $email    Address.
	 * @param string $role     Role key.
	 * @param string $message  Message.
	 * @param string $language Language code.
	 * @return int Id, 0 on failure.
	 */
	public static function create( int $newsroom, int $inviter, string $email, string $role, string $message, string $language ): int {
		return (int) wp_insert_post(
			array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				'post_parent' => $newsroom,
				'post_author' => $inviter,
				'meta_input'  => wp_slash(
					array(
						self::EMAIL    => $email,
						self::ROLE     => $role,
						self::MESSAGE  => $message,
						self::LANGUAGE => $language,
						self::STATE    => Invitation::OPEN,
						self::END      => time() + self::DAYS * DAY_IN_SECONDS,
						self::SENT     => time(),
						self::MAILED   => 0,
					)
				),
			)
		);
	}

	/**
	 * New links for seven days; earlier links and codes end, the counters start again.
	 *
	 * @param int $id      Invitation.
	 * @param int $inviter User who sends it and is responsible from now on.
	 * @return array{mail:string,copy:string} Secrets, known only here and now.
	 */
	public static function renew( int $id, int $inviter ): array {
		$secrets = array(
			'mail' => $id . '-' . bin2hex( random_bytes( 32 ) ),
			'copy' => $id . '-' . bin2hex( random_bytes( 32 ) ),
		);
		update_post_meta( $id, self::LINKS, implode( ' ', array_map( array( self::class, 'hash' ), $secrets ) ) );
		delete_post_meta( $id, self::CODE );
		update_post_meta( $id, self::CODES, '0/0' );
		update_post_meta( $id, self::TRIES, '0/' );
		update_post_meta( $id, self::END, time() + self::DAYS * DAY_IN_SECONDS );
		update_post_meta( $id, self::SENT, time() );
		if ( (int) get_post_field( 'post_author', $id ) !== $inviter ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_author' => $inviter,
				)
			);
		}
		return $secrets;
	}

	/**
	 * Notes whether the last mail has been handed over.
	 *
	 * @param int  $id     Invitation.
	 * @param bool $mailed Whether it has.
	 */
	public static function mailed( int $id, bool $mailed ): void {
		update_post_meta( $id, self::MAILED, $mailed ? 1 : 0 );
	}

	/**
	 * One invitation, read from the database.
	 *
	 * @param int $id Id.
	 */
	public static function get( int $id ): ?Invitation {
		wp_cache_delete( $id, 'post_meta' );
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || self::TYPE !== $post->post_type ) {
			return null;
		}
		$meta  = static fn( string $key ): string => (string) get_post_meta( $id, $key, true );
		$state = $meta( self::STATE );
		$end   = (int) $meta( self::END );
		return new Invitation(
			$id,
			(int) $post->post_parent,
			(int) $post->post_author,
			$meta( self::EMAIL ),
			$meta( self::ROLE ),
			$meta( self::MESSAGE ),
			$meta( self::LANGUAGE ),
			// The cleanup writes this once a day.
			Invitation::OPEN === $state && $end <= time() ? Invitation::EXPIRED : $state,
			$end,
			(int) $meta( self::SENT ),
			(bool) $meta( self::MAILED )
		);
	}

	/**
	 * The invitation of a link.
	 *
	 * @param string $secret Secret of the link.
	 * @return array{0:Invitation,1:bool}|null With whether the link proves the address: the one in the mail does.
	 */
	public static function find( string $secret ): ?array {
		if ( ! preg_match( '/^(\d{1,18})-[a-f0-9]{64}$/D', $secret, $match ) ) {
			return null;
		}
		$invitation = self::get( (int) $match[1] );
		if ( ! $invitation ) {
			return null;
		}
		$hashes = explode( ' ', (string) get_post_meta( $invitation->id, self::LINKS, true ) ) + array( '', '' );
		$hash   = self::hash( $secret );
		if ( hash_equals( $hashes[0], $hash ) ) {
			return array( $invitation, true );
		}
		return hash_equals( $hashes[1], $hash ) ? array( $invitation, false ) : null;
	}

	/**
	 * Invitations of a newsroom that wait or have expired, newest first.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return Invitation[]
	 */
	public static function pending( int $newsroom ): array {
		return self::query(
			array(
				'post_parent' => $newsroom,
				'meta_key'    => self::STATE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- few rows per newsroom.
				'meta_value'  => array( Invitation::OPEN, Invitation::EXPIRED ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'orderby'     => 'ID',
				'order'       => 'DESC',
			)
		);
	}

	/**
	 * Invitations to an address, whatever their state.
	 *
	 * @param string $email Address.
	 * @return Invitation[]
	 */
	public static function to( string $email ): array {
		return '' === $email ? array() : self::query(
			array(
				'meta_key'   => self::EMAIL, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- rare: an administrator answers a request.
				'meta_value' => $email, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
	}

	/**
	 * Changes the state, if it still is the expected one.
	 *
	 * @param int    $id   Invitation.
	 * @param string $from Expected state.
	 * @param string $to   New state.
	 * @return bool Whether this request has changed it.
	 */
	public static function move( int $id, string $from, string $to ): bool {
		return self::swap( $id, self::STATE, $from, $to );
	}

	/**
	 * Ends an invitation that waits or has expired. The 30 days until it is deleted start now.
	 *
	 * @param int    $id Invitation.
	 * @param string $to State.
	 * @return bool Whether this request has ended it.
	 */
	public static function close( int $id, string $to ): bool {
		if ( ! self::move( $id, Invitation::OPEN, $to ) && ! self::move( $id, Invitation::EXPIRED, $to ) ) {
			return false;
		}
		self::ended( $id );
		return true;
	}

	/**
	 * Notes that an invitation has ended now.
	 *
	 * @param int $id Invitation.
	 */
	public static function ended( int $id ): void {
		update_post_meta( $id, self::END, time() );
	}

	/**
	 * Replaces a value, if it still is the expected one. Of two requests one succeeds.
	 *
	 * @param int    $id   Invitation.
	 * @param string $key  Meta key.
	 * @param string $from Expected value. Never "" or "0", which WordPress takes for "any".
	 * @param string $to   New value.
	 */
	public static function swap( int $id, string $key, string $from, string $to ): bool {
		$done = ! empty( $from ) && $from !== $to && metadata_exists( 'post', $id, $key ) && false !== update_post_meta( $id, $key, $to, $from );
		wp_cache_delete( $id, 'post_meta' );
		return $done;
	}

	/**
	 * Counts one more try on the links.
	 *
	 * @param int $id  Invitation.
	 * @param int $max Most tries.
	 * @return bool False if there are none left.
	 */
	public static function count_try( int $id, int $max ): bool {
		$stored = (string) get_post_meta( $id, self::TRIES, true );
		return (int) $stored < $max && self::swap( $id, self::TRIES, $stored, ( (int) $stored + 1 ) . '/' );
	}

	/**
	 * Marks what has expired, and deletes what ended some time ago, with the address.
	 *
	 * @param int $now  Unix time.
	 * @param int $days Days to keep it.
	 */
	public static function clean( int $now, int $days ): void {
		$ended = static fn( int $before ): array => array(
			'key'     => self::END,
			'value'   => $before,
			'compare' => '<',
			'type'    => 'NUMERIC',
		);
		foreach ( self::query(
			array(
				'numberposts' => self::BATCH,
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a day.
					$ended( $now ),
					array(
						'key'   => self::STATE,
						'value' => Invitation::OPEN,
					),
				),
			)
		) as $invitation ) {
			if ( self::move( $invitation->id, Invitation::OPEN, Invitation::EXPIRED ) ) {
				self::log( $invitation, 'invitation_expired', 0 );
			}
		}
		foreach ( self::query(
			array(
				'numberposts' => self::BATCH,
				'meta_query'  => array( $ended( $now - $days * DAY_IN_SECONDS ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a day.
			)
		) as $invitation ) {
			self::delete( $invitation->id );
		}
	}

	/**
	 * Deletes an invitation with everything stored about it.
	 *
	 * @param int $id Invitation.
	 */
	public static function delete( int $id ): bool {
		return (bool) wp_delete_post( $id, true );
	}

	/**
	 * Writes to the log of the newsroom, without address, link and code.
	 *
	 * @param Invitation          $invitation Invitation.
	 * @param string              $action     What happened.
	 * @param int                 $user_id    Who did it, 0 for the system.
	 * @param array<string,mixed> $details    Further data.
	 */
	public static function log( Invitation $invitation, string $action, int $user_id, array $details = array() ): void {
		Log::add(
			'newsroom',
			$invitation->newsroom,
			$action,
			$user_id ? Log::REAL : Log::VIRTUAL,
			$user_id,
			array(
				'invitation' => $invitation->id,
				'role'       => $invitation->role,
			) + $details
		);
	}

	/**
	 * Hash of a secret with 256 random bits, which needs no salt.
	 *
	 * @param string $secret Secret.
	 */
	private static function hash( string $secret ): string {
		return hash( 'sha256', $secret );
	}

	/**
	 * Reads invitations.
	 *
	 * @param array<string,mixed> $args Arguments of get_posts().
	 * @return Invitation[]
	 */
	private static function query( array $args ): array {
		$ids = get_posts(
			$args + array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		return array_values( array_filter( array_map( array( self::class, 'get' ), $ids ) ) );
	}
}
