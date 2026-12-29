<?php
/**
 * Wires the writing help into the workspace.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Writing;

use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * An area without an entry in the navigation. It only loads the script with the building
 * block that profile and team use; the REST routes belong to the area "redaktion".
 */
final class Module {

	public const AREA = 'schreibhilfe';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
	}

	/**
	 * Adds the area for those who manage staff. Every role that manages newsrooms does that too.
	 *
	 * @param mixed $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		return (array) $areas + array(
			self::AREA => array(
				'title'      => __( 'Writing help', 'autonewshost' ),
				'capability' => Capabilities::MANAGE_STAFF,
				'nav'        => false,
			),
		);
	}
}
