<?php
/**
 * Whose numbers a person may see.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Stats;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Costs and statistics are limited to shows of newsrooms with the right to see costs.
 */
final class Scope {

	/**
	 * Shows the actor may see the costs of, deactivated ones included.
	 *
	 * @param Actor $actor Who looks.
	 * @return array<int,array<string,mixed>> Id => template plus `active`.
	 */
	public static function shows( Actor $actor ): array {
		$shows = array();
		$posts = get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$show = Template::get( (int) $post->ID );
			if ( $show && Matrix::allowed( $actor, Capabilities::VIEW_COSTS, (int) $show['newsroom_id'] ) ) {
				$shows[ (int) $post->ID ] = array( 'active' => 'publish' === $post->post_status ) + $show;
			}
		}
		return $shows;
	}

	/**
	 * Ids of those shows; null means everything. Records of deleted shows belong to no
	 * newsroom, only administrators see those.
	 *
	 * @param Actor $actor Who looks.
	 * @return int[]|null
	 */
	public static function ids( Actor $actor ): ?array {
		$all = ! $actor->is_virtual() && user_can( $actor->user_id, 'manage_options' );
		return $all ? null : array_keys( self::shows( $actor ) );
	}
}
