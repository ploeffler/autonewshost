<?php
/**
 * Wires the studios into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Fal\Module as Fal;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Post type, the studio data of render jobs, the area for scenes, and the pictures from fal.
 */
final class Module {

	/**
	 * Area of the workspace for the scenes of a studio.
	 */
	public const AREA = 'szenen';

	/**
	 * Name of the assistant among the parts of the workspace, see Redaktion\Page.
	 */
	public const PART = 'studio-assistent';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'init', array( PostType::class, 'register_post_type' ) );
		add_filter( 'anh_render_studio', array( self::class, 'render_studio' ), 10, 2 );
		add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
		add_filter( 'anh_redaktion_parts', array( self::class, 'add_part' ) );
		Fal::register();
		StudioShelf::register();
	}

	/**
	 * Adds the area for scenes. It has no entry in the navigation; the page of a studio links to it.
	 *
	 * @param mixed $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		$areas               = (array) $areas;
		$areas[ self::AREA ] = array(
			'title'      => __( 'Studio scenes', 'autonewshost' ),
			'capability' => Capabilities::MANAGE_STUDIO,
			'nav'        => false,
		);
		return $areas;
	}

	/**
	 * Loads the assistant with the other parts, before the area "shows" uses it.
	 *
	 * @param mixed $parts Names of the parts.
	 * @return string[]
	 */
	public static function add_part( $parts ): array {
		$parts = is_array( $parts ) ? array_values( array_filter( $parts, 'is_string' ) ) : array();
		if ( ! in_array( self::PART, $parts, true ) ) {
			$parts[] = self::PART;
		}
		return $parts;
	}

	/**
	 * The studio of a show for its render job.
	 *
	 * @param mixed $studio Data set so far.
	 * @param mixed $show   Show template.
	 * @return mixed
	 */
	public static function render_studio( $studio, $show ) {
		return $studio ? $studio : RenderData::data( (int) ( $show['studio_id'] ?? 0 ) );
	}
}
