<?php
/**
 * Credentials of the services around the shows: Telegram, social channels and the avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connections;

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\AI\OpenHands;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Module;
use Autonewshost\Publish\Telegram\Config as Telegram;
use Autonewshost\Publish\Telegram\Ledger;
use Autonewshost\Render\Avatar\Config as Avatar;
use Autonewshost\Social\Core\Config as Social;
use Autonewshost\Social\Core\Ledger as SocialLedger;

defined( 'ABSPATH' ) || exit;

/**
 * A service has one connection for the whole site. Telegram and the social channels can have more,
 * each for some newsrooms; at most one applies to a newsroom. An AI connection for some newsrooms
 * only writes for them; checking and the like always use the shared ones. The classes that use a service read it from here,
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
	 * Whether a driver belongs to these services: limits are set elsewhere.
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
		return self::is_service( $driver ) && ! self::per_newsroom( $driver ) && null !== self::find( $driver );
	}

	/**
	 * Whether connections of this driver can be given to newsrooms: Telegram, every social
	 * channel, also one of an extension, and AI connections for writing.
	 *
	 * @param string $driver Driver id.
	 */
	public static function per_newsroom( string $driver ): bool {
		return self::TELEGRAM === $driver || str_starts_with( $driver, self::channel( '' ) ) || self::can_write( $driver );
	}

	/**
	 * Whether a driver is an AI that can write for single newsrooms. OpenHands cannot: its
	 * environment also renders the videos of all newsrooms.
	 *
	 * @param string $driver Driver id.
	 */
	public static function can_write( string $driver ): bool {
		$class = Repository::drivers()[ $driver ] ?? null;
		return $class && 'ai' === $class::type() && OpenHands::id() !== $driver;
	}

	/**
	 * Whether a connection is an AI connection for single newsrooms, which must be used for
	 * nothing but writing for them. It stays one if its driver is missing.
	 *
	 * @param Connection $c Connection.
	 */
	public static function only_writes( Connection $c ): bool {
		return null !== $c->newsrooms && ! self::is_service( $c->driver );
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
	 * The connection of a service for all newsrooms.
	 *
	 * @param string $driver Driver id.
	 */
	public static function find( string $driver ): ?Connection {
		foreach ( Repository::all() as $c ) {
			if ( $c->driver === $driver && null === $c->newsrooms ) {
				return $c;
			}
		}
		return null;
	}

	/**
	 * The connection that applies to a newsroom: its own, else the one for all. Its own one is
	 * the answer even if it is switched off, so that nothing goes out through another account.
	 *
	 * @param string $driver      Driver id.
	 * @param int    $newsroom_id Newsroom.
	 */
	public static function for_newsroom( string $driver, int $newsroom_id ): ?Connection {
		foreach ( Repository::all() as $c ) {
			if ( $c->driver === $driver && in_array( $newsroom_id, $c->newsrooms ?? array(), true ) ) {
				return $c;
			}
		}
		return self::find( $driver );
	}

	/**
	 * Whether a connection may be used for a newsroom: it is for all, or for this one.
	 *
	 * @param Connection $c           Connection.
	 * @param int        $newsroom_id Newsroom.
	 */
	public static function allows( Connection $c, int $newsroom_id ): bool {
		return null === $c->newsrooms || in_array( $newsroom_id, $c->newsrooms, true );
	}

	/**
	 * Why a connection cannot apply to its newsrooms: another one already does. Null if it can.
	 *
	 * @param Connection $c Connection as it is to be stored.
	 */
	public static function conflict( Connection $c ): ?string {
		if ( ! self::per_newsroom( $c->driver ) ) {
			return null;
		}
		$ai = self::can_write( $c->driver );
		if ( $ai && null !== $c->newsrooms && '' !== $c->id && Registry::active_connection_id() === $c->id ) {
			return __( 'This connection is in use for checking, so it cannot be for single newsrooms. Put another connection in use first.', 'autonewshost' );
		}
		foreach ( Repository::all() as $other ) {
			// A newsroom writes with one AI, whatever its provider. For all there can be several.
			if ( $other->id === $c->id || ( $ai ? ! self::only_writes( $other ) : $other->driver !== $c->driver ) ) {
				continue;
			}
			if ( null === $c->newsrooms && null === $other->newsrooms ) {
				/* translators: %s: name of a connection. */
				return sprintf( __( '"%s" already applies to all newsrooms. Choose newsrooms for this connection.', 'autonewshost' ), $other->label );
			}
			$both = array_intersect( $c->newsrooms ?? array(), $other->newsrooms ?? array() );
			if ( $both ) {
				$names = array_column( array_intersect_key( NewsroomGuard::newsrooms(), array_flip( $both ) ), 'name' );
				/* translators: 1: names of newsrooms, 2: name of a connection. */
				return sprintf( __( 'A newsroom has only one connection of this kind. "%2$s" already applies to: %1$s.', 'autonewshost' ), implode( ', ', $names ), $other->label );
			}
		}
		return null;
	}

	/**
	 * Takes a deleted newsroom out of all connections. One that is left without a newsroom
	 * applies to none, not to all.
	 *
	 * @param int $newsroom_id Newsroom.
	 */
	public static function forget_newsroom( int $newsroom_id ): void {
		foreach ( Repository::all() as $c ) {
			if ( in_array( $newsroom_id, $c->newsrooms ?? array(), true ) ) {
				Repository::save( $c->with_newsrooms( array_values( array_diff( $c->newsrooms, array( $newsroom_id ) ) ) ) );
			}
		}
	}

	/**
	 * Number of sent messages that can no longer be deleted once a connection is removed.
	 *
	 * @param Connection $c Connection.
	 */
	public static function deletable_posts( Connection $c ): int {
		if ( self::TELEGRAM === $c->driver ) {
			return Ledger::deletable( $c->id );
		}
		// The plugin cannot delete videos on YouTube, with or without the connection.
		$social = str_starts_with( $c->driver, self::channel( '' ) ) && self::channel( 'youtube' ) !== $c->driver;
		return $social ? SocialLedger::deletable( substr( $c->driver, strlen( self::channel( '' ) ) ), $c->id ) : 0;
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
		$saved = Repository::save( $c->with_settings( $settings )->with_enabled( $c->enabled || array() !== $given ) );
		if ( $settings !== $c->settings ) {
			StatusStore::forget( $saved->id ); // The last result was about the old credentials.
		}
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
