<?php
/**
 * Changes made on the cost overview.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\Template;
use Autonewshost\Usage\Budget;

defined( 'ABSPATH' ) || exit;

/**
 * Cost limits of shows. Callers check the nonce; rights are checked here.
 */
final class CostsActions {

	/**
	 * Whether the actor may set the cost limits of shows in a newsroom: those who see the
	 * costs and manage either the settings (operations) or the shows.
	 *
	 * @param Actor $actor    Who acts.
	 * @param int   $newsroom Newsroom.
	 */
	public static function may_limit( Actor $actor, int $newsroom ): bool {
		return Matrix::allowed( $actor, Capabilities::VIEW_COSTS, $newsroom )
			&& ( Matrix::allowed( $actor, Capabilities::MANAGE_SETTINGS, $newsroom )
				|| Matrix::allowed( $actor, Capabilities::MANAGE_SHOWS, $newsroom ) );
	}

	/**
	 * Stores the daily and monthly limit of a show.
	 *
	 * @param Actor               $actor   Who acts.
	 * @param int                 $show_id Show.
	 * @param array<string,mixed> $input   Fields max_cost_usd and max_month_usd.
	 * @return true|\WP_Error
	 */
	public static function save_limits( Actor $actor, int $show_id, array $input ) {
		$show     = Template::get( $show_id );
		$newsroom = (int) ( $show['newsroom_id'] ?? 0 );
		if ( ! $show || ! self::may_limit( $actor, $newsroom ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
		}
		$daily   = NewsroomGuard::text( $input['max_cost_usd'] ?? '' );
		$monthly = NewsroomGuard::text( $input['max_month_usd'] ?? '' );
		if ( ! Budget::save( $show_id, $daily, $monthly ) ) {
			return NewsroomGuard::invalid( array( __( 'A limit must be an amount of 0 or more.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log(
			$actor,
			'show',
			$show_id,
			'limits_changed',
			array(
				'max_cost_usd'  => $daily,
				'max_month_usd' => $monthly,
			)
		);
		return true;
	}
}
