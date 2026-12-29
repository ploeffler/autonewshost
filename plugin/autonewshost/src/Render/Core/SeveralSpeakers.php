<?php
/**
 * Renderer that can make episodes with several speakers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Only these renderers get episodes in which several presenters speak: they give each of
 * RenderJob::people() their voice and name them. Any other renderer goes on working for
 * episodes with one speaker.
 */
interface SeveralSpeakers extends Renderer {
}
