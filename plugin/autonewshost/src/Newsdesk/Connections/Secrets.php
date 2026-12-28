<?php
/**
 * Keeps keys out of messages.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connections;

use Autonewshost\Newsdesk\Mirror\Vault;

/**
 * Masks stored key values and common key patterns.
 */
final class Secrets {

	/**
	 * Whether a settings field holds a secret and must be encrypted at rest.
	 *
	 * @param string $driver Driver id.
	 * @param string $field  Field key.
	 */
	public static function is_secret( string $driver, string $field ): bool {
		$class = Repository::drivers()[ $driver ] ?? null;
		if ( ! $class ) {
			return true; // Unknown kind of connection: nobody can tell, so nothing stays readable.
		}
		$spec = $class::fields()[ $field ] ?? null;
		return is_array( $spec ) ? 'password' === $spec[1] : 1 === preg_match( '/key|token|secret|password/i', $field );
	}

	/**
	 * Stored form of a secret. A secret that cannot be encrypted is not stored; what is already
	 * stored stays as it is while it is unchanged or cannot be read.
	 *
	 * @param string $value  Secret in clear text.
	 * @param string $stored Stored form so far.
	 */
	public static function seal( string $value, string $stored = '' ): string {
		if ( '' !== $stored && Vault::reveal( $stored ) === $value && ( self::is_sealed( $stored ) || ! function_exists( 'openssl_encrypt' ) ) ) {
			return $stored;
		}
		$sealed = Vault::protect( $value );
		return self::is_sealed( $sealed ) ? $sealed : '';
	}

	/**
	 * Whether a stored value is encrypted.
	 *
	 * @param string $stored Stored value.
	 */
	public static function is_sealed( string $stored ): bool {
		return str_starts_with( $stored, Vault::PREFIX );
	}

	/**
	 * Replaces every secret in a text by "***".
	 *
	 * @param string          $text Message.
	 * @param Connection|null $c    Connection whose settings hold secrets.
	 */
	public static function mask( string $text, ?Connection $c = null ): string {
		if ( $c ) {
			$secret_keys = array();
			$driver      = Repository::drivers()[ $c->driver ] ?? null;
			if ( $driver ) {
				foreach ( $driver::fields() as $key => $field ) {
					if ( 'password' === ( $field[1] ?? '' ) ) {
						$secret_keys[] = $key;
					}
				}
			}
			foreach ( $c->settings as $key => $value ) {
				if ( strlen( $value ) >= 4 && ( in_array( $key, $secret_keys, true ) || preg_match( '/key|token|secret|password/i', (string) $key ) ) ) {
					$text = str_replace( $value, '***', $text );
				}
			}
		}
		if ( $c ) { // Tokens of the connectors assigned to this connection.
			foreach ( \Autonewshost\Newsdesk\Connectors\Repository::assigned( $c ) as $connector ) {
				$text = $connector->mask( $text );
			}
		}
		$text = (string) preg_replace( '/\bBearer\s+[A-Za-z0-9._~+\/=-]{8,}/i', 'Bearer ***', $text );
		$text = (string) preg_replace( '/\b(Key|Basic)\s+(?=[A-Za-z0-9._~+\/=-]*\d)[A-Za-z0-9._~+\/=-]{8,}/', '$1 ***', $text ); // Only tokens with a digit: "Key rejected" stays readable.
		$text = (string) preg_replace( '/\b(?:sk|pk|rk)-[A-Za-z0-9_-]{8,}/', '***', $text );
		$text = (string) preg_replace( '/\b(api_?key|token|key)=[^&\s"\']+/i', '$1=***', $text );
		return $text;
	}
}
