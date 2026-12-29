<?php
/**
 * Settings of one channel in clear text, for its driver only.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Cannot be serialized, and shows no values when dumped or JSON encoded.
 */
final class Credentials {

	/**
	 * Constructor.
	 *
	 * @param array<string,string> $values  Field => value.
	 * @param string[]             $secrets Fields that are secret.
	 * @param string               $account Id of the connection. Drivers keep what belongs to one account
	 *                                      only, such as a used up quota, under this name.
	 */
	public function __construct( private readonly array $values, private readonly array $secrets = array(), public readonly string $account = '' ) {}

	/**
	 * One value, empty if not set.
	 *
	 * @param string $field Field key.
	 */
	public function get( string $field ): string {
		return (string) ( $this->values[ $field ] ?? '' );
	}

	/**
	 * Removes every secret value from a text, also in URL encoded and base64 form.
	 *
	 * @param string $text Text that may repeat a request.
	 */
	public function scrub( string $text ): string {
		$found = array();
		foreach ( $this->secrets as $field ) {
			$value = $this->get( $field );
			if ( '' !== $value ) {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- finds echoed headers.
				array_push( $found, $value, rawurlencode( $value ), urlencode( $value ), base64_encode( $value ) );
			}
		}
		return $found ? str_replace( $found, '***', $text ) : $text;
	}

	/**
	 * Nothing to see in var_dump().
	 *
	 * @return array<string,string>
	 */
	public function __debugInfo(): array {
		return array_fill_keys( array_keys( $this->values ), '***' );
	}

	/**
	 * Never stored.
	 *
	 * @throws \LogicException Always.
	 */
	public function __serialize(): array {
		throw new \LogicException( 'Credentials cannot be serialized.' );
	}
}
