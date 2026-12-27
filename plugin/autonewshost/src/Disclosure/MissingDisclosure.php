<?php
/**
 * Thrown when content lacks its AI disclosure.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Disclosure;

defined( 'ABSPATH' ) || exit;

/**
 * The content must not be stored or published.
 */
final class MissingDisclosure extends \RuntimeException {
}
