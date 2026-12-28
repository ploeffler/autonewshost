<?php
/**
 * AI access through the connections of the own newsdesk.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

use Autonewshost\Newsdesk\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Uses Newsdesk\Api::ai(). A paid connection without a limit is never asked.
 */
final class NewsdeskAi extends ApiGateway {

	protected const FAILED = 'anh_nd_ai_failed';

	protected static function api(): ?callable {
		return array( Api::class, 'ai' );
	}
}
