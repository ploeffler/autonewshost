<?php
/**
 * AI limit.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * No connection can run the task now (limit reached or service failing). Try again later.
 */
final class LimitReached extends GatewayException {
}
