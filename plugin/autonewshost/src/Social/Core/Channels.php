<?php
/**
 * The registered channel drivers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Collects the drivers from the filter `anh_social_channels`.
 */
final class Channels {

	/**
	 * Drivers by id; entries without a valid, unused id are dropped.
	 *
	 * @return array<string,Channel>
	 */
	public static function all(): array {
		$all = array();
		foreach ( (array) apply_filters( 'anh_social_channels', array() ) as $channel ) {
			if ( $channel instanceof Channel && preg_match( '/^[a-z0-9]{1,20}$/', $channel->id() ) && ! isset( $all[ $channel->id() ] ) ) {
				$all[ $channel->id() ] = $channel;
			}
		}
		return $all;
	}

	/**
	 * One driver.
	 *
	 * @param string $id Channel::id().
	 */
	public static function get( string $id ): ?Channel {
		return self::all()[ $id ] ?? null;
	}
}
