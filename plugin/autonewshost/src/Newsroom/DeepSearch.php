<?php
/**
 * The virtual staff member that carries out the counter research of a newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsroom;

use Autonewshost\Data\Log;
use Autonewshost\Newsdesk\Check\ResearchSettings;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Definitions;

defined( 'ABSPATH' ) || exit;

/**
 * Comes with the switch of the newsroom, names who searched and writes it into the log. Without
 * an active member the research of the newsroom waits.
 */
final class DeepSearch {

	/**
	 * Reason a story waits with.
	 */
	public const MISSING = 'no_researcher';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'added_post_meta', array( self::class, 'switched' ), 10, 4 );
		add_action( 'updated_post_meta', array( self::class, 'switched' ), 10, 4 );
		add_filter( 'anh_research_actor', array( self::class, 'actor' ), 5, 2 );
		add_action( 'anh_research_done', array( self::class, 'log' ), 10, 4 );
	}

	/**
	 * The active member of a newsroom with the role, null if there is none.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	public static function member( int $newsroom ): ?StaffMember {
		return Repository::staff( $newsroom, Roles::DEEP_SEARCH )[0] ?? null;
	}

	/**
	 * Gives a newsroom that switches the research on a member, unless it has one. A deactivated
	 * one counts: somebody wants the research to rest.
	 *
	 * @param mixed  $meta_id Meta id.
	 * @param int    $post_id Post id.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Stored value.
	 */
	public static function switched( $meta_id, $post_id, $key, $value ): void {
		$post_id = (int) $post_id;
		if ( ResearchSettings::META !== $key || empty( $value['enabled'] ) || ! Repository::find( $post_id ) || Repository::staff( $post_id, Roles::DEEP_SEARCH, false ) ) {
			return;
		}
		Repository::save_staff(
			array(
				'newsroom_id' => $post_id,
				'role'        => Roles::DEEP_SEARCH,
				/* translators: %s: role, e.g. "Editor". */
				'name'        => sprintf( __( 'Virtual staff: %s', 'autonewshost' ), Roles::all()[ Roles::DEEP_SEARCH ] ),
				'biography'   => __( 'Searches for further independent reports on stories only one medium reports.', 'autonewshost' ),
			)
		);
	}

	/**
	 * Filter `anh_research_actor`.
	 *
	 * @param mixed $actor    Nobody in particular.
	 * @param int   $newsroom Newsroom id.
	 * @return array{id:int,name:string}|\WP_Error
	 */
	public static function actor( $actor, $newsroom ) {
		$member = Repository::find( (int) $newsroom ) ? self::member( (int) $newsroom ) : null;
		if ( ! $member || ! in_array( Capabilities::COUNTER_RESEARCH, Definitions::capabilities( Roles::DEEP_SEARCH ), true ) ) {
			return new \WP_Error( self::MISSING );
		}
		return array(
			'id'   => $member->id,
			'name' => $member->name,
		);
	}

	/**
	 * Action `anh_research_done`: who searched, if a search went out.
	 *
	 * @param int                 $event_id Story.
	 * @param int                 $newsroom Newsroom that pays.
	 * @param string              $status   Status.
	 * @param array<string,mixed> $record   Record of the search.
	 */
	public static function log( $event_id, $newsroom, $status, $record ): void {
		$member = (int) ( $record['actor']['id'] ?? 0 );
		if ( $member && '' !== (string) ( $record['query'] ?? '' ) ) {
			Log::add(
				'event',
				(int) $event_id,
				'counter_research',
				Log::VIRTUAL,
				$member,
				array(
					'newsroom_id' => (int) $newsroom,
					'status'      => (string) $status,
					'manual'      => ! empty( $record['manual'] ),
				)
			);
		}
	}
}
