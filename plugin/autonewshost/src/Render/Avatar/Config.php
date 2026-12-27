<?php
/**
 * Settings of the avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Publish\Telegram\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * Option `anh_avatar`. Off by default. Cross-Source Fact Check offers no public interface
 * for keys and limits of video services, so both live here; the key is stored encrypted.
 */
final class Config {

	public const OPTION = 'anh_avatar';

	/**
	 * Stored values over defaults.
	 *
	 * @return array{enabled:bool,driver:string,key:string,max_day_usd:float,usd_per_minute:float}
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'enabled'        => false,
				'driver'         => '',
				'key'            => '',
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
	 * The key in clear text, empty if none is usable.
	 */
	public static function key(): string {
		return Vault::open( (string) self::all()['key'] );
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
		if ( '' === self::key() ) {
			return 'The key of the avatar service is missing.';
		}
		if ( (float) $config['max_day_usd'] <= 0 || (float) $config['usd_per_minute'] <= 0 ) {
			return 'The avatar service needs a daily limit and a price per minute.';
		}
		return '';
	}

	/**
	 * Stores checked values. An empty key keeps the stored one.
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
		$sealed = $remove_key ? '' : (string) self::all()['key'];
		if ( ! $remove_key && '' !== $key ) {
			$sealed = Vault::seal( $key );
			if ( '' === $sealed ) {
				return false;
			}
		}
		update_option(
			self::OPTION,
			array(
				'enabled'        => $enabled,
				'driver'         => $driver,
				'key'            => $sealed,
				'max_day_usd'    => max( 0.0, $max_day ),
				'usd_per_minute' => max( 0.0, $per_minute ),
			),
			false
		);
		return true;
	}
}
