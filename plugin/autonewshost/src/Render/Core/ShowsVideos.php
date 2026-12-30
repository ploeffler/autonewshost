<?php
/**
 * Renderer that can put own videos into an episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Only these renderers get episodes whose script has blocks of the type "video". They run the
 * excerpt at its place, and their Result says where each one is, or why it is not in the media.
 * Class OwnVideos has what they share.
 */
interface ShowsVideos extends Renderer {

	/**
	 * Why this renderer cannot take the own videos of an episode now, before it gets the job.
	 *
	 * @param array<int,array<string,mixed>> $videos Data of the blocks, see Script\OwnVideo::data().
	 * @return string Reason, empty if it can.
	 */
	public function refuses_videos( array $videos ): string;
}
