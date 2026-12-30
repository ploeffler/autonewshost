<?php
/**
 * File jobs in the OpenHands environment.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\OpenHands;

defined( 'ABSPATH' ) || exit;

/**
 * The part of the newsdesk interface this renderer uses (docs/newsdesk/api.md); that of
 * Cross-Source Fact Check is the same. Tests replace it with a simulated environment.
 */
interface Jobs {

	/**
	 * Whether the interface for file jobs is there.
	 */
	public function exists(): bool;

	/**
	 * Why no video can be ordered at the moment, although the interface is there.
	 *
	 * @return string Reason for people, empty if nothing is known. Must be cheap.
	 */
	public function videos_off(): string;

	/**
	 * Api::job_create().
	 *
	 * @param array<string,mixed> $request Job.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function create( array $request );

	/**
	 * Api::job(), which also moves the job forward.
	 *
	 * @param string $id Job.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function get( string $id );

	/**
	 * Api::job_cancel().
	 *
	 * @param string $id Job.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function cancel( string $id );

	/**
	 * Api::sandbox_check().
	 *
	 * @param string $command Shell command.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function check( string $command );
}
