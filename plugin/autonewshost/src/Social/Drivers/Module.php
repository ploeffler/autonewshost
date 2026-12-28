<?php
/**
 * Wires the channel drivers into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Drivers;

use Autonewshost\Social\Core\Channel;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the drivers. Writing and planning the posts is Social\Text's part, approval
 * and sending that of Social\Core; both find the drivers through the channel filter.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_filter( 'anh_social_channels', array( self::class, 'channels' ) );
	}

	/**
	 * Adds the drivers.
	 *
	 * @param Channel[] $channels Drivers of other components.
	 * @return Channel[]
	 */
	public static function channels( array $channels ): array {
		$channels[] = new Mastodon();
		$channels[] = new YouTube();
		$channels[] = new Bluesky();
		return $channels;
	}
}
