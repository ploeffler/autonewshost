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
 * An area of the workspace for administrators only, reached from the area "Newsroom": the
 * fal account can hold characters of other projects.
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
		Shelf\Shelf::register();
		StationStyle::register();
	}

	/**
	 * Adds the area while the newsdesk runs and has a fal connection. Every way to the area in the
	 * workspace depends on it, so without a connection there is none.
	 *
	 * @param mixed $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		$areas = (array) $areas;
		if ( Newsdesk::running() && Library::connection() ) {
			$areas[ self::AREA ] = array(
				'title'      => __( 'Pictures from fal', 'autonewshost' ),
				'capability' => self::CAPABILITY,
				'nav'        => false,
			);
		}
		return $areas;
	}
}
