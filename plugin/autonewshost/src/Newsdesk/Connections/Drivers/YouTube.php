<?php
/**
 * Connection "YouTube".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connections\Drivers;

use Autonewshost\Social\Core\Channel;
use Autonewshost\Social\Drivers\YouTube as Driver;

defined( 'ABSPATH' ) || exit;

/**
 * See SocialChannel.
 */
final class YouTube extends SocialChannel {

	/** {@inheritDoc} */
	protected static function channel(): Channel {
		return new Driver();
	}
}
