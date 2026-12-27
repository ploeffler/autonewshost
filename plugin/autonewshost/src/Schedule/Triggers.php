<?php
/**
 * The ways the tick is called.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Schedule;

defined( 'ABSPATH' ) || exit;

/**
 * Factchecker's publish stage, WP-Cron, WP-CLI and a REST route with its own key.
 */
final class Triggers {

	public const CRON_HOOK  = 'anh_tick';
	public const INTERVAL   = 'anh_minute';
	public const KEY_OPTION = 'anh_tick_key';

	/**
	 * Least seconds between two runs over the REST route.
	 */
	public const REST_PAUSE = 20;
	public const REST_LOCK  = 'anh_tick_rest';

	/**
	 * Hooks all triggers.
	 */
	public static function register(): void {
		add_action( 'anh_tick_hint', array( self::class, 'on_hint' ), 10, 0 );
		add_action( 'anh_breaking', array( self::class, 'on_breaking' ), 10, 1 );
		add_filter( 'cron_schedules', array( self::class, 'add_interval' ) ); // phpcs:ignore WordPress.WP.CronInterval -- one minute is intended.
		add_action( self::CRON_HOOK, array( self::class, 'on_cron' ), 10, 0 );
		add_action( 'init', array( self::class, 'ensure_cron' ) );
		add_action( 'rest_api_init', array( self::class, 'register_route' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'autonewshost tick', array( self::class, 'cli' ) );
		}
	}

	/**
	 * Inside Factchecker's run: keep it short.
	 */
	public static function on_hint(): void {
		Schedule::tick( 'hint', null, null, 2.0 );
	}

	/**
	 * A breaking news event.
	 *
	 * @param int $event_id Event id.
	 */
	public static function on_breaking( $event_id ): void {
		Schedule::breaking( (int) $event_id );
	}

	/**
	 * WP-Cron event.
	 */
	public static function on_cron(): void {
		Schedule::tick( 'cron' );
	}

	/**
	 * Runs one tick and reports the result.
	 */
	public static function cli(): void {
		$result = Schedule::tick( 'cli', null, null, 30.0 );
		\WP_CLI::success( sprintf( '%d due job(s)%s.', count( $result['jobs'] ), $result['complete'] ? '' : ', not finished' ) );
	}

	/**
	 * Adds the interval of one minute.
	 *
	 * @param array<string,array<string,mixed>> $schedules Intervals.
	 * @return array<string,array<string,mixed>>
	 */
	public static function add_interval( $schedules ): array {
		$schedules[ self::INTERVAL ] = array(
			'interval' => 60,
			'display'  => __( 'Every minute', 'autonewshost' ),
		);
		return $schedules;
	}

	/**
	 * Schedules the WP-Cron event if it is missing.
	 */
	public static function ensure_cron(): void {
		register_deactivation_hook( ANH_FILE, array( self::class, 'unschedule' ) );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 60, self::INTERVAL, self::CRON_HOOK );
		}
	}

	/**
	 * Removes the WP-Cron event.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * The secret of the REST route, created on first use.
	 */
	public static function key(): string {
		$key = (string) get_option( self::KEY_OPTION, '' );
		if ( '' === $key ) {
			add_option( self::KEY_OPTION, wp_generate_password( 40, false ), '', false );
			$key = (string) get_option( self::KEY_OPTION, '' );
		}
		return $key;
	}

	/**
	 * Address for external cron services. Contains the key.
	 */
	public static function url(): string {
		return add_query_arg( 'key', self::key(), rest_url( 'autonewshost/v1/tick' ) );
	}

	/**
	 * Registers `autonewshost/v1/tick`.
	 */
	public static function register_route(): void {
		register_rest_route(
			'autonewshost/v1',
			'/tick',
			array(
				'methods'             => array( 'GET', 'POST' ),
				'callback'            => array( self::class, 'rest' ),
				// An external cron service has no user and no nonce: the key is the permission.
				'permission_callback' => array( self::class, 'check_key' ),
			)
		);
	}

	/**
	 * Whether the request carries the key.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function check_key( $request ): bool {
		$given  = $request->get_param( 'key' );
		$stored = (string) get_option( self::KEY_OPTION, '' );
		return is_string( $given ) && '' !== $stored && hash_equals( $stored, $given );
	}

	/**
	 * Runs one tick, at most one every REST_PAUSE seconds.
	 *
	 * @return array{jobs:int,complete:bool}|\WP_Error
	 */
	public static function rest() {
		if ( get_transient( self::REST_LOCK ) ) {
			return new \WP_Error( 'anh_tick_too_soon', 'Too many requests.', array( 'status' => 429 ) );
		}
		set_transient( self::REST_LOCK, 1, self::REST_PAUSE );
		$result = Schedule::tick( 'rest' );
		return array(
			'jobs'     => count( $result['jobs'] ),
			'complete' => $result['complete'],
		);
	}
}
