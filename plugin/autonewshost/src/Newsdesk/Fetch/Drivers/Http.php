<?php
/**
 * Small JSON HTTP helper shared by the fetch drivers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Fetch\Drivers;

use Autonewshost\Render\Avatar\Flagged;

defined( 'ABSPATH' ) || exit;

/**
 * Sends one request and returns the decoded answer or throws a short error.
 */
final class Http {

	/**
	 * Sends a request.
	 *
	 * @param string              $method  GET or POST.
	 * @param string              $url     Endpoint (https).
	 * @param string              $key     Key sent as bearer token.
	 * @param array<string,mixed> $body    JSON body for POST.
	 * @param int                 $timeout Seconds.
	 * @param string              $scheme  Authorization scheme (Bearer, or Key for fal.ai).
	 * @return array<string,mixed> Decoded JSON (an empty array for an empty answer).
	 * @throws \RuntimeException On network errors, non-2xx answers and invalid JSON; Flagged if a
	 *                            content check has refused the request.
	 */
	public static function json( string $method, string $url, string $key, array $body = array(), int $timeout = 25, string $scheme = 'Bearer' ): array {
		$args = array(
			'timeout' => $timeout,
			'headers' => array(
				'Authorization' => $scheme . ' ' . $key,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
		);
		if ( 'POST' === $method ) {
			$args['body'] = (string) wp_json_encode( $body );
			$response     = wp_safe_remote_post( $url, $args );
		} else {
			$response = wp_safe_remote_get( $url, $args );
		}
		if ( is_wp_error( $response ) ) {
			throw new \RuntimeException( $response->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, masked and escaped on output.
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$text = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $text, true );
		if ( $code < 200 || $code >= 300 ) {
			$detail = is_array( $data ) ? self::detail( $data['error']['message'] ?? $data['error'] ?? $data['detail'] ?? $data['message'] ?? '' ) : '';
			$detail = mb_substr( $detail, 0, 200 );
			// Which fields were rejected and how to put them right (Yep).
			$issues  = is_array( $data ) ? self::issues( $data['validation']['issues'] ?? null ) : '';
			$detail  = trim( ( '' === $issues ? '' : mb_substr( $issues, 0, 300 ) . ' - ' ) . $detail, ' -' );
			$message = 'HTTP ' . $code . ( '' === $detail ? '' : ': ' . $detail );
			$flagged = is_array( $data ) ? Flagged::categories_of( $data['detail'] ?? null ) : null;
			if ( null !== $flagged ) {
				throw new Flagged( $message, $flagged ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
			throw new \RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		if ( ! is_array( $data ) ) {
			throw new \RuntimeException( 'Invalid answer' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		return $data;
	}

	/**
	 * Field and hint of each entry of a validation report.
	 *
	 * @param mixed $issues List of the answer.
	 */
	private static function issues( $issues ): string {
		$texts = array();
		foreach ( is_array( $issues ) ? $issues : array() as $issue ) {
			if ( is_array( $issue ) && is_string( $issue['path'] ?? null ) ) {
				$texts[] = trim( $issue['path'] . ': ' . ( is_string( $issue['suggestion'] ?? null ) ? $issue['suggestion'] : '' ), ' :' );
			}
		}
		return implode( '; ', $texts );
	}

	/**
	 * Readable text of an error message. A list of mistakes, as fal sends it with HTTP 422, gives
	 * the field and the message of each. Everything else in it is left out, because it can repeat
	 * parts of the request such as pictures or texts.
	 *
	 * @param mixed $detail Message of the answer.
	 * @return string Empty for an unknown shape.
	 */
	private static function detail( $detail ): string {
		if ( ! is_array( $detail ) ) {
			return (string) $detail;
		}
		if ( ! array_is_list( $detail ) ) {
			foreach ( array( 'message', 'msg', 'error' ) as $key ) {
				if ( is_string( $detail[ $key ] ?? null ) ) {
					return $detail[ $key ];
				}
			}
			return '';
		}
		$texts = array();
		foreach ( $detail as $entry ) {
			if ( ! is_array( $entry ) || ! is_string( $entry['msg'] ?? null ) || '' === $entry['msg'] ) {
				continue;
			}
			$place   = is_array( $entry['loc'] ?? null ) ? array_filter( $entry['loc'], static fn( $part ): bool => is_int( $part ) || ( is_string( $part ) && 'body' !== $part ) ) : array();
			$texts[] = ( $place ? implode( '.', $place ) . ': ' : '' ) . $entry['msg'];
		}
		return implode( '; ', $texts );
	}
}
