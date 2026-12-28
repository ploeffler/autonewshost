<?php
/**
 * History of the last runs: one row per stage run with time, kind of run,
 * result numbers and error, kept in an option and limited to the last x runs.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Run;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the run history and supplies its labels.
 */
final class RunLog {

	public const OPTION        = 'anh_nd_run_log';
	public const LIMIT_OPTION  = 'anh_nd_run_log_limit';
	public const DEFAULT_LIMIT = 50;
	public const MAX_LIMIT     = 500;

	/**
	 * Kinds of run: key (same as the stage name) => label.
	 *
	 * @return array<string,string>
	 */
	public static function types(): array {
		return array(
			'fetch'    => __( 'Fetch', 'autonewshost' ),
			'group'    => __( 'Grouping', 'autonewshost' ),
			'breaking' => __( 'Breaking news', 'autonewshost' ),
			'check'    => __( 'Check', 'autonewshost' ),
			'publish'  => _x( 'Publishing', 'newsdesk', 'autonewshost' ),
		);
	}

	/**
	 * Result numbers per kind of run: key => label. Only these keys are stored.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function fields(): array {
		return array(
			'fetch'    => array(
				'sources' => __( 'sources', 'autonewshost' ),
				'new'     => __( 'new reports', 'autonewshost' ),
				'updated' => __( 'updated reports', 'autonewshost' ),
				'texts'   => __( 'article texts', 'autonewshost' ),
				'removed' => __( 'removed reports', 'autonewshost' ),
			),
			'group'    => array(
				'articles' => __( 'reports', 'autonewshost' ),
				'events'   => __( 'events', 'autonewshost' ),
				'judged'   => __( 'borderline cases decided by the AI', 'autonewshost' ),
				'alerts'   => __( 'alerts assigned', 'autonewshost' ),
			),
			'breaking' => array(
				'expired' => __( 'marks ended', 'autonewshost' ),
				'retried' => __( 'provisional posts retried', 'autonewshost' ),
			),
			'check'    => array(
				'checked' => __( 'checked', 'autonewshost' ),
				'held'    => __( 'held', 'autonewshost' ),
				'errors'  => __( 'errors', 'autonewshost' ),
			),
			'publish'  => array(
				'created'   => _x( 'created', 'newsdesk', 'autonewshost' ),
				'updated'   => __( 'updated', 'autonewshost' ),
				'follow_up' => __( 'follow-ups', 'autonewshost' ),
			),
		);
	}

	/**
	 * Appends one row to the history and drops the oldest rows beyond the limit.
	 *
	 * @param string              $type    Kind of run, see types().
	 * @param array<string,mixed> $summary Summary of the run.
	 * @param int|null            $at      Time of the run (default: the summary's "at", else now).
	 */
	public static function record( string $type, array $summary, ?int $at = null ): void {
		$fields = self::fields()[ $type ] ?? null;
		if ( null === $fields ) {
			return;
		}
		$counts = array();
		foreach ( array_keys( $fields ) as $key ) {
			if ( isset( $summary[ $key ] ) && is_numeric( $summary[ $key ] ) ) {
				$counts[ $key ] = (int) $summary[ $key ];
			}
		}
		$log   = (array) get_option( self::OPTION, array() );
		$log[] = array(
			'at'     => $at ?? (int) ( $summary['at'] ?? time() ),
			'type'   => $type,
			'counts' => $counts,
			'error'  => mb_substr( trim( (string) ( $summary['error'] ?? '' ) ), 0, 300 ),
		);
		update_option( self::OPTION, array_slice( $log, -self::limit() ), false );
	}

	/**
	 * Rows of the history, newest first.
	 *
	 * @return array<int,array{at:int,type:string,counts:array<string,int>,error:string}>
	 */
	public static function all(): array {
		$rows = array();
		foreach ( array_reverse( (array) get_option( self::OPTION, array() ) ) as $row ) {
			$row    = (array) $row;
			$type   = (string) ( $row['type'] ?? '' );
			$rows[] = array(
				'at'     => (int) ( $row['at'] ?? 0 ),
				'type'   => $type,
				'counts' => array_map( 'intval', (array) ( $row['counts'] ?? array() ) ),
				'error'  => (string) ( $row['error'] ?? '' ),
			);
		}
		return $rows;
	}

	/**
	 * How many rows are kept, within its bounds.
	 */
	public static function limit(): int {
		return min( self::MAX_LIMIT, max( 1, (int) get_option( self::LIMIT_OPTION, self::DEFAULT_LIMIT ) ) );
	}
}
