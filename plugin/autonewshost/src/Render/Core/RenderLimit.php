<?php
/**
 * A usage limit is reached.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * The job waits; no attempt is counted and no other renderer is tried, which might cost.
 */
final class RenderLimit extends RenderException {
}
