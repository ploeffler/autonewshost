<?php
/**
 * Adds the OpenHands renderer.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\OpenHands;

defined( 'ABSPATH' ) || exit;

/**
 * Loaded by the plugin if it exists.
 */
final class Module {

	/**
	 * Hooks the renderer.
	 */
	public static function register(): void {
		add_filter( 'anh_renderers', array( self::class, 'renderers' ) );
	}

	/**
	 * Filter `anh_renderers`.
	 *
	 * @param mixed $renderers Renderers of other components.
	 * @return array<int,mixed>
	 */
	public static function renderers( $renderers ): array {
		$renderers   = is_array( $renderers ) ? $renderers : array();
		$renderers[] = new Renderer( new FactcheckerJobs() );
		return $renderers;
	}
}
