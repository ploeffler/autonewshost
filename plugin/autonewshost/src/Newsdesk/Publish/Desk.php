<?php
/**
 * What editors do with a story: judge and hide statements, check it again, find an image,
 * release a waiting post, and mark a story as breaking news. The event page and the REST routes of the workspace share it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Breaking\BreakingStage;
use Autonewshost\Newsdesk\Check\CheckStage;
use Autonewshost\Newsdesk\Check\CounterResearch;
use Autonewshost\Newsdesk\Check\ResearchSettings;
use Autonewshost\Newsdesk\Check\Review;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Lang\Target;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Assignments;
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
	public const FAILED   = 'anh_unavailable';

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
		return $user && Rights::allowed( Rights::config(), $action, $path, Assignments::wp_roles( $user ), user_can( $user, 'manage_options' ) );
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
		if ( $actor->is_virtual() && CounterResearch::nothing_found( $event ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'Only a person can release a story that nobody else reports.', 'autonewshost' ) );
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
	 * Whether an actor may start a check of an event. Where section rights choose the groups that
	 * check, they count as well.
	 *
	 * @param Actor  $actor Who acts.
	 * @param object $event Event row.
	 */
	public static function may_check( Actor $actor, object $event ): bool {
		$path = self::path( $event );
		return self::may( $actor, Capabilities::REVIEW_SCRIPTS, (int) $event->id )
			&& ( ! Rights::roles_for( Rights::config(), 'check', $path ) || self::section_allows( $actor, 'check', $path ) );
	}

	/**
	 * Checks an event again. The result applies in every newsroom whose sources report on it.
	 *
	 * @param Actor $actor Who acts.
	 * @param int   $id    Event id.
	 * @return int|\WP_Error Event id.
	 */
	public static function recheck( Actor $actor, int $id ) {
		$event = self::event( $actor, Capabilities::REVIEW_SCRIPTS, $id );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		if ( ! self::may_check( $actor, $event ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You may not check stories in this section.', 'autonewshost' ) );
		}
		ignore_user_abort( true ); // A check that was paid for is stored, even if the browser gave up waiting.
		$result = Rights::internal( static fn(): array => CheckStage::check_event( $id ) );
		if ( in_array( $result['status'], array( 'waiting', 'running' ), true ) ) {
			return new \WP_Error( self::CONFLICT, $result['error'] );
		}
		NewsroomGuard::log( $actor, 'event', $id, 'checked_again', array( 'status' => $result['status'] ) );
		if ( 'error' === $result['status'] ) {
			// The message of the AI can name the connection and its limit.
			return new \WP_Error( self::FAILED, __( 'The check did not work. The story stays as it was. Please try again later.', 'autonewshost' ) );
		}
		return $id;
	}

	/**
	 * Newsrooms of a story that have the counter research switched on.
	 *
	 * @param int $id Event id.
	 * @return int[]
	 */
	public static function research_newsrooms( int $id ): array {
		return array_values(
			array_filter(
				Feeds::newsrooms_of_events( array( $id ) )[ $id ] ?? array(),
				static fn( int $newsroom ): bool => ResearchSettings::get( $newsroom )['enabled']
			)
		);
	}

	/**
	 * Whether an actor may start the counter research of a story: the right in a newsroom that
	 * has it switched on, and the section rights of a check.
	 *
	 * @param Actor  $actor Who acts.
	 * @param object $event Event row.
	 */
	public static function may_research( Actor $actor, object $event ): bool {
		$path = self::path( $event );
		if ( Rights::roles_for( Rights::config(), 'check', $path ) && ! self::section_allows( $actor, 'check', $path ) ) {
			return false;
		}
		foreach ( self::research_newsrooms( (int) $event->id ) as $newsroom ) {
			if ( Matrix::allowed( $actor, Capabilities::COUNTER_RESEARCH, $newsroom ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Searches further reports of a story now and checks it with what was found.
	 *
	 * @param Actor $actor Who acts.
	 * @param int   $id    Event id.
	 * @return int|\WP_Error Event id.
	 */
	public static function research( Actor $actor, int $id ) {
		$event = self::event( $actor, Capabilities::VIEW, $id );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		if ( ! self::may_research( $actor, $event ) ) {
			return self::forbidden();
		}
		ignore_user_abort( true ); // A search that was paid for is stored.
		$result = Rights::internal( static fn(): array => CounterResearch::run_event( $id, true ) );
		if ( CounterResearch::SKIPPED === $result['status'] ) {
			return new \WP_Error(
				self::CONFLICT,
				'running' === $result['reason']
					? __( 'The counter research of this story is running right now.', 'autonewshost' )
					: __( 'This story needs no counter research.', 'autonewshost' )
			);
		}
		NewsroomGuard::log( $actor, 'event', $id, 'counter_research_started', array( 'status' => $result['status'] ) );
		return $id;
	}

	/**
	 * Post of an event whose image an actor may change.
	 *
	 * @param Actor $actor Who acts.
	 * @param int   $id    Event id.
	 * @return int|\WP_Error Post id.
	 */
	private static function image_post( Actor $actor, int $id ) {
		$event = self::event( $actor, Capabilities::MANAGE_MEDIA, $id );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		$status = (int) $event->post_id ? get_post_status( (int) $event->post_id ) : false;
		return $status && 'trash' !== $status ? (int) $event->post_id : new \WP_Error( self::CONFLICT, __( 'This story has no post yet.', 'autonewshost' ) );
	}

	/**
	 * Why the post of an event has no image of its own, see StoryImage::state().
	 *
	 * @param Actor $actor Who asks.
	 * @param int   $id    Event id.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function image_state( Actor $actor, int $id ) {
		$post = self::image_post( $actor, $id );
		return is_wp_error( $post ) ? $post : StoryImage::state( $post, $id );
	}

	/**
	 * Finds or makes an image for the post of an event.
	 *
	 * @param Actor $actor    Who acts.
	 * @param int   $id       Event id.
	 * @param bool  $overrule Overrule the softer reasons against an image.
	 * @return bool|\WP_Error Whether the post has an image of its own now.
	 */
	public static function create_image( Actor $actor, int $id, bool $overrule ) {
		$post = self::image_post( $actor, $id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		ignore_user_abort( true );
		$refused = StoryImage::create( $post, $id, $overrule );
		if ( '' !== $refused ) {
			return new \WP_Error( self::CONFLICT, $refused );
		}
		$done = StoryImage::has_own( $post );
		NewsroomGuard::log(
			$actor,
			'event',
			$id,
			'image_tried',
			array(
				'post_id'  => $post,
				'overrule' => $overrule,
				'found'    => $done,
			)
		);
		return $done;
	}

	/**
	 * Error for an event the actor may not touch.
	 */
	private static function forbidden(): \WP_Error {
		return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
	}
}
