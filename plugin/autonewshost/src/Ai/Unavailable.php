<?php
/**
 * No AI.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * There is no AI access, e.g. Cross-Source Fact Check is too old.
 */
final class Unavailable extends GatewayException {
}
