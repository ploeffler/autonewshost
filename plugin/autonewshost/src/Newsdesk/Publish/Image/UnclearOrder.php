<?php
/**
 * An order of which nobody knows whether the service took it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish\Image;

/**
 * Such an order is never placed again, because that could cost a second time.
 */
final class UnclearOrder extends \RuntimeException {}
