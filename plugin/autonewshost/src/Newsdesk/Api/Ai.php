<?php
/**
 * AI text tasks of other plugins over the configured connections.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Api;

use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\AI\Base;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\CallerUsage;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Connections\Usage;

defined( 'ABSPATH' ) || exit;

/**
 * The active connection is asked first, then the other AI connections used for
 * checking, in their order. Limits, amounts and cost counting are those of the
 * connection; the caller's share is counted on top. A newsroom with a connection of its
 * own for writing uses that one alone, also if it cannot answer.
 */
final class Ai {

	/**
	 * Longest system plus prompt text in bytes.
	 */
	public const MAX_INPUT = 400000;

	/**
	 * Runs one task.
	 *
	 * @param array<string,mixed> $request caller, prompt, system, schema, tier, newsroom.
	 * @return array<string,mixed>|\WP_Error data, connection, provider, usage.
	 */
	public static function run( array $request ) {
		$caller = sanitize_key( (string) ( $request['caller'] ?? '' ) );
		$prompt = (string) ( $request['prompt'] ?? '' );
		$system = (string) ( $request['system'] ?? '' );
		if ( '' === $caller || '' === trim( $prompt ) ) {
			return new \WP_Error( 'anh_nd_invalid', 'caller and prompt are required.', array( 'status' => 400 ) );
		}
		if ( strlen( $system ) + strlen( $prompt ) > self::MAX_INPUT ) {
			return new \WP_Error( 'anh_nd_too_large', 'The text is too long.', array( 'status' => 413 ) );
		}
		$schema      = isset( $request['schema'] ) && is_array( $request['schema'] ) && $request['schema'] ? $request['schema'] : array(
			'type'                 => 'object',
			'properties'           => array( 'text' => array( 'type' => 'string' ) ),
			'required'             => array( 'text' ),
			'additionalProperties' => false,
		);
		$connections = self::connections( absint( $request['newsroom'] ?? 0 ) );
		$errors      = array();
		$spent       = null;
		try {
			$result = Usage::measure(
				static function () use ( $request, $connections, $system, $prompt, $schema, &$errors ) {
					$providers = Registry::providers();
					foreach ( $connections as $c ) {
						if ( ! $c->enabled || ! isset( $providers[ $c->driver ] ) ) { // Only the one of a newsroom can be like that.
							$errors[] = $c->label . ': ' . Gate::reason_text( 'inactive', $c );
							continue;
						}
						try {
							$provider = Base::tiered( new $providers[ $c->driver ]( $c ), (string) ( $request['tier'] ?? 'check' ) );
							return array(
								'data'       => $provider->complete( $system, $prompt, $schema ),
								'connection' => $c->id,
								'provider'   => $c->driver,
							);
						} catch ( AiException $e ) {
							$errors[] = $c->label . ': ' . Secrets::mask( $e->getMessage(), $c );
						}
					}
					return null;
				},
				$spent
			);
		} finally {
			if ( $spent && $spent['calls'] > 0 ) {
				CallerUsage::add( $caller, $spent );
			}
		}
		if ( null === $result ) {
			$message = $errors ? implode( ' | ', $errors ) : 'No AI connection is available.';
			return new \WP_Error( 'anh_nd_ai_failed', $message, array( 'status' => 502 ) );
		}
		$result['usage'] = $spent;
		return $result;
	}

	/**
	 * Connections in the order they are tried.
	 *
	 * @param int $newsroom Newsroom something is written for, 0 for everything else.
	 * @return Connection[] Only the one of the newsroom if it has one, even if it is switched off.
	 */
	public static function connections( int $newsroom = 0 ): array {
		$own = Registry::writer( $newsroom );
		if ( $own ) {
			return array( $own );
		}
		$providers = Registry::providers();
		$active    = Registry::active_connection();
		$out       = isset( $providers[ $active->driver ] ) && $active->enabled ? array( $active->id => $active ) : array();
		foreach ( Registry::connections() as $c ) {
			if ( $c->enabled && in_array( 'check', $c->purposes, true ) ) {
				$out += array( $c->id => $c );
			}
		}
		return array_values( $out );
	}
}
