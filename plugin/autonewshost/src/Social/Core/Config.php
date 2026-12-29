<?php
/**
 * Settings of the social channels.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Publish\Telegram\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * Option `anh_social` (not autoloaded, not part of the export, removed with all `anh_`
 * options on uninstall): per channel "enabled" and "level", and under "newsrooms" what single
 * newsrooms have set differently. The fields of a channel are in its connections
 * (Services::channel()), one for all newsrooms and any number for single ones.
 */
final class Config {

	public const OPTION = 'anh_social';

	/**
	 * Every approved episode goes out.
	 */
	public const AUTO = 'auto';

	/**
	 * Goes out if a person has approved the episode, else it waits for a release.
	 */
	public const PERSON_APPROVED = 'person_approved';

	/**
	 * A person releases every single post.
	 */
	public const MANUAL = 'manual';

	public const LEVELS = array( self::AUTO, self::PERSON_APPROVED, self::MANUAL );

	private const MAX_LENGTH = 2000;

	/**
	 * Switch and level that count for a newsroom: its own values, else those for all, else the defaults.
	 *
	 * @param string $channel     Channel id.
	 * @param int    $newsroom_id Newsroom, 0 for the values for all.
	 * @return array{enabled:bool,level:string}
	 */
	public static function of( string $channel, int $newsroom_id = 0 ): array {
		$entry = self::entry( $channel );
		$own   = self::own( $channel, $newsroom_id );
		return array(
			'enabled' => $own['enabled'] ?? ! empty( $entry['enabled'] ),
			'level'   => $own['level'] ?? ( in_array( $entry['level'] ?? '', self::LEVELS, true ) ? $entry['level'] : self::MANUAL ),
		);
	}

	/**
	 * What a newsroom has set itself; null where the value for all counts.
	 *
	 * @param string $channel     Channel id.
	 * @param int    $newsroom_id Newsroom.
	 * @return array{enabled:bool|null,level:string|null}
	 */
	public static function own( string $channel, int $newsroom_id ): array {
		$own = self::entry( $channel )['newsrooms'][ $newsroom_id ] ?? array();
		return array(
			'enabled' => isset( $own['enabled'] ) ? (bool) $own['enabled'] : null,
			'level'   => in_array( $own['level'] ?? '', self::LEVELS, true ) ? $own['level'] : null,
		);
	}

	/**
	 * Whether posts are published for at least one newsroom.
	 *
	 * @param string $channel Channel id.
	 */
	public static function enabled_anywhere( string $channel ): bool {
		$entry = self::entry( $channel );
		return ! empty( $entry['enabled'] ) || in_array( true, array_column( (array) ( $entry['newsrooms'] ?? array() ), 'enabled' ), true );
	}

	/**
	 * Translated names of the levels.
	 *
	 * @return array<string,string>
	 */
	public static function level_labels(): array {
		return array(
			self::MANUAL          => __( 'A person releases every post', 'autonewshost' ),
			self::PERSON_APPROVED => __( 'Automatically if a person approved the episode', 'autonewshost' ),
			self::AUTO            => __( 'Automatically for every approved episode', 'autonewshost' ),
		);
	}

	/**
	 * The connection that applies to a newsroom, also if it cannot be used now.
	 *
	 * @param string $channel     Channel id.
	 * @param int    $newsroom_id Newsroom, 0 for the connection for all.
	 */
	public static function connection( string $channel, int $newsroom_id = 0 ): ?Connection {
		self::adopt();
		return Services::for_newsroom( Services::channel( $channel ), $newsroom_id );
	}

	/**
	 * Why a connection cannot be used now, null if it can.
	 *
	 * @param Channel         $channel Driver.
	 * @param Connection|null $c       Connection.
	 */
	public static function problem( Channel $channel, ?Connection $c ): ?string {
		if ( ! $c ) {
			/* translators: %s: name of a social network. */
			return sprintf( __( 'No connection to %s applies to this newsroom.', 'autonewshost' ), $channel->label() );
		}
		if ( ! $c->enabled ) {
			/* translators: %s: name of a connection. */
			return sprintf( __( 'The connection "%s" is switched off.', 'autonewshost' ), $c->label );
		}
		if ( ! self::filled( $channel, self::open( $channel, $c->settings ) ) ) {
			/* translators: %s: name of a connection. */
			return sprintf( __( 'Required credentials of the connection "%s" are missing.', 'autonewshost' ), $c->label );
		}
		return null;
	}

	/**
	 * The settings in clear text; empty ones if the connection is missing or switched off.
	 *
	 * @param Channel $channel     Driver.
	 * @param int     $newsroom_id Newsroom, 0 for the connection for all.
	 */
	public static function credentials( Channel $channel, int $newsroom_id = 0 ): Credentials {
		$c = self::connection( $channel->id(), $newsroom_id );
		return self::open( $channel, $c && $c->enabled ? $c->settings : array(), $c ? $c->id : '' );
	}

	/**
	 * Settings of a connection as credentials of its channel.
	 *
	 * @param Channel              $channel  Driver.
	 * @param array<string,string> $settings Settings in clear text.
	 * @param string               $account  Connection id.
	 */
	public static function open( Channel $channel, array $settings, string $account = '' ): Credentials {
		$values  = array();
		$secrets = array();
		foreach ( $channel->fields() as $key => $field ) {
			$values[ $key ] = (string) ( $settings[ $key ] ?? '' );
			if ( ! empty( $field['secret'] ) ) {
				$secrets[] = $key;
			}
		}
		return new Credentials( $values, $secrets, $account );
	}

	/**
	 * Whether every required setting is there and readable.
	 *
	 * @param Channel $channel     Driver.
	 * @param int     $newsroom_id Newsroom, 0 for the connection for all.
	 */
	public static function complete( Channel $channel, int $newsroom_id = 0 ): bool {
		return self::filled( $channel, self::credentials( $channel, $newsroom_id ) );
	}

	/**
	 * Whether credentials have every required setting.
	 *
	 * @param Channel     $channel     Driver.
	 * @param Credentials $credentials Settings.
	 */
	public static function filled( Channel $channel, Credentials $credentials ): bool {
		foreach ( $channel->fields() as $key => $field ) {
			if ( ! empty( $field['required'] ) && '' === $credentials->get( $key ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Stores what a newsroom sets itself. Without any own value its entry is removed.
	 *
	 * @param string      $channel     Channel id.
	 * @param int         $newsroom_id Newsroom.
	 * @param bool|null   $enabled     Null for the value for all newsrooms.
	 * @param string|null $level       One of self::LEVELS, null for the value for all newsrooms.
	 */
	public static function set_own( string $channel, int $newsroom_id, ?bool $enabled, ?string $level ): bool {
		if ( $newsroom_id < 1 || ( null !== $level && ! in_array( $level, self::LEVELS, true ) ) ) {
			return false;
		}
		$rooms = (array) ( self::entry( $channel )['newsrooms'] ?? array() );
		$own   = array_filter(
			array(
				'enabled' => $enabled,
				'level'   => $level,
			),
			static fn( $value ): bool => null !== $value
		);
		if ( $own ) {
			$rooms[ $newsroom_id ] = $own;
		} else {
			unset( $rooms[ $newsroom_id ] );
		}
		self::write( $channel, array( 'newsrooms' => $rooms ) );
		return true;
	}

	/**
	 * Forgets a deleted newsroom.
	 *
	 * @param int $newsroom_id Newsroom.
	 */
	public static function forget_newsroom( int $newsroom_id ): void {
		$saved = get_option( self::OPTION, array() );
		foreach ( is_array( $saved ) ? $saved : array() as $channel => $entry ) {
			if ( isset( $entry['newsrooms'][ $newsroom_id ] ) ) {
				self::set_own( (string) $channel, $newsroom_id, null, null );
			}
		}
	}

	/**
	 * Stores the switch and the approval level for all newsrooms without own values.
	 *
	 * @param string $channel Channel id.
	 * @param bool   $enabled Whether posts are published.
	 * @param string $level   One of self::LEVELS.
	 */
	public static function set( string $channel, bool $enabled, string $level ): bool {
		if ( ! in_array( $level, self::LEVELS, true ) ) {
			return false;
		}
		self::write(
			$channel,
			array(
				'enabled' => $enabled,
				'level'   => $level,
			)
		);
		return true;
	}

	/**
	 * Stores one field; an empty value removes it.
	 *
	 * @param Channel $channel Driver.
	 * @param string  $key     Field of Channel::fields().
	 * @param string  $value   Value in clear text.
	 * @return bool False for an unknown field, a too long value or if it cannot be encrypted.
	 */
	public static function set_field( Channel $channel, string $key, string $value ): bool {
		$field = $channel->fields()[ $key ] ?? null;
		$value = trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $value ) );
		if ( null === $field || strlen( $value ) > self::MAX_LENGTH ) {
			return false;
		}
		if ( empty( $field['secret'] ) ) {
			$value = sanitize_text_field( $value );
		}
		self::adopt();
		if ( ! Services::store( Services::channel( $channel->id() ), array( $key => $value ), $channel->label() ) ) {
			return false;
		}
		self::forget( $channel->id(), array( $key ) );
		return true;
	}

	/**
	 * Moves the fields version 1.0 kept in this option into the connections. Works without the
	 * channel drivers. A secret that cannot be read (the salts have changed) stays where it is.
	 */
	public static function adopt(): void {
		$saved = get_option( self::OPTION, array() );
		foreach ( is_array( $saved ) ? $saved : array() as $channel => $entry ) {
			$fields = array();
			foreach ( is_array( $entry['fields'] ?? null ) ? $entry['fields'] : array() as $key => $value ) {
				$value = (string) $value;
				$value = str_starts_with( $value, Vault::PREFIX ) ? Vault::open( $value ) : $value;
				if ( '' !== $value ) {
					$fields[ $key ] = $value;
				}
			}
			if ( $fields && Services::store( Services::channel( (string) $channel ), $fields, (string) $channel ) ) {
				self::forget( (string) $channel, array_keys( $fields ) );
			}
		}
	}

	/**
	 * Removes fields that version 1.0 left in the option.
	 *
	 * @param string   $channel Channel id.
	 * @param string[] $keys    Fields.
	 */
	private static function forget( string $channel, array $keys ): void {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) || ! is_array( $saved[ $channel ]['fields'] ?? null ) ) {
			return;
		}
		$saved[ $channel ]['fields'] = array_diff_key( $saved[ $channel ]['fields'], array_flip( $keys ) );
		if ( ! $saved[ $channel ]['fields'] ) {
			unset( $saved[ $channel ]['fields'] );
		}
		update_option( self::OPTION, $saved, false );
	}

	/**
	 * Stored entry of a channel.
	 *
	 * @param string $channel Channel id.
	 * @return array<string,mixed>
	 */
	private static function entry( string $channel ): array {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) && is_array( $saved[ $channel ] ?? null ) ? $saved[ $channel ] : array();
	}

	/**
	 * Changes parts of one channel's entry.
	 *
	 * @param string              $channel Channel id.
	 * @param array<string,mixed> $values  Values.
	 */
	private static function write( string $channel, array $values ): void {
		$saved             = get_option( self::OPTION, array() );
		$saved             = is_array( $saved ) ? $saved : array();
		$saved[ $channel ] = array_merge( is_array( $saved[ $channel ] ?? null ) ? $saved[ $channel ] : array(), $values );
		update_option( self::OPTION, $saved, false );
	}
}
