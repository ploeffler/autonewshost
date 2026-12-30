<?php
/**
 * File jobs through the connections of the own newsdesk.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\OpenHands;

use Autonewshost\Newsdesk\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Newsdesk\Api.
 */
final class NewsdeskJobs extends ApiJobs {

	protected function api(): string {
		return Api::class;
	}

	public function videos_off(): string {
		return Api\Jobs::videos_off();
	}
}
