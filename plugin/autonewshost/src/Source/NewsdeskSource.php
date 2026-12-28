<?php
/**
 * Event source that reads the own newsdesk.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

use Autonewshost\Newsdesk\Api;
use Autonewshost\Newsdesk\Lang\Target;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Newsdesk\Api. Its events also tell the newsrooms whose sources report on them.
 */
final class NewsdeskSource extends ApiSource {

	protected static function api(): string {
		return Api::class;
	}

	protected static function target_language(): string {
		return Target::code();
	}
}
