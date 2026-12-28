<?php
/**
 * Connection "Mastodon".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connections\Drivers;

use Autonewshost\Social\Core\Channel;
use Autonewshost\Social\Drivers\Mastodon as Driver;

defined( 'ABSPATH' ) || exit;

/**
 * See SocialChannel.
 */
final class Mastodon extends SocialChannel {

	/** {@inheritDoc} */
	protected static function channel(): Channel {
		return new Driver();
	}
}
