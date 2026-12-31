<?php
/**
 * The registered sandbox providers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

defined( 'ABSPATH' ) || exit;

/**
 * Empty until a driver is added.
 */
final class Drivers {

	/**
	 * Drivers by id, preferred first.
	 *
	 * @return array<string,Driver>
	 */
	public static function all(): array {
		/**
		 * Filters the sandbox providers.
		 *
		 * @param Driver[] $drivers Drivers.
		 */
		$added = apply_filters( 'anh_sandbox_drivers', array() );
		$found = array();
		foreach ( is_array( $added ) ? $added : array() as $driver ) {
			if ( $driver instanceof Driver ) {
				$found[ $driver->id() ] = $driver;
			}
		}
		return $found;
	}
}
