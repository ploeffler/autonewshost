<?php
/**
 * All limits that apply to an order of the avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Approval\Policy;
use Autonewshost\Data\Schema;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\Usage;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Show\Breaking;
use Autonewshost\Show\Template;
use Autonewshost\Usage\Budget;

defined( 'ABSPATH' ) || exit;

/**
 * The daily limit of the service, the daily and monthly limits of the show, and those of the fal
 * connection if its key is used.
 */
final class Limits {

	/**
	 * Whether costs fit into all limits.
	 *
	 * @param int $cost   Millionths of a US dollar.
	 * @param int $show   Show.
	 * @param int $orders Number of paid orders they are for.
	 * @throws RenderLimit     If they fit later.
	 * @throws RenderException If they never fit.
	 */
	public static function check( int $cost, int $show, int $orders = 1 ): void {
		$micro   = static fn( float $usd ): int => (int) round( $usd * 1000000 );
		$monthly = Budget::monthly( $show );
		$limits  = array(
			array( 'daily limit of the avatar service', ...self::day( $show ) ),
			array( 'daily limit of the show', $micro( (float) Policy::show( $show )['max_cost_usd'] ), Budget::spent( $show, Budget::day_start() ) ),
		);
		if ( null !== $monthly ) {
			$limits[] = array( 'monthly limit of the show', $micro( $monthly ), Budget::spent( $show, Budget::month_start() ) );
		}
		foreach ( $limits as list( $name, $limit, $spent ) ) {
			if ( $cost > $limit ) {
				throw new RenderException( esc_html( sprintf( 'This episode costs %.2f US dollars, more than the %s.', $cost / 1000000, $name ) ) );
			}
		}
		foreach ( $limits as list( $name, $limit, $spent ) ) {
			if ( $spent + $cost > $limit ) {
				throw new RenderLimit( esc_html( sprintf( 'The %s would be exceeded.', $name ) ) );
			}
		}
		$borrowed = Config::borrowed();
		if ( ! $borrowed ) {
			return;
		}
		$code = Gate::check( $borrowed, $cost / 1000000 );
		$left = (int) $borrowed->limit_calls - Usage::today( $borrowed )['calls'];
		if ( null === $code && $borrowed->limit_calls > 0 && $orders > $left ) {
			throw new RenderException( esc_html( sprintf( 'fal connection: this episode needs %d calls, %d are left today.', $orders, $left ) ) );
		}
		if ( null !== $code ) {
			throw new RenderException( esc_html( 'fal connection: ' . Gate::reason_text( $code, $borrowed ) ) );
		}
	}

	/**
	 * Takes the cost of an order that was free out of the limits. Orders of the same price count
	 * alike, so the newest of them is emptied.
	 *
	 * @param int $cost Millionths of a US dollar.
	 * @param int $show Show.
	 */
	public static function release( int $cost, int $show ): void {
		global $wpdb;
		$table = Schema::table( 'usage' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET cost_micro = 0 WHERE call_type = %s AND show_id = %d AND cost_micro = %d ORDER BY id DESC LIMIT 1", AvatarRenderer::CALL, $show, $cost ) );
		$borrowed = Config::borrowed();
		if ( $borrowed ) {
			Usage::release( $borrowed, $cost / 1000000 );
		}
	}

	/**
	 * Daily limit of the service in millionths of a US dollar.
	 */
	public static function daily(): int {
		return (int) round( (float) Config::all()['max_day_usd'] * 1000000 );
	}

	/**
	 * Daily limit and today's costs as they count for a show, in millionths of a US dollar. What
	 * is held back for breaking news is out of reach for everything else, and breaking news
	 * uses it up first. So all together never exceed the daily limit.
	 *
	 * @param int $show Show the order is for, 0 for none.
	 * @return array{0:int,1:int} Limit and costs.
	 */
	public static function day( int $show ): array {
		$limit   = self::daily();
		$spent   = AvatarRenderer::spent();
		$reserve = min( $limit, max( 0, (int) round( (float) Config::all()['reserve_usd'] * 1000000 ) ) );
		if ( ! $reserve || ( $show && Breaking::applies( Template::get( $show ) ) ) ) {
			return array( $limit, $spent );
		}
		return array( $limit - $reserve, $spent - min( $reserve, self::spent_on_breaking() ) );
	}

	/**
	 * What today's orders for breaking news cost, in millionths of a US dollar.
	 */
	private static function spent_on_breaking(): int {
		$shows = Breaking::shows();
		if ( ! $shows ) {
			return 0;
		}
		global $wpdb;
		$table  = Schema::table( 'usage' );
		$places = implode( ', ', array_fill( 0, count( $shows ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- own table; one placeholder for each show.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(cost_micro) FROM {$table} WHERE call_type = %s AND created_at >= %d AND show_id IN ({$places})", AvatarRenderer::CALL, Budget::day_start(), ...$shows ) );
	}
}
