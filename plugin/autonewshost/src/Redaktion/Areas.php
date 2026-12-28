<?php
/**
 * The areas of the newsroom workspace.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Redaktion;

use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Key => title, required capability, whether it is in the navigation. The script of an area is
 * `assets/redaktion/<key>.js`. Hiding an area is for convenience only: every REST route checks
 * the rights itself.
 */
final class Areas {

	/**
	 * All areas in the order of the navigation.
	 *
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function all(): array {
		$areas = array(
			'heute'      => array(
				'title'      => __( 'Today', 'autonewshost' ),
				'capability' => Capabilities::VIEW,
				'nav'        => true,
			),
			'meldungen'  => array(
				'title'      => __( 'Stories', 'autonewshost' ),
				'capability' => Capabilities::VIEW,
				'nav'        => true,
			),
			'sendungen'  => array(
				'title'      => __( 'Shows', 'autonewshost' ),
				'capability' => Capabilities::VIEW,
				'nav'        => true,
			),
			'redaktion'  => array(
				'title'      => __( 'Newsroom', 'autonewshost' ),
				'capability' => Capabilities::VIEW,
				'nav'        => true,
			),
			'auswertung' => array(
				'title'      => __( 'Analytics', 'autonewshost' ),
				'capability' => Capabilities::VIEW_COSTS,
				'nav'        => true,
			),
		);
		/**
		 * Filters the areas. A component of this plugin can add a page without an entry in the
		 * navigation (`'nav' => false`), such as the setup.
		 *
		 * @param array<string,array{title:string,capability:string,nav:bool}> $areas Areas by key.
		 */
		return (array) apply_filters( 'anh_redaktion_areas', $areas );
	}

	/**
	 * The areas a user may open.
	 *
	 * @param int $user_id User.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function of_user( int $user_id ): array {
		return array_filter( self::all(), static fn( array $area ): bool => user_can( $user_id, $area['capability'] ) );
	}
}
