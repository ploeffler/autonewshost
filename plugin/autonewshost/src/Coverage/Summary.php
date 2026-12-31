<?php
/**
 * In a few numbers: why a selection found nothing.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Coverage;

use Autonewshost\Approval\Status;
use Autonewshost\Data\Log;
use Autonewshost\Selection\Reason;
use Autonewshost\Staff\Presenters;

defined( 'ABSPATH' ) || exit;

/**
 * Counts the reasons of a record. Only numbers, no stories, so everybody who sees the show may see it.
 */
final class Summary {

	/**
	 * Codes besides those of Selection\Reason: chosen without becoming a text, and ratings that
	 * a show accepts by a switch of their own.
	 */
	public const CHOSEN  = 'chosen';
	public const SPECIAL = 'special_rating';

	/**
	 * Skipped before or without a look at the stories; an older record explains nothing then.
	 */
	private const OTHER_CAUSES = array( 'missing: ', 'limit: ', 'no_focus', 'no_ai' );

	/**
	 * Numbers of a record.
	 *
	 * @param array{chosen:int[],skipped:array<int,array{0:int,1:string,2:string}>,cut:int} $record Result of Archive::get() or Archive::record().
	 * @param array<string,mixed>                                                           $show   Template.
	 * @return array{checked:int,reasons:array<int,array{code:string,count:int}>,waiting:int,cut:int,own_sections:bool}
	 *         `checked`: stories with a checked post, by `reasons`; `waiting`: those without one;
	 *         `own_sections`: the show has sections of its own instead of those of the newsroom.
	 */
	public static function of_record( array $record, array $show ): array {
		$counts  = array_filter( array( self::CHOSEN => count( $record['chosen'] ) ) );
		$waiting = 0;
		foreach ( $record['skipped'] as list( , $code, $detail ) ) {
			if ( Reason::NEWSROOM === $code ) {
				continue;
			}
			if ( in_array( $code, array( Reason::NO_POST, Reason::HELD ), true ) ) {
				++$waiting;
				continue;
			}
			if ( Reason::RATING === $code && in_array( $detail, array( 'contradictory', 'unverifiable' ), true ) ) {
				$code = self::SPECIAL;
			}
			$counts[ $code ] = ( $counts[ $code ] ?? 0 ) + 1;
		}
		arsort( $counts );
		return array(
			'checked'      => array_sum( $counts ),
			'reasons'      => array_map(
				static fn( string $code, int $count ): array => array(
					'code'  => $code,
					'count' => $count,
				),
				array_map( 'strval', array_keys( $counts ) ),
				array_values( $counts )
			),
			'waiting'      => $waiting,
			'cut'          => (int) $record['cut'],
			'own_sections' => ! empty( $show['sections'] ),
		);
	}

	/**
	 * Why an episode was skipped.
	 *
	 * @param int                 $episode_id Skipped episode.
	 * @param array<string,mixed> $show       Its show.
	 * @return array{cause:string,needs:int,newsroom_id:int,selection:array<string,mixed>|null}
	 *         `cause`: as in the log, empty if it is not there any more; `needs`: presenters the show
	 *         needs; `selection`: numbers, null if they are not stored or not the cause.
	 */
	public static function of_skipped( int $episode_id, array $show ): array {
		$cause = '';
		foreach ( Log::of( 'episode', $episode_id ) as $entry ) {
			if ( Status::SKIPPED === $entry['action'] ) {
				$cause = (string) ( $entry['details']['reason'] ?? '' );
			}
		}
		$other  = array_filter( self::OTHER_CAUSES, static fn( string $start ): bool => str_starts_with( $cause, $start ) );
		$record = $other ? null : Archive::get( $episode_id );
		return array(
			'cause'       => $cause,
			'needs'       => Presenters::needed( $show, null ),
			'newsroom_id' => (int) ( $show['newsroom_id'] ?? 0 ),
			'selection'   => $record ? self::of_record( $record, $show ) : null,
		);
	}
}
