<?php
/**
 * Settings of the social channels.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

use Autonewshost\Publish\Telegram\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * Option `anh_social` (not autoloaded, not part of the export, removed with all `anh_`
 * options on uninstall): per channel "enabled", "level" and "fields". Secret fields are
 * stored encrypted.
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
	 * @return array{enabled:bool,level:string,fields:array<string,string>}
	 */
	public static function of( string $channel ): array {
		$saved = get_option( self::OPTION, array() );
		$entry = is_array( $saved ) && is_array( $saved[ $channel ] ?? null ) ? $saved[ $channel ] : array();
		return array(
			'enabled' => ! empty( $entry['enabled'] ),
			'level'   => in_array( $entry['level'] ?? '', self::LEVELS, true ) ? $entry['level'] : self::MANUAL,
			'fields'  => is_array( $entry['fields'] ?? null ) ? $entry['fields'] : array(),
		);
	}

	/**
	 * The settings in clear text.
	 *
	 * @param Channel $channel Driver.
	 */
	public static function credentials( Channel $channel ): Credentials {
		$stored  = self::of( $channel->id() )['fields'];
		$values  = array();
		$secrets = array();
		foreach ( $channel->fields() as $key => $field ) {
			$secret         = ! empty( $field['secret'] );
			$value          = (string) ( $stored[ $key ] ?? '' );
			$values[ $key ] = $secret && '' !== $value ? Vault::open( $value ) : $value;
			if ( $secret ) {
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
		if ( '' !== $value && ! empty( $field['secret'] ) ) {
			$value = Vault::seal( $value );
			if ( '' === $value ) {
				return false;
			}
		} elseif ( '' !== $value ) {
			$value = sanitize_text_field( $value );
		}
		$fields = self::of( $channel->id() )['fields'];
		if ( '' === $value ) {
			unset( $fields[ $key ] );
		} else {
			$fields[ $key ] = $value;
		}
		self::write( $channel->id(), array( 'fields' => $fields ) );
		return true;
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
		$saved[ $channel ] = array_merge( self::of( $channel ), $values );
		update_option( self::OPTION, $saved, false );
	}
}
