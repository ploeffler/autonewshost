<?php
/**
 * Wires the studios into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Fal\Module as Fal;

defined( 'ABSPATH' ) || exit;

/**
 * Post type, the studio data of render jobs, and the pictures from fal.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'init', array( PostType::class, 'register_post_type' ) );
		add_filter( 'anh_render_studio', array( self::class, 'render_studio' ), 10, 2 );
		Fal::register();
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
