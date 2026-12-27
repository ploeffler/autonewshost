<?php
/**
 * Wires the renderer of this server into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the renderer "local", which works without a sandbox.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_filter( 'anh_renderers', array( self::class, 'add' ) );
		add_action( 'anh_episode_rendered', array( self::class, 'cleanup' ) );
	}

	/**
	 * Adds the renderer.
	 *
	 * @param mixed $renderers Renderers so far.
	 * @return array<int,mixed>
	 */
	public static function add( $renderers ): array {
		$renderers   = is_array( $renderers ) ? $renderers : array();
		$renderers[] = new LocalRenderer();
		return $renderers;
	}

	/**
	 * The working files of a finished episode are not needed any more.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function cleanup( $episode_id ): void {
		( new Workspace() )->remove_episode( (int) $episode_id );
	}
}
