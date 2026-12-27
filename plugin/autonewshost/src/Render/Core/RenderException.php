<?php
/**
 * A failed attempt.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * The attempt failed; another one or another renderer may work.
 */
class RenderException extends \RuntimeException {
}
