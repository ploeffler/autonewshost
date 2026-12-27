<?php
/**
 * Read access to checked events.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

defined( 'ABSPATH' ) || exit;

/**
 * The only way Autonewshost reads Cross-Source Fact Check data. Implementations never write.
 */
interface EventSource {

	/**
	 * Events with activity (report, check or breaking mark) at or after a time, newest first.
	 *
	 * @param int                 $ts     Unix time.
	 * @param array<string,mixed> $filter See Filter.
	 * @return Event[]
	 */
	public function events_since( int $ts, array $filter = array() ): array;

	/**
	 * One event.
	 *
	 * @param int $id Event id.
	 */
	public function event( int $id ): ?Event;

	/**
	 * Claims of an event in their order; claims hidden by the editors are left out.
	 *
	 * @param int $event_id Event id.
	 * @return Claim[]
	 */
	public function claims( int $event_id ): array;

	/**
	 * Reports behind an event, oldest first.
	 *
	 * @param int $event_id Event id.
	 * @return SourceRef[]
	 */
	public function sources( int $event_id ): array;

	/**
	 * Id of the published post of an event, null if there is none.
	 *
	 * @param int $event_id Event id.
	 */
	public function post_for( int $event_id ): ?int;
}
