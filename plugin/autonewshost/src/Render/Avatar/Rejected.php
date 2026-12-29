<?php
/**
 * A service has not taken an order.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

/**
 * Certain: nothing was ordered, so nothing is paid. After any other error of an order nobody
 * knows, and it counts as paid.
 */
final class Rejected extends RenderException {
}
