<?php
/**
 * File jobs through Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\OpenHands;

defined( 'ABSPATH' ) || exit;

/**
 * Factchecker\Api of version 1.x (Factchecker 2.1). The connection to OpenHands, its
 * keys and its limits stay there.
 */
final class FactcheckerJobs implements Jobs {

	public function exists(): bool {
		if ( ! defined( 'FACTCHECKER_API_VERSION' ) || 1 !== (int) FACTCHECKER_API_VERSION ) {
			return false;
		}
		foreach ( array( 'job_create', 'job', 'job_cancel', 'sandbox_check' ) as $method ) {
			if ( ! is_callable( array( '\\Factchecker\\Api', $method ) ) ) {
				return false;
			}
		}
		return true;
	}

	public function create( array $request ) {
		/**
		 * Filters a file job before it is handed to Cross-Source Fact Check.
		 *
		 * @param array<string,mixed> $request caller, task, inputs, output, setup, timeout.
		 */
		return $this->call( 'job_create', (array) apply_filters( 'anh_openhands_request', $request ) );
	}

	public function get( string $id ) {
		return $this->call( 'job', $id );
	}

	public function cancel( string $id ) {
		return $this->call( 'job_cancel', $id );
	}

	public function check( string $command ) {
		return $this->call( 'sandbox_check', $command );
	}

	/**
	 * One call of the public interface.
	 *
	 * @param string $method   Method of Factchecker\Api.
	 * @param mixed  $argument Its argument.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function call( string $method, $argument ) {
		if ( ! $this->exists() ) {
			return new \WP_Error( 'anh_no_factchecker_api', 'Cross-Source Fact Check 2.1 or newer is needed.' );
		}
		return call_user_func( array( '\\Factchecker\\Api', $method ), $argument );
	}
}
