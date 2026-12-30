<?php
/**
 * File jobs over a public interface with the shape of Newsdesk\Api.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\OpenHands;

defined( 'ABSPATH' ) || exit;

/**
 * What the own newsdesk and Cross-Source Fact Check have in common. The connection to
 * OpenHands, its keys and its limits stay behind the interface.
 */
abstract class ApiJobs implements Jobs {

	/**
	 * Class name of the interface.
	 */
	abstract protected function api(): string;

	public function exists(): bool {
		foreach ( array( 'job_create', 'job', 'job_cancel', 'sandbox_check' ) as $method ) {
			if ( ! is_callable( array( $this->api(), $method ) ) ) {
				return false;
			}
		}
		return true;
	}

	public function videos_off(): string {
		return '';
	}

	public function create( array $request ) {
		/**
		 * Filters a file job before it is handed to the OpenHands connection.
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
	 * @param string $method   Method.
	 * @param mixed  $argument Its argument.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function call( string $method, $argument ) {
		if ( ! $this->exists() ) {
			return new \WP_Error( 'anh_no_factchecker_api', 'Cross-Source Fact Check 2.1 or newer is needed.' );
		}
		return call_user_func( array( $this->api(), $method ), $argument );
	}
}
