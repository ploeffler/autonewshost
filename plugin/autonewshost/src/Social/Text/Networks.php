<?php
/**
 * Known social networks.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Registry of the limits.
 */
final class Networks {

	/**
	 * All networks by id.
	 *
	 * @return array<string,Network>
	 */
	public static function all(): array {
		$networks = array(
			'mastodon' => new Network( 'mastodon', 500, false, 23, 4 ),
			'bluesky'  => new Network( 'bluesky', 300, false, 0, 2 ),
			'youtube'  => new Network( 'youtube', 5000, true, 0, 10, 100, true ),
		);
		/**
		 * Filters the social networks texts can be built for.
		 *
		 * @param array<string,Network> $networks Networks by id.
		 */
		$filtered = apply_filters( 'anh_social_text_networks', $networks );
		return array_filter( (array) $filtered, static fn( $network ): bool => $network instanceof Network );
	}

	/**
	 * One network.
	 *
	 * @param string $id Id.
	 */
	public static function get( string $id ): ?Network {
		return self::all()[ $id ] ?? null;
	}
}
