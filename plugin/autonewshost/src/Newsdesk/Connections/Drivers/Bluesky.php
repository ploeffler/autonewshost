<?php
/**
 * Connection "Bluesky".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connections\Drivers;

use Autonewshost\Social\Core\Channel;
use Autonewshost\Social\Drivers\Bluesky as Driver;

defined( 'ABSPATH' ) || exit;

/**
 * See SocialChannel.
 */
final class Bluesky extends SocialChannel {

	/** {@inheritDoc} */
	protected static function channel(): Channel {
		return new Driver();
	}
}
