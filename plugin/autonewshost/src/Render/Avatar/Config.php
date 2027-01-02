<?php
/**
 * Settings of the avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Fal\Library;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Publish\Telegram\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * Option `anh_avatar`: switch, provider the data protection note was confirmed for, limit and
 * price. Off by default. Provider and key are in the connection "Avatar service". `reserve_usd` is
 * the part of the daily limit only breaking news may use (class Limits).
 *
 * Only for a SoundDriver: model, a picture size for each model, a price per minute for each model
 * and size, the price of the speech, a
 * voice of the service for each presenter with its settings (class PersonVoice), and the limits of
 * class Quality.
 */
final class Config {

	public const OPTION = 'anh_avatar';

	/**
	 * Stored values over defaults.
	 *
	 * @return array{enabled:bool,driver:string,max_day_usd:float,usd_per_minute:float,model:string,sizes:array<string,string>,prices:array<string,float>,usd_per_1000:float,voices:array<int,string>,voice_settings:array<int,array<string,mixed>>,quality:array<string,array{mode:string,limit:float}>,reserve_usd:float}
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'enabled'        => false,
				'driver'         => '',
				'max_day_usd'    => 0.0,
				'usd_per_minute' => 0.0,
				'model'          => '',
				'sizes'          => array(),
				'prices'         => array(),
				'usd_per_1000'   => 0.0,
				'voices'         => array(),
				'voice_settings' => array(),
				'quality'        => array(),
				'reserve_usd'    => 0.0,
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
		 * @param Driver[] $drivers Drivers, with the one for fal.ai.
		 */
		$added = apply_filters( 'anh_avatar_drivers', array( new FalDriver() ) );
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
	 * Chosen model of a SoundDriver: the stored one, else its default. Empty for other drivers.
	 */
	public static function model(): string {
		$driver = self::driver();
		$models = $driver instanceof SoundDriver ? $driver->models() : array();
		$stored = (string) self::all()['model'];
		return isset( $models[ $stored ] ) ? $stored : (string) array_key_first( $models );
	}

	/**
	 * Model that counts for a choice of a newsroom or a show: the chosen one, else the website's.
	 * A chosen model that the service dropped is kept, so that the way fails with a reason instead of
	 * quietly making the video with another model (issue #589, point 6).
	 *
	 * @param array{model:string,size:string} $choice Model and size of a way, empty for none.
	 */
	public static function model_of( array $choice ): string {
		$chosen = (string) ( $choice['model'] ?? '' );
		return '' !== $chosen ? $chosen : self::model();
	}

	/**
	 * Picture size that counts for a choice: the chosen one while it belongs to this model, else the
	 * one the page "Connections" set.
	 *
	 * @param array{model:string,size:string} $choice Model and size of a way, empty for none.
	 * @param string                          $model  Model that counts.
	 */
	public static function size_of( array $choice, string $model ): string {
		$size = (string) ( $choice['size'] ?? '' );
		if ( '' === $size || (string) ( $choice['model'] ?? '' ) !== $model ) {
			return self::size( $model );
		}
		$driver = self::driver();
		$sizes  = $driver instanceof SoundDriver ? ( $driver->models()[ $model ]['sizes'] ?? array() ) : array();
		return isset( $sizes[ $size ] ) && array_key_first( $sizes ) !== $size ? $size : '';
	}

	/**
	 * Chosen picture size of a model, empty for the usual one (its first). Orders carry it, so
	 * an order without a size is one of the usual size.
	 *
	 * @param string $model Model.
	 */
	public static function size( string $model ): string {
		$driver = self::driver();
		$sizes  = $driver instanceof SoundDriver ? ( $driver->models()[ $model ]['sizes'] ?? array() ) : array();
		$stored = (string) ( self::all()['sizes'][ $model ] ?? '' );
		return isset( $sizes[ $stored ] ) && array_key_first( $sizes ) !== $stored ? $stored : '';
	}

	/**
	 * Confirmed price per minute of a model in one size in US dollars, 0 if there is none.
	 *
	 * @param string      $model Model.
	 * @param string|null $size  Size of an order, empty for the usual one; null for the chosen one.
	 */
	public static function price( string $model, ?string $size = null ): float {
		return (float) ( self::all()['prices'][ self::price_key( $model, $size ?? self::size( $model ) ) ] ?? 0 );
	}

	/**
	 * Where a price is stored. The usual size keeps the name of the model, as versions up to 1.5
	 * stored it.
	 *
	 * @param string $model Model.
	 * @param string $size  Size, empty for the usual one.
	 */
	public static function price_key( string $model, string $size ): string {
		return '' === $size ? $model : $model . '@' . $size;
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
	 * to another one. Without a key of its own, fal.ai uses the one of the fal connection.
	 */
	public static function key(): string {
		$driver = (string) self::all()['driver'];
		if ( '' === $driver || self::provider() !== $driver ) {
			return '';
		}
		$own = Services::settings( Services::AVATAR )['key'] ?? '';
		return '' !== $own ? $own : (string) self::borrowed()?->get( 'key' );
	}

	/**
	 * The fal connection whose key is used, because the avatar service has none; its limit
	 * applies as well. Null if none is used.
	 */
	public static function borrowed(): ?Connection {
		$settings = Services::settings( Services::AVATAR );
		return FalDriver::ID === ( $settings['provider'] ?? '' ) && '' === ( $settings['key'] ?? '' ) ? Library::connection() : null;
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
		$price = self::driver() instanceof SoundDriver ? self::price( self::model() ) : (float) $config['usd_per_minute'];
		if ( (float) $config['max_day_usd'] <= 0 || $price <= 0 ) {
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
	 * @param array<string,mixed> $sound model, sizes, prices, usd_per_1000, voices, voice_settings, quality and reserve_usd; what is missing stays.
	 * @return bool False if the key cannot be encrypted; then nothing is stored.
	 */
	public static function save( bool $enabled, string $driver, string $key, float $max_day, float $per_minute, bool $remove_key = false, array $sound = array() ): bool {
		self::adopt();
		$changes = array( 'provider' => $driver );
		$stored  = Services::find( Services::AVATAR );
		if ( $remove_key || '' !== $key || ( $stored && $stored->get( 'provider' ) !== $driver ) ) {
			$changes['key'] = $remove_key ? '' : $key;
		}
		if ( ! Services::store( Services::AVATAR, $changes ) ) {
			return false;
		}
		self::save_use( $enabled, $driver, $max_day, $per_minute, $sound );
		return true;
	}

	/**
	 * Stores checked values and leaves provider and key alone.
	 *
	 * @param bool   $enabled    Whether the service is used.
	 * @param string $driver     Driver id the data protection note was confirmed for.
	 * @param float  $max_day    Daily limit in US dollars.
	 * @param float  $per_minute Price of one minute of video in US dollars.
	 * @param array<string,mixed> $sound model, sizes, prices, usd_per_1000, voices, voice_settings, quality and reserve_usd; what is missing stays.
	 */
	public static function save_use( bool $enabled, string $driver, float $max_day, float $per_minute, array $sound = array() ): void {
		self::adopt();
		$fields = array_flip( array( 'model', 'sizes', 'prices', 'usd_per_1000', 'voices', 'voice_settings', 'quality', 'reserve_usd' ) );
		update_option(
			self::OPTION,
			array(
				'enabled'        => $enabled,
				'driver'         => $driver,
				'max_day_usd'    => max( 0.0, $max_day ),
				'usd_per_minute' => max( 0.0, $per_minute ),
			) + array_intersect_key( $sound + self::all(), $fields ),
			false
		);
	}
}
