<?php
/**
 * What editors do with a story: judge and hide statements, release a waiting post, and
 * mark a story as breaking news. The event page and the REST routes of the workspace share it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Breaking\BreakingStage;
use Autonewshost\Newsdesk\Check\Review;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Lang\Target;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * An event belongs to every newsroom whose sources report on it; the right in one of them
 * is enough.
 */
final class Desk {

	public const MISSING  = 'anh_story_missing';
	public const CONFLICT = 'anh_story_conflict';

	/**
	 * Whether an actor may do something with an event. Events without a newsroom are left to
	 * administrators.
	 *
	 * @param Actor  $actor Who acts.
	 * @param string $cap   Capability.
	 * @param int    $event Event id.
	 */
	public static function may( Actor $actor, string $cap, int $event ): bool {
		foreach ( Feeds::newsrooms_of_events( array( $event ) )[ $event ] ?? array() as $newsroom ) {
			if ( Matrix::allowed( $actor, $cap, $newsroom ) ) {
				return true;
			}
		}
		return ! $actor->is_virtual() && user_can( $actor->user_id, 'manage_options' );
	}

	/**
	 * The event if the actor may do this with it, else the error.
	 *
	 * @param Actor  $actor Who acts.
	 * @param string $cap   Capability.
	 * @param int    $id    Event id.
	 * @return object|\WP_Error Event row.
	 */
	public static function event( Actor $actor, string $cap, int $id ) {
		$event = Store::event( $id );
		if ( ! $event ) {
			return new \WP_Error( self::MISSING, __( 'This story does not exist.', 'autonewshost' ) );
		}
		if ( ! self::may( $actor, $cap, $id ) || ! self::section_allows( $actor, 'view', self::path( $event ) ) ) {
			return self::forbidden();
		}
		return $event;
	}

	/**
	 * Whether the section rights let an actor view, check or publish.
	 *
	 * @param Actor  $actor  Who acts.
	 * @param string $action view, check or publish.
	 * @param string $path   Section path.
	 */
	public static function section_allows( Actor $actor, string $action, string $path ): bool {
		$user = get_userdata( $actor->user_id );
		return $user && Rights::allowed( Rights::config(), $action, $path, (array) $user->roles, user_can( $user, 'manage_options' ) );
	}

	/**
	 * Section path of an event, from its last check.
	 *
	 * @param object $event Event row.
	 */
	public static function path( object $event ): string {
		return Rights::event_path( Store::check_details( array( (int) $event->check_id ) )[ (int) $event->check_id ] ?? array() );
	}

	/**
	 * Judges, hides or shows one statement and brings the post of the event up to date.
	 * The caller has checked the right to do so.
	 *
	 * @param int    $event  Event id.
	 * @param string $claim  Text of the statement.
	 * @param string $action One of Review::KEYS, "hide" or "show".
	 * @param string $note   Note to a verdict.
	 * @param string $reason Reason to hide (required) or show.
	 * @param int    $user   User who acts.
	 * @return bool False if nothing was stored.
	 */
	public static function review( int $event, string $claim, string $action, string $note, string $reason, int $user ): bool {
		if ( in_array( $action, Review::KEYS, true ) ) {
			return Review::save( $event, $claim, $action, $note, $user );
		}
		$done = 'hide' === $action && Review::hide( $event, $claim, $reason, $user );
		$done = $done || ( 'show' === $action && Review::show( $event, $claim, $reason, $user ) );
		if ( $done ) {
			// A verdict is internal; only hidden statements change what readers see.
			Publisher::refresh( $event );
		}
		return $done;
	}

	/**
	 * Corrects one statement of an event.
	 *
	 * @param Actor               $actor Who acts.
	 * @param int                 $id    Event id.
	 * @param string              $key   Key of the statement, see Review::key().
	 * @param array<string,mixed> $input `action`, `note`, `reason`; unslashed.
	 * @return int|\WP_Error Event id.
	 */
	public static function correct( Actor $actor, int $id, string $key, array $input ) {
		$event = self::event( $actor, Capabilities::REVIEW_SCRIPTS, $id );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		$text = '';
		foreach ( Store::claims_of( array( $id ), true )[ $id ] ?? array() as $claim ) {
			if ( Review::key( $id, (string) $claim->claim ) === $key ) {
				$text = (string) $claim->claim;
			}
		}
		if ( '' === $text ) {
			return new \WP_Error( self::MISSING, __( 'This statement does not exist (any more).', 'autonewshost' ) );
		}
		$action = sanitize_key( NewsroomGuard::text( $input['action'] ?? '' ) );
		$note   = sanitize_text_field( NewsroomGuard::text( $input['note'] ?? '' ) );
		$reason = sanitize_text_field( NewsroomGuard::text( $input['reason'] ?? '' ) );
		if ( ! in_array( $action, array_merge( Review::KEYS, array( 'hide', 'show' ) ), true ) ) {
			return NewsroomGuard::invalid( array( __( 'Unknown action.', 'autonewshost' ) ) );
		}
		if ( ! self::review( $id, $text, $action, $note, $reason, $actor->user_id ) ) {
			return NewsroomGuard::invalid( array( __( 'Nothing was saved. Hiding a claim needs a reason; showing it needs an existing feedback entry.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'event', $id, 'claim_reviewed', array( 'action' => $action ) );
		return $id;
	}

	/**
	 * Publishes the post of an event that waits for a person.
	 *
	 * @param Actor $actor Who acts.
	 * @param int   $id    Event id.
	 * @return int|\WP_Error Post id.
	 */
	public static function release( Actor $actor, int $id ) {
		$event = self::event( $actor, Capabilities::APPROVE_EPISODES, $id );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		$post = (int) $event->post_id ? get_post( (int) $event->post_id ) : null;
		if ( ! $post || ! in_array( $post->post_status, array( 'pending', 'draft' ), true ) ) {
			return new \WP_Error( self::CONFLICT, __( 'This story has no post that waits for release.', 'autonewshost' ) );
		}
		if ( ! self::section_allows( $actor, 'publish', (string) get_post_meta( $post->ID, '_anh_nd_section_path', true ) ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You may not publish in this section.', 'autonewshost' ) );
		}
		$saved = wp_update_post(
			array(
				'ID'          => $post->ID,
				'post_status' => 'publish',
			),
			true
		);
		if ( is_wp_error( $saved ) || 'publish' !== get_post_status( $post->ID ) ) {
			return NewsroomGuard::invalid( array( __( 'The post could not be published.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'event', $id, 'post_released', array( 'post_id' => $post->ID ) );
		return $post->ID;
	}

	/**
	 * Marks an event as breaking news. No AI is asked, so there must be a headline in the
	 * language of the site.
	 *
	 * @param Actor $actor Who acts.
	 * @param int   $id    Event id.
	 * @return int|\WP_Error Event id.
	 */
	public static function breaking( Actor $actor, int $id ) {
		$event = self::event( $actor, Capabilities::TRIGGER_BREAKING, $id );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		if ( Publisher::breaking_until( $event ) > time() ) {
			return new \WP_Error( self::CONFLICT, __( 'This story is breaking news already.', 'autonewshost' ) );
		}
		if ( ! self::section_allows( $actor, 'publish', self::path( $event ) ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You may not publish in this section.', 'autonewshost' ) );
		}
		if ( '' === (string) Target::run( static fn(): string => Publisher::post_title_of( $event ) ) ) {
			return NewsroomGuard::invalid( array( __( 'There is no headline in the language of this site yet. Please wait for the check.', 'autonewshost' ) ) );
		}
		BreakingStage::mark( $id, 'manual', time() );
		NewsroomGuard::log( $actor, 'event', $id, 'breaking' );
		return $id;
	}

	/**
	 * Error for an event the actor may not touch.
	 */
	private static function forbidden(): \WP_Error {
		return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
	}
}
