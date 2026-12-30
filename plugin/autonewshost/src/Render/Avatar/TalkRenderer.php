<?php
/**
 * Avatar service that can also make episodes with several people.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Render\Core\SeveralSpeakers;
use Autonewshost\Render\Core\ShowsVideos;

defined( 'ABSPATH' ) || exit;

/**
 * Used if the driver takes a finished sound: then each clip shows one person with their own
 * picture and voice. A service that speaks by itself gets the whole text at once and knows
 * only one presenter. For the same reason only this one can put own videos between the clips.
 */
final class TalkRenderer extends AvatarRenderer implements SeveralSpeakers, ShowsVideos {

	public function refuses_videos( array $videos ): string {
		return ''; // Without ffmpeg this renderer is not available at all.
	}
}
