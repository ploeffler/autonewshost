<?php
/**
 * Upload of a result.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

use Autonewshost\Approval\Engine;
use Autonewshost\Data\Jobs;
use Autonewshost\Disclosure\MissingDisclosure;

defined( 'ABSPATH' ) || exit;

/**
 * `POST autonewshost/v1/job/<id>/result` with the header X-Anh-Token and the ZIP bundle
 * in the field "file". The token is for this job and its approval only, works for one
 * stored result and expires with the time limit of the attempt. The request has no user
 * and no nonce: the token is the permission.
 */
final class Upload {

	public const NAMESPACE = 'autonewshost/v1';

	/**
	 * Registers the route.
	 */
	public static function register_route(): void {
		register_rest_route(
			self::NAMESPACE,
			'/job/(?P<id>\d+)/result',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'receive' ),
				'permission_callback' => array( self::class, 'check_token' ),
			)
		);
	}

	/**
	 * Whether the token fits a job that is waiting for its result.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function check_token( $request ): bool {
		return null !== self::waiting_job( $request );
	}

	/**
	 * Stores the uploaded bundle.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array{status:string}|\WP_Error
	 */
	public static function receive( $request ) {
		$found = self::waiting_job( $request );
		/**
		 * Filters the runner that checks and stores uploads (tests).
		 *
		 * @param Runner|null $runner Null without a usable event source.
		 */
		$runner = apply_filters( 'anh_render_runner', Runner::create() );
		if ( null === $found || ! $runner instanceof Runner ) {
			return self::error( 'anh_upload_forbidden', 'Upload not allowed.', 403 );
		}
		list( $job, $state ) = $found;
		$file                = $request->get_file_params()['file'] ?? array();
		$tmp                 = (string) ( $file['tmp_name'] ?? '' );
		if ( 0 !== (int) ( $file['error'] ?? 1 ) || ! is_file( $tmp ) ) {
			return self::error( 'anh_upload_missing', 'No file received.', 400 );
		}
		if ( ! $runner->releasable( $job['episode_id'] ) ) {
			return self::error( 'anh_upload_forbidden', 'Upload not allowed.', 403 );
		}
		try {
			// Only a bundle: it states the disclosure in its result.json.
			if ( ! Delivery::accept( Result::file( $tmp, 'upload.zip' ), $job['episode_id'], $state['key'] ) ) {
				return self::error( 'anh_upload_used', 'A result is already being stored.', 409 );
			}
		} catch ( MissingDisclosure | RenderException $rejected ) {
			return self::error( 'anh_upload_rejected', $rejected->getMessage(), 422 );
		}
		// The next run closes the job.
		if ( ! wp_next_scheduled( Runner::HOOK ) ) {
			wp_schedule_single_event( time(), Runner::HOOK );
		}
		return array( 'status' => State::DONE );
	}

	/**
	 * Job and state if the request may deliver now.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array{0:array<string,mixed>,1:array<string,mixed>}|null
	 */
	private static function waiting_job( $request ): ?array {
		$given = (string) $request->get_header( 'x_anh_token' );
		$job   = Jobs::get( (int) $request['id'] );
		if ( '' === $given || ! $job || Queue::JOB !== $job['type']
			|| ! in_array( $job['status'], array( Jobs::QUEUED, Jobs::RUNNING ), true ) ) {
			return null;
		}
		$state = State::read( $job['episode_id'] );
		if ( (int) ( $state['job_id'] ?? 0 ) !== $job['id'] || State::RUNNING !== $state['status']
			|| empty( $state['token_hash'] ) || time() > (int) $state['token_expires']
			|| ! hash_equals( (string) $state['token_hash'], hash( 'sha256', $given ) ) ) {
			return null;
		}
		return array( $job, $state );
	}

	/**
	 * A REST error.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 */
	private static function error( string $code, string $message, int $status ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
