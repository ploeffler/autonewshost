<?php
/**
 * Wires the fal library and the building block "make a picture" into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Newsdesk\Module as Newsdesk;

defined( 'ABSPATH' ) || exit;

/**
 * An area of the workspace without an entry in the navigation, for administrators only:
 * the fal account can hold characters of other projects.
 */
final class Module {

	public const AREA       = 'fal';
	public const CAPABILITY = 'manage_options';

	/**
	 * Hooks everything. The REST routes are registered with those of the workspace.
	 */
	public static function register(): void {
		add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
		add_action( ImageMaker::HOOK, array( ImageMaker::class, 'run' ) );
	}

	/**
	 * Adds the area while the newsdesk runs, because the fal connection belongs to it.
	 *
	 * @param mixed $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		$areas = (array) $areas;
		if ( Newsdesk::running() ) {
			$areas[ self::AREA ] = array(
				'title'      => __( 'Pictures from fal', 'autonewshost' ),
				'capability' => self::CAPABILITY,
				'nav'        => false,
			);
		}
		return $areas;
	}
}
