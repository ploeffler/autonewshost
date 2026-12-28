<?php
/**
 * Reads credentials that version 1.0 stored.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

defined( 'ABSPATH' ) || exit;

/**
 * AES-256-GCM with a key derived from the salts of this site: iv (12 bytes), tag (16 bytes),
 * text. Used by Telegram, the social channels and the avatar service until their credentials
 * moved into the connections; new values are encrypted there (Newsdesk\Mirror\Vault).
 */
final class Vault {

	private const CIPHER = 'aes-256-gcm';
	public const PREFIX  = 'v1:';

	/**
	 * The value, empty if it cannot be read (e.g. the salts have changed).
	 *
	 * @param string $sealed Stored value.
	 */
	public static function open( string $sealed ): string {
		if ( ! str_starts_with( $sealed, self::PREFIX ) || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- binary to text.
		$raw = base64_decode( substr( $sealed, strlen( self::PREFIX ) ), true );
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), self::CIPHER, self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $plain ? '' : $plain;
	}

	/**
	 * Key of this site.
	 */
	private static function key(): string {
		return hash( 'sha256', 'anh-telegram|' . wp_salt( 'secure_auth' ), true );
	}
}
