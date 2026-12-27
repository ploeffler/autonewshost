<?php
/**
 * Stand-in for WP_Error in unit tests.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Ai;

final class ErrorStub {

	public function __construct( private string $code ) {}

	public function get_error_code(): string {
		return $this->code;
	}

	public function get_error_message(): string {
		return 'message';
	}
}
