<?php
/**
 * Avatar service that can also make episodes with several people.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Render\Core\SeveralSpeakers;

defined( 'ABSPATH' ) || exit;

/**
 * Used if the driver takes a finished sound: then each clip shows one person with their own
 * picture and voice. A service that speaks by itself gets the whole text at once and knows
 * only one presenter.
 */
final class TalkRenderer extends AvatarRenderer implements SeveralSpeakers {
}
