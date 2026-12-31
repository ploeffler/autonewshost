<?php
/**
 * Settings of the OpenAI sandbox.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Stored in the option self::OPTION as {enabled, connection, model, max_run_usd}. Off by
 * default. There is no key here: it is the one of an OpenAI connection.
 */
final class OpenAiConfig {

	public const OPTION = 'anh_sandbox_openai';

	/**
	 * A small model is enough: it only runs one command.
	 */
	public const MODEL = 'gpt-6-luna';

	/**
	 * The container alone costs up to 0.36 US dollars for an hour.
	 */
	public const MIN_RUN_USD = 0.4;

	private const RUN_USD = 0.5;

	/**
	 * All settings.
	 *
	 * @return array{enabled:bool,connection:string,model:string,max_run_usd:float}
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$run    = $stored['max_run_usd'] ?? null;
		return array(
			'enabled'     => ! empty( $stored['enabled'] ),
			'connection'  => (string) ( $stored['connection'] ?? '' ),
			'model'       => (string) ( $stored['model'] ?? '' ) ? (string) $stored['model'] : self::MODEL,
			'max_run_usd' => is_numeric( $run ) && (float) $run >= self::MIN_RUN_USD ? (float) $run : self::RUN_USD,
		);
	}

	/**
	 * Saves the settings.
	 *
	 * @param bool   $enabled     Whether it is used.
	 * @param string $connection  Connection id.
	 * @param string $model       Model, empty for the default.
	 * @param float  $max_run_usd Most one run may cost.
	 */
	public static function save( bool $enabled, string $connection, string $model, float $max_run_usd ): void {
		update_option(
			self::OPTION,
			array(
				'enabled'     => $enabled,
				'connection'  => $connection,
				'model'       => $model,
				'max_run_usd' => $max_run_usd,
			),
			false
		);
	}

	/**
	 * The OpenAI connections a key can be taken from.
	 *
	 * @return Connection[]
	 */
	public static function connections(): array {
		return array_values( array_filter( Repository::all(), static fn( Connection $c ): bool => 'openai' === $c->driver ) );
	}

	/**
	 * The chosen connection if it is switched on and has a key.
	 */
	public static function connection(): ?Connection {
		$chosen = self::all()['connection'];
		foreach ( self::connections() as $c ) {
			if ( $c->id === $chosen && $c->enabled && '' !== $c->get( 'api_key' ) ) {
				return $c;
			}
		}
		return null;
	}
}
