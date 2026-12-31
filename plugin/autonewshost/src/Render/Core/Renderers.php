<?php
/**
 * The registered renderers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Components add their renderer with `anh_renderers`. The first available one in the
 * preferred order takes a job; the next one is the fallback.
 */
final class Renderers {

	/**
	 * Option with the order of the ways as an administrator chose it (ids).
	 */
	public const ORDER_OPTION = 'anh_renderer_order';

	/**
	 * Order without a choice; others follow as they were added.
	 */
	public const DEFAULT_ORDER = array( 'openhands', 'local' );

	/**
	 * Renderers by id, preferred first.
	 *
	 * @param array<string,mixed> $show Show of the job.
	 * @return array<string,Renderer>
	 */
	public static function all( array $show = array() ): array {
		/**
		 * Filters the renderers.
		 *
		 * @param Renderer[] $renderers Renderers.
		 */
		$added = apply_filters( 'anh_renderers', array() );
		$found = array();
		foreach ( is_array( $added ) ? $added : array() as $renderer ) {
			if ( $renderer instanceof Renderer ) {
				$found[ $renderer->id() ] = $renderer;
			}
		}
		/**
		 * Filters the preferred order of renderer ids; others follow as they were added.
		 *
		 * @param string[]            $order Default: the chosen order, else OpenHands, then directly on this server.
		 * @param array<string,mixed> $show  Show.
		 */
		$chosen  = get_option( self::ORDER_OPTION );
		$order   = (array) apply_filters( 'anh_renderer_order', is_array( $chosen ) && $chosen ? $chosen : self::DEFAULT_ORDER, $show );
		$ordered = array();
		foreach ( $order as $id ) {
			if ( is_string( $id ) && isset( $found[ $id ] ) ) {
				$ordered[ $id ] = $found[ $id ];
			}
		}
		return $ordered + $found;
	}
}
