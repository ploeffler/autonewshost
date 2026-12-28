<?php
/**
 * Name of the station, spoken in the greeting and shown in the picture.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Newsroom\Repository as Newsrooms;

defined( 'ABSPATH' ) || exit;

/**
 * The name belongs to the studio. Up to version 1.0 the newsroom had a second one for the
 * greeting; it still counts while the studio of the show has none.
 */
final class Station {

	/**
	 * Name for a show, empty if there is none.
	 *
	 * @param array<string,mixed> $show Result of Show\Template::get().
	 */
	public static function name( array $show ): string {
		$name = (string) ( Repository::get( (int) ( $show['studio_id'] ?? 0 ) )['station_name'] ?? '' );
		return '' !== $name ? $name : (string) ( Newsrooms::find( (int) ( $show['newsroom_id'] ?? 0 ) )?->style['station_name'] ?? '' );
	}
}
