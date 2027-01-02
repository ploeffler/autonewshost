<?php
/**
 * The role "Specialist editor".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Special;

use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks the specialist editors: the step that gives the existing shows their editor, and the area
 * of the workspace where a newsroom adds, renames and switches them. The routes are registered
 * with the other controllers in Rest\Module.
 */
final class Module {

	/**
	 * Key of the area of this role in the workspace.
	 */
	public const AREA = 'spezial';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		Migration::register();
		add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
	}

	/**
	 * Adds the area of this role: the editors of the newsroom, each with its logic and its shows.
	 *
	 * @param mixed $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		$areas = (array) $areas;

		$areas[ self::AREA ] = array(
			'title'      => __( 'Specialist editors', 'autonewshost' ),
			'capability' => Capabilities::VIEW,
			'nav'        => true,
		);

		return $areas;
	}
}
