<?php
/**
 * What sandboxes may cost.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Approval\Policy;
use Autonewshost\Data\Schema;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Usage\Budget;

defined( 'ABSPATH' ) || exit;

/**
 * A limit per episode and one per day for all sandboxes together, besides the daily and
 * monthly limits of the show. Providers report no remaining credit, so these are the only
 * brake. What counts are the usage records of the type self::CALL: the ceiling while a
 * session runs, then what it has cost if the provider says so.
 *
 * Stored in the option self::OPTION as {max_episode_usd, max_day_usd}; 0 switches all off.
 */
final class Limits {

	public const OPTION = 'anh_sandbox';
	public const CALL   = 'sandbox';

	private const DEFAULTS = array(
		'max_episode_usd' => 1.0,
		'max_day_usd'     => 5.0,
	);

	/**
	 * Both limits in US dollars.
	 *
	 * @return array{max_episode_usd:float,max_day_usd:float}
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$values = array();
		foreach ( self::DEFAULTS as $key => $default ) {
			$value          = is_array( $stored ) ? ( $stored[ $key ] ?? null ) : null;
			$values[ $key ] = is_numeric( $value ) ? max( 0.0, (float) $value ) : $default;
		}
		return $values;
	}

	/**
	 * Whether another run fits into all limits.
	 *
	 * @param int $cost    Its ceiling in millionths of a US dollar.
	 * @param int $show    Show, 0 for none.
	 * @param int $episode Episode, 0 for none.
	 * @throws RenderLimit     If it fits later.
	 * @throws RenderException If it never fits.
	 */
	public static function check( int $cost, int $show, int $episode ): void {
		$micro = static fn( float $usd ): int => (int) round( $usd * 1000000 );
		$all   = self::all();
		$each  = $micro( $all['max_episode_usd'] );
		if ( $cost > $each || ( $episode && self::spent_on( $episode ) + $cost > $each ) ) {
			// Waiting does not help: the episode keeps what it has cost.
			throw new RenderException( 'The sandbox limit per episode would be exceeded.' );
		}
		$limits = array( array( 'daily sandbox limit', $micro( $all['max_day_usd'] ), self::spent_since( Budget::day_start() ) ) );
		if ( $show ) {
			$limits[] = array( 'daily limit of the show', $micro( (float) Policy::show( $show )['max_cost_usd'] ), Budget::spent( $show, Budget::day_start() ) );
			$monthly  = Budget::monthly( $show );
			if ( null !== $monthly ) {
				$limits[] = array( 'monthly limit of the show', $micro( $monthly ), Budget::spent( $show, Budget::month_start() ) );
			}
		}
		foreach ( $limits as list( $name, $limit, $spent ) ) {
			if ( $cost > $limit ) {
				throw new RenderException( esc_html( sprintf( 'One sandbox run costs up to %.2f US dollars, more than the %s.', $cost / 1000000, $name ) ) );
			}
			if ( $spent + $cost > $limit ) {
				throw new RenderLimit( esc_html( sprintf( 'The %s would be exceeded.', $name ) ) );
			}
		}
	}

	/**
	 * Costs of all sandboxes since a time, in millionths of a US dollar.
	 *
	 * @param int $since Unix time.
	 */
	public static function spent_since( int $since ): int {
		global $wpdb;
		$table = Schema::table( 'usage' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(cost_micro) FROM {$table} WHERE call_type = %s AND created_at >= %d", self::CALL, $since ) );
	}

	/**
	 * Costs of the sandboxes of an episode, in millionths of a US dollar.
	 *
	 * @param int $episode Episode.
	 */
	public static function spent_on( int $episode ): int {
		global $wpdb;
		$table = Schema::table( 'usage' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(cost_micro) FROM {$table} WHERE call_type = %s AND episode_id = %d", self::CALL, $episode ) );
	}
}
