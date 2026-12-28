<?php
/**
 * Connection of a social channel.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connections\Drivers;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Driver;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Social\Core\Channel;
use Autonewshost\Social\Core\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Fields and check come from the channel's own driver. Switch and approval level belong to
 * the channel (Social\Core\Config).
 */
abstract class SocialChannel implements Driver {

	/**
	 * Driver of the channel.
	 */
	abstract protected static function channel(): Channel;

	/** {@inheritDoc} */
	public static function id(): string {
		return Services::channel( static::channel()->id() );
	}

	/** {@inheritDoc} */
	public static function type(): string {
		return 'channel';
	}

	/** {@inheritDoc} */
	public static function label(): string {
		return static::channel()->label();
	}

	/**
	 * Settings fields. A fifth entry is a help text.
	 *
	 * @return array<string,array<int,mixed>>
	 */
	public static function fields(): array {
		return array_map(
			static fn( array $field ): array => array( $field['label'], empty( $field['secret'] ) ? 'text' : 'password', '', array(), $field['help'] ?? '' ),
			static::channel()->fields()
		);
	}

	/**
	 * Fields that say where secrets are sent: when one changes, stored secrets are dropped.
	 *
	 * @return string[]
	 */
	public static function targets(): array {
		return array_keys( array_filter( static::channel()->fields(), static fn( array $field ): bool => ! empty( $field['target'] ) ) );
	}

	/** {@inheritDoc} */
	public static function paid(): bool {
		return false;
	}

	/** {@inheritDoc} */
	public static function external_service(): array {
		return array(
			'name'        => static::label(),
			'purpose'     => __( 'Publishes posts about approved episodes.', 'autonewshost' ),
			'data'        => __( 'Text, link and, if there is one, the video of the post.', 'autonewshost' ),
			'terms_url'   => '',
			'privacy_url' => '',
		);
	}

	/** {@inheritDoc} */
	public static function legacy(): ?Connection {
		return null;
	}

	/** {@inheritDoc} */
	public function status( Connection $c ): Status {
		$channel     = static::channel();
		$credentials = Config::open( $channel, $c->settings );
		foreach ( $channel->fields() as $key => $field ) {
			if ( ! empty( $field['required'] ) && '' === $credentials->get( $key ) ) {
				return new Status( Status::NOT_CONFIGURED, checked_at: time() );
			}
		}
		$start = microtime( true );
		try {
			$result = $channel->test( $credentials );
			$ok     = $result->is_ok();
			$error  = $result->error;
		} catch ( \Throwable $e ) {
			$ok    = false;
			$error = $e->getMessage();
		}
		$ms = (int) round( ( microtime( true ) - $start ) * 1000 );
		return $ok
			? new Status( Status::OK, true, true, latency_ms: $ms, checked_at: time() )
			: new Status( Status::ERROR, error: $credentials->scrub( $error ), error_at: time(), latency_ms: $ms, checked_at: time() );
	}
}
