<?php
/**
 * Connection "Telegram bot".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connections\Drivers;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Driver;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Publish\Telegram\BotApi;
use Autonewshost\Publish\Telegram\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the bot token. Chats and retention belong to the distribution (Publish\Telegram\Config).
 */
final class Telegram implements Driver {

	/** {@inheritDoc} */
	public static function id(): string {
		return Services::TELEGRAM;
	}

	/** {@inheritDoc} */
	public static function type(): string {
		return 'channel';
	}

	/** {@inheritDoc} */
	public static function label(): string {
		return __( 'Telegram', 'autonewshost' );
	}

	/** {@inheritDoc} */
	public static function fields(): array {
		return array( 'token' => array( __( 'Bot token', 'autonewshost' ), 'password', '' ) );
	}

	/**
	 * Whether a value can be stored in a field.
	 *
	 * @param string $field Field key.
	 * @param string $value Entered value, not empty.
	 */
	public static function accepts( string $field, string $value ): bool {
		return 'token' !== $field || Config::is_token( $value );
	}

	/** {@inheritDoc} */
	public static function paid(): bool {
		return false;
	}

	/** {@inheritDoc} */
	public static function external_service(): array {
		return array(
			'name'        => 'Telegram',
			'purpose'     => __( 'Sends finished episodes to the chats of the shows.', 'autonewshost' ),
			'data'        => __( 'Title, text and media of the episode.', 'autonewshost' ) . ' ' . __( 'The channel search reads the recent events of the bot and keeps only number, name and kind of its channels and groups.', 'autonewshost' ),
			'terms_url'   => 'https://telegram.org/tos',
			'privacy_url' => 'https://telegram.org/privacy',
		);
	}

	/** {@inheritDoc} */
	public static function legacy(): ?Connection {
		return null;
	}

	/** {@inheritDoc} */
	public function status( Connection $c ): Status {
		if ( '' === $c->get( 'token' ) ) {
			return new Status( Status::NOT_CONFIGURED, checked_at: time() );
		}
		$start  = microtime( true );
		$answer = ( new BotApi( $c->get( 'token' ) ) )->call( 'getMe', array() );
		$ms     = (int) round( ( microtime( true ) - $start ) * 1000 );
		if ( ! $answer['ok'] ) {
			return new Status( Status::ERROR, ! $answer['unknown'], error: $answer['error'], error_at: time(), latency_ms: $ms, checked_at: time() );
		}
		$name = (string) ( $answer['result']['username'] ?? '' );
		return new Status( Status::OK, true, true, '' !== $name ? '@' . $name : null, latency_ms: $ms, checked_at: time() );
	}
}
