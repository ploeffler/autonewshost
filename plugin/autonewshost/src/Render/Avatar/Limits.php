<?php
/**
 * All limits that apply to an order of the avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Approval\Policy;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\Usage;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;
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
			array( 'daily limit of the avatar service', self::daily(), AvatarRenderer::spent() ),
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
	 * Daily limit of the service in millionths of a US dollar.
	 */
	public static function daily(): int {
		return (int) round( (float) Config::all()['max_day_usd'] * 1000000 );
	}
}
