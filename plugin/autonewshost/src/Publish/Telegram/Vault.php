<?php
/**
 * Encryption of the bot token at rest.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

defined( 'ABSPATH' ) || exit;

/**
 * AES-256-GCM with a key derived from the salts of this site, as Cross-Source Fact Check
 * does for its mirrored secrets (it offers no public interface for that).
 */
final class Vault {

	private const CIPHER = 'aes-256-gcm';
	private const PREFIX = 'v1:';

	/**
	 * Encrypted form of a value, empty if this server cannot encrypt.
	 *
	 * @param string $plain Value.
	 */
	public static function seal( string $plain ): string {
		if ( '' === $plain || ! function_exists( 'openssl_encrypt' ) ) {
			return '';
		}
		$iv     = random_bytes( 12 );
		$tag    = '';
		$cipher = openssl_encrypt( $plain, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- binary to text.
		return false === $cipher ? '' : self::PREFIX . base64_encode( $iv . $tag . $cipher );
	}

	/**
	 * The value, empty if it cannot be read (e.g. the salts have changed).
	 *
	 * @param string $sealed Result of seal().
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
