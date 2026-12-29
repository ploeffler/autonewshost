<?php
/**
 * Takeover of the data of Cross-Source Fact Check: state, progress and count.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Migration;

use Autonewshost\Data\Log;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connectors\Repository as Connectors;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Module as Newsdesk;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- counts rows; the taxonomies and types are not registered meanwhile.
// phpcs:disable WordPress.DB.PreparedSQL -- table names and conditions come from Names and Copy.

/**
 * Copies in small steps that can be interrupted and continued. After Cross-Source Fact Check has
 * been deactivated, the newsdesk waits until its data has been taken over or an administrator
 * decides to start without it: a newsdesk that starts empty would give new events the numbers
 * of old ones. From its first start on nothing is taken over any more, for the same reason.
 */
final class Takeover {

	/**
	 * State: status, step, cursor, started, finished, mark, error, live.
	 */
	public const OPTION = 'anh_nd_takeover';

	/**
	 * What was copied and what was left out.
	 */
	public const REPORT = 'anh_nd_takeover_report';

	/**
	 * Oldest table version that has all the tables.
	 */
	public const MIN_VERSION = '13';

	public const OFFERED    = 'offered';
	public const RUNNING    = 'running';
	public const FAILED     = 'failed';
	public const INCOMPLETE = 'incomplete';
	public const DONE       = 'done';
	public const DECLINED   = 'declined';

	private const LOCK    = 'anh_nd_takeover';
	private const SECONDS = 300;

	/**
	 * State with all keys.
	 *
	 * @return array{status:string,step:int,cursor:int,started:int,finished:int,mark:string,error:string,live:bool}
	 */
	public static function state(): array {
		$defaults = array(
			'status'   => '',
			'step'     => 0,
			'cursor'   => 0,
			'started'  => 0,
			'finished' => 0,
			'mark'     => '',
			'error'    => '',
			'live'     => false,
		);
		return array_merge( $defaults, array_intersect_key( (array) get_option( self::OPTION, array() ), $defaults ) );
	}

	/**
	 * Stores some keys of the state.
	 *
	 * @param array<string,mixed> $changes Keys to change.
	 * @return array<string,mixed> New state.
	 */
	private static function store( array $changes ): array {
		$state = array_merge( self::state(), $changes );
		update_option( self::OPTION, $state, true );
		return $state;
	}

	/**
	 * Report of the last run: duplicates, kept, sign_in and what was copied.
	 *
	 * @return array<string,mixed>
	 */
	public static function report(): array {
		return array_merge(
			array(
				'duplicates'  => array(),
				'kept'        => array(),
				'sign_in'     => array(),
				'options'     => array(),
				'connections' => array(),
				'connectors'  => array(),
			),
			(array) get_option( self::REPORT, array() )
		);
	}

	/**
	 * Whether the newsdesk must not start although Cross-Source Fact Check is not active.
	 */
	public static function waiting(): bool {
		if ( false === get_option( Names::DB_VERSION ) ) {
			return false; // Never installed, or deleted.
		}
		$state = self::state();
		if ( $state['live'] || self::DECLINED === $state['status'] ) {
			return false;
		}
		if ( '' === $state['status'] ) {
			return false === get_option( Schema::OPTION ); // Else the newsdesk was in use before.
		}
		return self::DONE !== $state['status'] || self::outdated();
	}

	/**
	 * Called on every request in which the newsdesk waits. Its tables exist from here on, so
	 * that everything that reads them finds them empty.
	 */
	public static function offer(): void {
		$state = self::state();
		if ( '' === $state['status'] ) {
			self::store( array( 'status' => self::OFFERED ) );
			Schema::maybe_install();
		} elseif ( self::DONE === $state['status'] ) {
			self::store( array( 'status' => self::INCOMPLETE ) );
		}
	}

	/**
	 * Called when the newsdesk starts.
	 */
	public static function started(): void {
		$state = self::state();
		if ( '' !== $state['status'] && ! $state['live'] ) {
			self::store( array( 'live' => true ) );
		}
	}

	/**
	 * Whether data was copied, so that menus and sidebars may need the new names.
	 */
	public static function copied(): bool {
		return self::DONE === self::state()['status'];
	}

	/**
	 * Why nothing can be taken over: nothing, update, live or own; empty if it is possible.
	 */
	public static function obstacle(): string {
		global $wpdb;
		$version = get_option( Names::DB_VERSION );
		if ( false === $version ) {
			return 'nothing';
		}
		$state = self::state();
		if ( $state['live'] ) {
			return 'live';
		}
		if ( version_compare( (string) $version, self::MIN_VERSION, '<' ) ) {
			return 'update';
		}
		if ( in_array( $state['status'], array( '', self::OFFERED, self::DECLINED ), true ) && false !== get_option( Schema::OPTION ) ) {
			foreach ( array( 'events', 'articles' ) as $table ) {
				if ( $wpdb->get_var( 'SELECT id FROM `' . Schema::table( $table ) . '` LIMIT 1' ) ) {
					return 'own';
				}
			}
		}
		return '';
	}

	/**
	 * Starts, repeats or continues the takeover for a while.
	 *
	 * @param float $seconds Time after which no further part is begun.
	 * @return array<string,mixed> State afterwards.
	 */
	public static function run( float $seconds = 10.0 ): array {
		if ( '' !== self::obstacle() ) {
			return self::state();
		}
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! \WP_Upgrader::create_lock( self::LOCK, self::SECONDS ) ) {
			return self::state();
		}
		try {
			return self::advance( microtime( true ) + $seconds );
		} finally {
			\WP_Upgrader::release_lock( self::LOCK );
		}
	}

	/**
	 * Works through the steps until the time is over.
	 *
	 * @param float $until Time.
	 * @return array<string,mixed> State.
	 */
	private static function advance( float $until ): array {
		$state  = self::state();
		$report = self::report();
		$steps  = Copy::steps();
		if ( ! in_array( $state['status'], array( self::RUNNING, self::FAILED ), true ) ) {
			$report = array_merge(
				$report,
				array(
					'duplicates' => array(),
					'kept'       => array(),
				)
			);
			$state  = self::store(
				array(
					'status'  => self::RUNNING,
					'step'    => 0,
					'cursor'  => 0,
					'started' => time(),
					'mark'    => self::mark(),
				)
			);
		}
		try {
			while ( isset( $steps[ $state['step'] ] ) ) {
				$cursor = Copy::run( $steps[ $state['step'] ], $state['cursor'], $report );
				update_option( self::REPORT, $report, false );
				$state = self::store(
					array(
						'status' => self::RUNNING,
						'error'  => '',
						'step'   => Copy::DONE === $cursor ? $state['step'] + 1 : $state['step'],
						'cursor' => max( 0, $cursor ),
					)
				);
				// The next request takes the lock again; within one, keep it fresh.
				update_option( self::LOCK . '.lock', time(), false );
				if ( microtime( true ) >= $until && isset( $steps[ $state['step'] ] ) ) {
					return $state;
				}
			}
		} catch ( \RuntimeException $e ) {
			return self::store(
				array(
					'status' => self::FAILED,
					'error'  => html_entity_decode( $e->getMessage(), ENT_QUOTES ),
				)
			);
		}
		// Copies were written past the caches.
		wp_cache_flush();
		$complete = 0 === array_sum( array_column( self::survey(), 'missing' ) );
		$state    = self::store(
			array(
				'status'   => $complete ? self::DONE : self::INCOMPLETE,
				'finished' => time(),
			)
		);
		Log::add( 'migration', 0, 'taken_over', Log::REAL, get_current_user_id(), array( 'complete' => $complete ) );
		return $state;
	}

	/**
	 * Lets the newsdesk start without the data.
	 *
	 * @return bool Whether that was possible.
	 */
	public static function decline(): bool {
		if ( Newsdesk::blocked() || ! self::waiting() || ! in_array( self::state()['status'], array( '', self::OFFERED ), true ) ) {
			return false; // A copy that has been begun must be finished.
		}
		self::store( array( 'status' => self::DECLINED ) );
		Log::add( 'migration', 0, 'declined', Log::REAL, get_current_user_id() );
		return true;
	}

	/**
	 * Whether Cross-Source Fact Check has worked on since the last takeover began.
	 */
	public static function outdated(): bool {
		$mark = self::mark();
		return '' !== $mark && self::state()['mark'] !== $mark;
	}

	/**
	 * Fingerprint of the newest reports, events and checks. Empty without the tables.
	 */
	private static function mark(): string {
		global $wpdb;
		$before = $wpdb->suppress_errors();
		$row    = $wpdb->get_row( 'SELECT ( SELECT MAX(id) FROM `' . Copy::their_table( 'articles' ) . '` ) AS a, ( SELECT CONCAT( COUNT(*), "-", COALESCE( MAX(updated_at), 0 ), "-", COALESCE( MAX(post_id), 0 ) ) FROM `' . Copy::their_table( 'events' ) . '` ) AS e, ( SELECT MAX(id) FROM `' . Copy::their_table( 'checks' ) . '` ) AS c', ARRAY_N );
		$wpdb->suppress_errors( $before );
		return $row ? implode( '/', array_map( 'strval', $row ) ) : '';
	}

	/**
	 * What there is and what is still missing here. Writes nothing.
	 *
	 * @return array<string,array{total:int,missing:int}> Kind => numbers.
	 */
	public static function survey(): array {
		global $wpdb;
		$installed = false !== get_option( Schema::OPTION );
		$row       = static fn( int $total, int $missing ): array => array(
			'total'   => $total,
			'missing' => max( 0, $missing ),
		);
		$sources   = Copy::source_ids();
		$known     = $installed ? Copy::source_map() : array();
		$result    = array( 'sources' => $row( count( $sources ), count( array_diff( $sources, array_keys( $known ) ) ) ) );
		$assigned  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} r INNER JOIN {$wpdb->term_taxonomy} o ON o.term_taxonomy_id = r.term_taxonomy_id INNER JOIN {$wpdb->terms} t ON t.term_id = o.term_id WHERE o.taxonomy IN ( 'fc_source', 'fc_focus', 'fc_rating', 'fc_region' )" );
		foreach ( Names::TAXONOMIES as $theirs => $ours ) {
			$ids               = $wpdb->get_col( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id WHERE x.taxonomy = %s", $theirs ) );
			$result[ $theirs ] = $row( count( $ids ), count( array_diff( array_map( 'intval', $ids ), array_keys( Copy::term_map( $ours ) ) ) ) );
		}
		$groups = array(
			'articles'   => array( 'articles' ),
			'events'     => array( 'events' ),
			'checks'     => array( 'checks', 'claims', 'evidence' ),
			'reviews'    => array( 'claim_reviews', 'claim_log' ),
			'decisions'  => array( 'pairs' ),
			'statistics' => array( 'stats', 'stat_pairs', 'stat_claims', 'stat_clusters', 'stat_report' ),
		);
		foreach ( $groups as $kind => $tables ) {
			$numbers = array( 0, 0 );
			foreach ( $tables as $table ) {
				[ $total, $missing ] = self::rows( $table, $installed );
				$numbers[0]         += $total;
				$numbers[1]         += $missing;
			}
			$result[ $kind ] = $row( ...$numbers );
		}
		// One pass over all fields: comparing field by field took 14 seconds with 20,000 posts.
		$theirs            = Copy::keys( 'm.meta_key' );
		$ours              = Copy::keys( 'm.meta_key', true );
		$name              = "IF( {$theirs}, IF( LEFT( m.meta_key, 1 ) = '_', CONCAT( '_anh_nd_', SUBSTRING( m.meta_key, 5 ) ), CONCAT( 'anh_nd_', SUBSTRING( m.meta_key, 4 ) ) ), m.meta_key )";
		$numbers           = $wpdb->get_row( "SELECT COUNT(*), SUM( t.missing ) FROM ( SELECT COUNT( DISTINCT {$name} ) > COUNT( DISTINCT IF( {$theirs}, NULL, m.meta_key ) ) AS missing FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type <> '" . Names::SOURCE . "' AND ( {$theirs} OR {$ours} ) GROUP BY m.post_id HAVING SUM( {$theirs} ) > 0 ) t", ARRAY_N );
		$result['fields']  = $row( (int) ( $numbers[0] ?? 0 ), (int) ( $numbers[1] ?? 0 ) );
		$matched           = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ( SELECT n.term_taxonomy_id AS here, o.term_taxonomy_id AS there ' . Copy::pairs_from() . " ) t INNER JOIN {$wpdb->term_relationships} r ON r.term_taxonomy_id = t.there INNER JOIN {$wpdb->term_relationships} s ON s.term_taxonomy_id = t.here AND s.object_id = r.object_id" );
		$result['terms']   = $row( $assigned, $assigned - $matched );
		$names             = array_column( Copy::option_names(), 'name' );
		$none              = new \stdClass();
		$result['options'] = $row( count( $names ), count( array_filter( $names, static fn( string $name ): bool => get_option( $name, $none ) === $none ) ) );
		foreach (
			array(
				'connections' => array( Names::CONNECTIONS, Connections::OPTION ),
				'connectors'  => array( Names::CONNECTORS, Connectors::OPTION ),
			) as $kind => [ $theirs, $ours ]
		) {
			$ids             = array_keys( Copy::entries( $theirs ) );
			$result[ $kind ] = $row( count( $ids ), count( array_diff( $ids, array_keys( Copy::entries( $ours ) ) ) ) );
		}
		$mods    = 0;
		$without = 0;
		foreach ( Copy::theme_mods() as $option => $theme ) {
			$all      = (array) get_option( $option );
			$mods    += count( $theme );
			$without += count( array_filter( array_keys( $theme ), static fn( string $name ): bool => ! array_key_exists( (string) Names::option( $name ), $all ) ) );
		}
		$result['theme'] = $row( $mods, $without );
		return $result;
	}

	/**
	 * Rows of a table there and how many of them are missing here.
	 *
	 * @param string $name      Table.
	 * @param bool   $installed Whether the tables here exist.
	 * @return array{0:int,1:int}
	 */
	private static function rows( string $name, bool $installed ): array {
		global $wpdb;
		$from = Copy::their_table( $name );
		if ( ! Copy::columns( $from ) ) {
			return array( 0, 0 );
		}
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$from}`" );
		if ( ! $installed ) {
			return array( $total, $total );
		}
		$to = Schema::table( $name );
		if ( array( 'id' ) === Names::TABLES[ $name ] ) {
			return array( $total, (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$from}` o LEFT JOIN `{$to}` n ON n.id = o.id WHERE n.id IS NULL" ) );
		}
		return array( $total, $total - (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$to}`" ) );
	}

	/**
	 * What an administrator has to do by hand.
	 *
	 * @return string[]
	 */
	public static function by_hand(): array {
		$report  = self::report();
		$todo    = array(
			sprintf(
				/* translators: %s: address without the key. */
				__( 'External cron: the address of a run has changed to %s; the key stays the same. The complete address is on the settings page of the newsdesk.', 'autonewshost' ),
				rest_url( 'autonewshost/v1/newsdesk/run' )
			),
		);
		$mirrors = array_filter( Copy::entries( Names::CONNECTIONS ), static fn( array $row ): bool => in_array( $row['driver'] ?? '', array( 'mirror', 'mirror_pull' ), true ) );
		if ( $mirrors || get_option( Names::MIRROR_STATE ) ) {
			$todo[] = __( 'Display instances: the address of the interface has changed. Install Autonewshost on every connected site, take over the data there as well, and check the connection afterwards.', 'autonewshost' );
		}
		if ( $report['sign_in'] ) {
			/* translators: %s: names of connectors. */
			$todo[] = sprintf( __( 'Sign in again under Connections, because the return address has changed: %s', 'autonewshost' ), implode( ', ', $report['sign_in'] ) );
		}
		if ( $report['kept'] ) {
			/* translators: %s: names of connections. */
			$todo[] = sprintf( __( 'These connections existed here already and were left as they are: %s', 'autonewshost' ), implode( ', ', $report['kept'] ) );
		}
		if ( ! function_exists( 'openssl_encrypt' ) && ( $report['connections'] || $report['connectors'] ) ) {
			$todo[] = __( 'The PHP extension openssl is missing, so keys could not be stored. Enter them again under Connections once it is installed.', 'autonewshost' );
		}
		return $todo;
	}
}
