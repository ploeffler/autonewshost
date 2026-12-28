<?php
/**
 * Settings of the avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Publish\Telegram\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * Option `anh_avatar`: switch, provider the data protection note was confirmed for, limit and
 * price. Off by default. Provider and key are in the connection "Avatar service".
 */
final class Config {

	public const OPTION = 'anh_avatar';

	/**
	 * Stored values over defaults.
	 *
	 * @return array{enabled:bool,driver:string,max_day_usd:float,usd_per_minute:float}
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'enabled'        => false,
				'driver'         => '',
				'max_day_usd'    => 0.0,
				'usd_per_minute' => 0.0,
			),
			is_array( $saved ) ? $saved : array()
		);
	}

	/**
	 * Registered drivers by id.
	 *
	 * @return array<string,Driver>
	 */
	public static function drivers(): array {
		/**
		 * Filters the drivers of external avatar services.
		 *
		 * @param Driver[] $drivers Drivers.
		 */
		$added = apply_filters( 'anh_avatar_drivers', array() );
		$found = array();
		foreach ( is_array( $added ) ? $added : array() as $driver ) {
			if ( $driver instanceof Driver ) {
				$found[ $driver->id() ] = $driver;
			}
		}
		return $found;
	}

	/**
	 * The chosen driver, if it is there.
	 */
	public static function driver(): ?Driver {
		return self::drivers()[ (string) self::all()['driver'] ] ?? null;
	}

	/**
	 * The provider the stored key belongs to, empty if there is none.
	 */
	public static function provider(): string {
		self::adopt();
		return Services::settings( Services::AVATAR )['provider'] ?? '';
	}

	/**
	 * The key in clear text, empty if none is usable. The key of one provider is never handed
	 * to another one.
	 */
	public static function key(): string {
		$driver = (string) self::all()['driver'];
		return '' !== $driver && self::provider() === $driver ? ( Services::settings( Services::AVATAR )['key'] ?? '' ) : '';
	}

	/**
	 * Moves the key version 1.0 kept in this option into the connection. One that cannot be
	 * read (the salts have changed) stays where it is.
	 */
	public static function adopt(): void {
		$saved = get_option( self::OPTION, array() );
		$key   = is_array( $saved ) ? Vault::open( (string) ( $saved['key'] ?? '' ) ) : '';
		if ( '' === $key ) {
			return;
		}
		$stored = Services::store(
			Services::AVATAR,
			array(
				'provider' => (string) ( $saved['driver'] ?? '' ),
				'key'      => $key,
			)
		);
		if ( $stored ) {
			unset( $saved['key'] );
			update_option( self::OPTION, $saved, false );
		}
	}

	/**
	 * Why the service must not be used, empty if it may. Without a daily limit and a price
	 * nothing is ordered.
	 */
	public static function missing(): string {
		$config = self::all();
		if ( ! $config['enabled'] ) {
			return 'The avatar service is switched off.';
		}
		if ( ! self::driver() ) {
			return 'No driver of an avatar service is installed.';
		}
		if ( ! in_array( self::provider(), array( '', (string) $config['driver'] ), true ) ) {
			return 'The provider of the avatar service has changed. Confirm the data protection note again.';
		}
		if ( '' === self::key() ) {
			return 'The key of the avatar service is missing.';
		}
		if ( (float) $config['max_day_usd'] <= 0 || (float) $config['usd_per_minute'] <= 0 ) {
			return 'The avatar service needs a daily limit and a price per minute.';
		}
		return '';
	}

	/**
	 * Stores checked values together with provider and key. An empty key keeps the stored one,
	 * unless the provider changes.
	 *
	 * @param bool   $enabled    Whether the service is used.
	 * @param string $driver     Driver id.
	 * @param string $key        New key in clear text, or empty.
	 * @param float  $max_day    Daily limit in US dollars.
	 * @param float  $per_minute Price of one minute of video in US dollars.
	 * @param bool   $remove_key Whether to forget the key.
	 * @return bool False if the key cannot be encrypted; then nothing is stored.
	 */
	public static function save( bool $enabled, string $driver, string $key, float $max_day, float $per_minute, bool $remove_key = false ): bool {
		self::adopt();
		$changes = array( 'provider' => $driver );
		$stored  = Services::find( Services::AVATAR );
		if ( $remove_key || '' !== $key || ( $stored && $stored->get( 'provider' ) !== $driver ) ) {
			$changes['key'] = $remove_key ? '' : $key;
		}
		if ( ! Services::store( Services::AVATAR, $changes ) ) {
			return false;
		}
		self::save_use( $enabled, $driver, $max_day, $per_minute );
		return true;
	}

	/**
	 * Stores checked values and leaves provider and key alone.
	 *
	 * @param bool   $enabled    Whether the service is used.
	 * @param string $driver     Driver id the data protection note was confirmed for.
	 * @param float  $max_day    Daily limit in US dollars.
	 * @param float  $per_minute Price of one minute of video in US dollars.
	 */
	public static function save_use( bool $enabled, string $driver, float $max_day, float $per_minute ): void {
		self::adopt();
		update_option(
			self::OPTION,
			array(
				'enabled'        => $enabled,
				'driver'         => $driver,
				'max_day_usd'    => max( 0.0, $max_day ),
				'usd_per_minute' => max( 0.0, $per_minute ),
			),
			false
		);
	}
}
