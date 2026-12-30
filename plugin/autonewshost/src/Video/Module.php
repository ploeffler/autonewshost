<?php
/**
 * Wires the own videos into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Video;

use Autonewshost\Maintenance\Module as Maintenance;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Post type, the area of the workspace, and the daily cleanup.
 */
final class Module {

	/**
	 * Area of the workspace.
	 */
	public const AREA = 'videos';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'init', array( PostType::class, 'register_post_type' ) );
		add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
		add_action( Maintenance::HOOK, array( Library::class, 'clean' ), 10, 0 );
		add_action( 'before_delete_post', array( Library::class, 'on_delete' ) );
	}

	/**
	 * Adds the area. It has no entry in the navigation; the page of a studio links to it. Who may
	 * upload or approve is decided by the REST routes.
	 *
	 * @param mixed $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		$areas               = (array) $areas;
		$areas[ self::AREA ] = array(
			'title'      => __( 'Own videos', 'autonewshost' ),
			'capability' => Capabilities::VIEW,
			'nav'        => false,
		);
		return $areas;
	}
}
