<?php
/**
 * Checked changes to connections, shared by the page "Connections" and the REST routes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connections;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\AI\Base;
use Autonewshost\Newsdesk\Connectors\Repository as ConnectorRepository;
use Autonewshost\Newsdesk\Mirror\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * The caller checks right and nonce. A driver may add static methods: default_limit_calls() gives
 * new connections a daily limit, default_settings() values for some fields, settle( $before, $settings )
 * adjusts new settings, accepts( $field, $value ) refuses a value of the wrong form, targets() names the fields
 * that say where secrets are sent, has_check() is false if the provider offers no free check: then
 * the result of the last real call stays.
 */
final class Editor {

	/**
	 * Applies a submitted form to a connection. Empty key fields keep the stored key.
	 *
	 * @param Connection          $c    Connection.
	 * @param array<string,mixed> $post Unslashed form data.
	 */
	public static function apply( Connection $c, array $post ): Connection {
		$class    = Repository::drivers()[ $c->driver ] ?? null;
		$settings = $c->settings;
		if ( $class ) {
			foreach ( $class::fields() as $key => $spec ) {
				$posted = isset( $post['f'][ $key ] ) ? trim( (string) $post['f'][ $key ] ) : '';
				if ( 'password' === $spec[1] ) {
					if ( ! empty( $post['clear'][ $key ] ) ) {
						unset( $settings[ $key ] );
					} elseif ( '' !== $posted ) {
						$value = sanitize_text_field( $posted );
						if ( ! method_exists( $class, 'accepts' ) || $class::accepts( $key, $value ) ) {
							$settings[ $key ] = method_exists( $class, 'protect_secret' ) ? $class::protect_secret( $key, $value ) : $value;
						}
					}
					continue;
				}
				if ( 'select' === $spec[1] ) {
					$posted = isset( $spec[3] ) && array_key_exists( $posted, (array) $spec[3] ) ? $posted : (string) $spec[2];
				} else {
					$posted = 'url' === $spec[1] ? esc_url_raw( $posted ) : sanitize_text_field( $posted );
				}
				if ( '' === $posted ) {
					unset( $settings[ $key ] );
				} else {
					$settings[ $key ] = $posted;
				}
			}
			$settings = self::drop_moved_secrets( $c, $class, $settings, $post );
			$settings = method_exists( $class, 'settle' ) ? $class::settle( $c, $settings ) : $settings;
		}
		if ( $class && 'ai' === $class::type() && isset( $post['fallback_shown'] ) ) { // A form without the box changes nothing.
			$settings[ StandIn::SETTING ] = empty( $post['fallback'] ) ? '0' : '1';
		}
		if ( $class && 'ai' === $class::type() ) { // Connectors of an AI connection (at most three, default none).
			$settings = ConnectorRepository::assign( $c->with_settings( $settings ), \Autonewshost\Newsdesk\Connectors\Admin::posted_assignment( $post ) )->settings;
		}
		$label = isset( $post['label'] ) ? sanitize_text_field( (string) $post['label'] ) : '';

		$calls = isset( $post['limit_calls'] ) ? (int) $post['limit_calls'] : 0;
		$sum   = isset( $post['limit_amount'] ) ? (float) str_replace( ',', '.', (string) $post['limit_amount'] ) : 0.0;
		$unit  = sanitize_key( (string) ( $post['limit_unit'] ?? Quota::USD ) );
		$unit  = in_array( $unit, array( Quota::CREDITS, Quota::TOKENS ), true ) ? $unit : Quota::USD;
		$code  = strtoupper( sanitize_text_field( (string) ( $post['limit_currency'] ?? Currency::code() ) ) );
		$code  = in_array( $code, Currency::supported(), true ) ? $code : Currency::code();
		$old   = $c->limit_amount;
		if ( Quota::USD !== $unit ) {
			$amount = $sum > 0 ? array(
				'amount' => $sum,
				'unit'   => $unit,
			) : null;
		} elseif ( $sum > 0 && is_array( $old ) && (float) $old['amount'] === $sum && ( $old['currency'] ?? '' ) === $code ) {
			$amount = $old; // Unchanged: keep the rate it was saved with.
		} else {
			$amount = $sum > 0 ? Currency::limit( $sum, $code ) : null;
		}

		return $c->with(
			array(
				'label'         => '' !== $label ? $label : $c->label,
				'enabled'       => ! empty( $post['enabled'] ),
				'settings'      => $settings,
				'limit_calls'   => $calls > 0 ? $calls : null,
				'limit_amount'  => $amount,
				'order'         => isset( $post['order'] ) ? (int) $post['order'] : $c->order,
				'limit_adopted' => false, // Saving the form confirms a taken-over limit.
				'newsrooms'     => self::newsrooms( $c, $post ),
			)
		);
	}

	/**
	 * Newsrooms chosen in a form: `scope` "all", or "some" with the list `newsrooms`. A form
	 * without `scope` changes nothing.
	 *
	 * @param Connection          $c    Connection before the change.
	 * @param array<string,mixed> $post Unslashed form data.
	 * @return int[]|null Null for all.
	 */
	private static function newsrooms( Connection $c, array $post ): ?array {
		if ( ! isset( $post['scope'] ) || ! Services::per_newsroom( $c->driver ) ) {
			return $c->newsrooms;
		}
		if ( 'all' === $post['scope'] ) {
			return null;
		}
		$chosen = is_array( $post['newsrooms'] ?? null ) ? array_filter( $post['newsrooms'], 'is_scalar' ) : array();
		return array_values( array_intersect( array_keys( NewsroomGuard::newsrooms() ), array_map( 'absint', $chosen ) ) );
	}

	/**
	 * A stored secret never goes to another server than the one it was entered for: when a field
	 * of the driver's targets() changes, only secrets entered with it stay.
	 *
	 * @param Connection           $c            Connection before the change.
	 * @param string               $driver_class Driver class.
	 * @param array<string,string> $settings     New settings.
	 * @param array<string,mixed>  $post         Unslashed form data.
	 * @return array<string,string>
	 */
	private static function drop_moved_secrets( Connection $c, string $driver_class, array $settings, array $post ): array {
		$moved = false;
		foreach ( method_exists( $driver_class, 'targets' ) ? $driver_class::targets() : array() as $target ) {
			$moved = $moved || ( $settings[ $target ] ?? '' ) !== $c->get( $target );
		}
		foreach ( $moved ? $driver_class::fields() : array() as $key => $spec ) {
			if ( 'password' === $spec[1] && '' === trim( (string) ( $post['f'][ $key ] ?? '' ) ) ) {
				unset( $settings[ $key ] );
			}
		}
		return $settings;
	}

	/**
	 * What a submitted form asked for and apply() did not do.
	 *
	 * @param Connection          $before Connection before the change.
	 * @param Connection          $after  Result of apply().
	 * @param array<string,mixed> $post   Unslashed form data.
	 * @return string[] Messages.
	 */
	public static function problems( Connection $before, Connection $after, array $post ): array {
		$class    = Repository::drivers()[ $after->driver ] ?? null;
		$problems = array();
		foreach ( $class ? $class::fields() : array() as $key => $spec ) {
			if ( 'password' !== $spec[1] || ! empty( $post['clear'][ $key ] ) ) {
				continue;
			}
			$posted = sanitize_text_field( trim( (string) ( $post['f'][ $key ] ?? '' ) ) );
			if ( '' !== $posted && Vault::reveal( $after->get( $key ) ) !== $posted ) {
				/* translators: %s: name of a setting. */
				$problems[] = sprintf( __( '"%s" does not have the right form and was not saved.', 'autonewshost' ), $spec[0] );
			} elseif ( '' !== $posted && ! function_exists( 'openssl_encrypt' ) ) {
				/* translators: %s: name of a setting. */
				$problems[] = sprintf( __( '"%s" was not saved: this server cannot encrypt it (the PHP extension OpenSSL is missing).', 'autonewshost' ), $spec[0] );
			} elseif ( '' === $posted && '' !== $before->get( $key ) && '' === $after->get( $key ) ) {
				/* translators: %s: name of a setting. */
				$problems[] = sprintf( __( 'The server or provider has changed, so the stored value of "%s" was removed. Enter it again.', 'autonewshost' ), $spec[0] );
			}
		}
		return $problems;
	}

	/**
	 * A new connection of a driver with the driver's usual purposes.
	 *
	 * @param string $driver Driver id.
	 * @param string $label  Name; empty = the driver's name.
	 */
	public static function create( string $driver, string $label = '' ): ?Connection {
		$class = Repository::drivers()[ $driver ] ?? null;
		if ( ! $class ) {
			return null;
		}
		$label = '' !== trim( $label ) ? trim( $label ) : $class::label();
		$calls = method_exists( $class, 'default_limit_calls' ) ? (int) $class::default_limit_calls() : 0;
		$start = method_exists( $class, 'default_settings' ) ? $class::default_settings() : array();
		return new Connection( '', $driver, $label, true, 'ai' === $class::type() ? Base::PURPOSES : array( $class::type() ), $start, $calls > 0 ? $calls : null );
	}

	/**
	 * Runs the free check of a connection and stores its result; a result younger than
	 * StatusStore::CACHE is used again.
	 *
	 * @param Connection $c     Connection.
	 * @param bool       $force Check in any case.
	 * @return Status|null Null if the connection was never checked and is switched off.
	 */
	public static function check( Connection $c, bool $force = false ): ?Status {
		$status = $force ? null : StatusStore::fresh( $c->id );
		$class  = Repository::drivers()[ $c->driver ] ?? null;
		if ( ! $status && $class && $c->enabled ) {
			try {
				$status = ( new $class( $c ) )->status( $c );
			} catch ( \Throwable $e ) {
				$status = new Status( Status::ERROR, null, null, null, null, null, $e->getMessage(), time(), null, time() );
			}
			$row = $status->to_array();
			if ( null !== $row['error'] ) {
				$row['error'] = Secrets::mask( (string) $row['error'], $c );
			}
			if ( Status::UNCHECKED === $status->state && ! self::has_check( $c->driver ) ) {
				StatusStore::refresh( $c->id, Status::from_array( $row ) );
			} else {
				StatusStore::put( $c->id, Status::from_array( $row ) );
			}
		}
		return StatusStore::get( $c->id );
	}

	/**
	 * Whether the provider of a connection offers a free check.
	 *
	 * @param string $driver Driver id.
	 */
	public static function has_check( string $driver ): bool {
		$class = Repository::drivers()[ $driver ] ?? null;
		return ! $class || ! method_exists( $class, 'has_check' ) || $class::has_check();
	}
}
