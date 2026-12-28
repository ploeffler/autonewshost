<?php
/**
 * Options as version 1.0.0 stored them.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- binary to text, as in 1.0.0.

/**
 * Seals like Publish\Telegram\Vault::seal() of version 1.0.0 did.
 */
final class LegacyCredentials {

	public const TELEGRAM = '123456:LEGACYaaBBccDDeeFFggHHiiJJkk';
	public const MASTODON = 'legacy-mastodon-token';
	public const YOUTUBE  = 'legacy-youtube-refresh';
	public const EXTRA    = 'legacy-extension-secret';
	public const AVATAR   = 'legacy-avatar-key';
	public const SECRETS  = array( self::TELEGRAM, self::MASTODON, self::YOUTUBE, self::EXTRA, self::AVATAR );

	/**
	 * Encrypted form of a value in version 1.0.0.
	 *
	 * @param string $plain Value.
	 */
	public static function seal( string $plain ): string {
		$iv     = random_bytes( 12 );
		$tag    = '';
		$key    = hash( 'sha256', 'anh-telegram|' . wp_salt( 'secure_auth' ), true );
		$cipher = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
		return 'v1:' . base64_encode( $iv . $tag . $cipher );
	}

	/**
	 * Fills the options.
	 */
	public static function store(): void {
		update_option(
			'anh_telegram',
			array(
				'token'              => self::seal( self::TELEGRAM ),
				'chat'               => '@standard',
				'show_chats'         => array( 7 => '@sendung' ),
				'delete_after_hours' => 5,
			)
		);
		update_option(
			'anh_social',
			array(
				'mastodon' => array(
					'enabled' => true,
					'level'   => 'auto',
					'fields'  => array(
						'server' => 'https://social.example',
						'token'  => self::seal( self::MASTODON ),
					),
				),
				'youtube'  => array(
					'enabled' => false,
					'level'   => 'manual',
					'fields'  => array( 'refresh_token' => self::seal( self::YOUTUBE ) ),
				),
				'extra'    => array(
					'enabled' => true,
					'level'   => 'manual',
					'fields'  => array( 'pin' => self::seal( self::EXTRA ) ),
				),
			)
		);
		update_option(
			'anh_avatar',
			array(
				'enabled'        => true,
				'driver'         => 'mock',
				'key'            => self::seal( self::AVATAR ),
				'max_day_usd'    => 4.0,
				'usd_per_minute' => 1.5,
			)
		);
	}

	/**
	 * All options of the plugin as they are in the database.
	 */
	public static function database(): string {
		global $wpdb;
		return implode( "\n", $wpdb->get_col( "SELECT CONCAT( option_name, ' ', option_value ) FROM {$wpdb->options} WHERE option_name LIKE '%anh%'" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
