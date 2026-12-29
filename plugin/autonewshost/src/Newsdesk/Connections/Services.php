<?php
/**
 * Credentials of the services around the shows: Telegram, social channels and the avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connections;

use Autonewshost\Admin\Backend;
use Autonewshost\Newsdesk\Module;
use Autonewshost\Publish\Telegram\Config as Telegram;
use Autonewshost\Render\Avatar\Config as Avatar;
use Autonewshost\Social\Core\Config as Social;

defined( 'ABSPATH' ) || exit;

/**
 * Each service has at most one connection. The classes that use a service read it from here,
 * also while Cross-Source Fact Check is active and the newsdesk does not run.
 */
final class Services {

	public const TELEGRAM = 'telegram';
	public const AVATAR   = 'avatar';

	/**
	 * Kinds of connections (Driver::type()).
	 */
	public const TYPES = array( 'channel', 'avatar' );

	/**
	 * Drivers of this plugin's services.
	 *
	 * @return array<string,class-string<Driver>>
	 */
	public static function drivers(): array {
		return array(
			self::TELEGRAM              => Drivers\Telegram::class,
			self::channel( 'mastodon' ) => Drivers\Mastodon::class,
			self::channel( 'bluesky' )  => Drivers\Bluesky::class,
			self::channel( 'youtube' )  => Drivers\YouTube::class,
			self::AVATAR                => Drivers\Avatar::class,
		);
	}

	/**
	 * Driver id of a social channel. A channel of an extension has no driver class.
	 *
	 * @param string $channel Channel::id().
	 */
	public static function channel( string $channel ): string {
		return 'social-' . $channel;
	}

	/**
	 * Whether a driver belongs to these services: one connection only, limits elsewhere.
	 *
	 * @param string $driver Driver id.
	 */
	public static function is_service( string $driver ): bool {
		return isset( self::drivers()[ $driver ] ) || str_starts_with( $driver, self::channel( '' ) );
	}

	/**
	 * Whether another connection of this driver must not be added.
	 *
	 * @param string $driver Driver id.
	 */
	public static function taken( string $driver ): bool {
		return self::is_service( $driver ) && null !== self::find( $driver );
	}

	/**
	 * Whether the credentials of a service are entered in the tab "Connections". While
	 * the newsdesk rests its sections do not exist.
	 *
	 * @param string $driver Driver id.
	 */
	public static function central( string $driver ): bool {
		return Module::running() && isset( Repository::drivers()[ $driver ] );
	}

	/**
	 * Prints where the credentials of a service are entered.
	 */
	public static function hint(): void {
		if ( current_user_can( 'manage_options' ) ) {
			echo '<a href="' . esc_url( Backend::url( Backend::CONNECTIONS ) ) . '">' . esc_html__( 'Enter the credentials under Connections', 'autonewshost' ) . '</a>';
			return;
		}
		echo esc_html__( 'An administrator enters the credentials under Connections.', 'autonewshost' );
	}

	/**
	 * The connection of a service.
	 *
	 * @param string $driver Driver id.
	 */
	public static function find( string $driver ): ?Connection {
		foreach ( Repository::all() as $c ) {
			if ( $c->driver === $driver ) {
				return $c;
			}
		}
		return null;
	}

	/**
	 * Settings in clear text; none if the connection is missing or switched off.
	 *
	 * @param string $driver Driver id.
	 * @return array<string,string>
	 */
	public static function settings( string $driver ): array {
		$c = self::find( $driver );
		return $c && $c->enabled ? $c->settings : array();
	}

	/**
	 * Changes settings of a service. The connection is added when needed, and removed with its last setting.
	 *
	 * @param string               $driver  Driver id.
	 * @param array<string,string> $changes Field => value in clear text, empty to remove it.
	 * @param string               $label   Name of a new connection without a driver class.
	 * @return bool False if this server cannot encrypt; then nothing is stored.
	 */
	public static function store( string $driver, array $changes, string $label = '' ): bool {
		$given = array_filter( $changes, static fn( string $value ): bool => '' !== $value );
		foreach ( array_keys( $given ) as $field ) {
			if ( ! function_exists( 'openssl_encrypt' ) && Secrets::is_secret( $driver, (string) $field ) ) {
				return false;
			}
		}
		$c        = self::find( $driver );
		$settings = array_merge( array_diff_key( $c ? $c->settings : array(), $changes ), $given );
		if ( ! $settings ) {
			if ( $c ) {
				Repository::delete( $c->id );
			}
			return true;
		}
		if ( ! $c ) {
			$class = Repository::drivers()[ $driver ] ?? null;
			$c     = new Connection( '', $driver, $class ? $class::label() : $label, true, array( $class ? $class::type() : 'channel' ) );
		}
		Repository::save( $c->with_settings( $settings )->with_enabled( $c->enabled || array() !== $given ) );
		return true;
	}

	/**
	 * Moves the credentials version 1.0 stored in the options of each service.
	 */
	public static function adopt(): void {
		Telegram::adopt();
		Social::adopt();
		Avatar::adopt();
	}
}
