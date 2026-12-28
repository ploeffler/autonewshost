<?php
/**
 * Settings of the social channels.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Publish\Telegram\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * Option `anh_social` (not autoloaded, not part of the export, removed with all `anh_`
 * options on uninstall): per channel "enabled" and "level". The fields of a channel are in
 * its connection (Services::channel()).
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
	 * Stored entry of a channel over the defaults.
	 *
	 * @param string $channel Channel id.
	 * @return array{enabled:bool,level:string}
	 */
	public static function of( string $channel ): array {
		$saved = get_option( self::OPTION, array() );
		$entry = is_array( $saved ) && is_array( $saved[ $channel ] ?? null ) ? $saved[ $channel ] : array();
		return array(
			'enabled' => ! empty( $entry['enabled'] ),
			'level'   => in_array( $entry['level'] ?? '', self::LEVELS, true ) ? $entry['level'] : self::MANUAL,
		);
	}

	/**
	 * The settings in clear text.
	 *
	 * @param Channel $channel Driver.
	 */
	public static function credentials( Channel $channel ): Credentials {
		self::adopt();
		return self::open( $channel, Services::settings( Services::channel( $channel->id() ) ) );
	}

	/**
	 * Settings of a connection as credentials of its channel.
	 *
	 * @param Channel              $channel  Driver.
	 * @param array<string,string> $settings Settings in clear text.
	 */
	public static function open( Channel $channel, array $settings ): Credentials {
		$values  = array();
		$secrets = array();
		foreach ( $channel->fields() as $key => $field ) {
			$values[ $key ] = (string) ( $settings[ $key ] ?? '' );
			if ( ! empty( $field['secret'] ) ) {
				$secrets[] = $key;
			}
		}
		return new Credentials( $values, $secrets );
	}

	/**
	 * Whether every required setting is there and readable.
	 *
	 * @param Channel $channel Driver.
	 */
	public static function complete( Channel $channel ): bool {
		$credentials = self::credentials( $channel );
		foreach ( $channel->fields() as $key => $field ) {
			if ( ! empty( $field['required'] ) && '' === $credentials->get( $key ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Stores the switch and the approval level.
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
