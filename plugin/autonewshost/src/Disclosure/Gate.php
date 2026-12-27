<?php
/**
 * Last check before anything is stored or published.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Disclosure;

defined( 'ABSPATH' ) || exit;

/**
 * Every output path calls Gate::assert() with what it is about to send out.
 */
final class Gate {

	// Output field => label entry it has to contain.
	private const FIELDS = array(
		'text'        => 'short',
		'caption'     => 'short',
		'description' => 'description',
		'subtitle'    => 'subtitle',
		'overlay'     => 'overlay',
		'spoken'      => 'spoken',
	);

	/**
	 * Checks that a payload carries its disclosure.
	 *
	 * The payload has the key "disclosure" (the unchanged result of
	 * Label::for()) and at least one output: "text", "caption", "description",
	 * "subtitle", "overlay", "spoken" (strings) or "metadata" (array). Every
	 * output present must contain the matching disclosure. Set "auto_approved"
	 * if no human approved the content.
	 *
	 * @param mixed $payload Content about to be stored or published.
	 * @throws MissingDisclosure If the disclosure is missing or altered.
	 */
	public static function assert( mixed $payload ): void {
		$label = is_array( $payload ) ? ( $payload['disclosure'] ?? null ) : null;
		if ( ! is_array( $label ) || ! self::is_genuine( $label ) ) {
			throw new MissingDisclosure( 'AI disclosure is missing or altered.' );
		}
		if ( ! empty( $payload['auto_approved'] ) && ! $label['auto_approved'] ) {
			throw new MissingDisclosure( 'AI disclosure does not say that the content was approved automatically.' );
		}

		$outputs = 0;
		foreach ( self::FIELDS as $field => $entry ) {
			if ( ! array_key_exists( $field, $payload ) ) {
				continue;
			}
			if ( ! is_string( $payload[ $field ] ) || ! str_contains( self::visible( $payload[ $field ] ), $label[ $entry ] ) ) {
				throw new MissingDisclosure( 'AI disclosure is missing in an output field.' );
			}
			++$outputs;
		}
		if ( array_key_exists( 'metadata', $payload ) ) {
			foreach ( $label['metadata'] as $key => $value ) {
				if ( ! is_array( $payload['metadata'] ) || ( $payload['metadata'][ $key ] ?? null ) !== $value ) {
					throw new MissingDisclosure( 'AI disclosure is missing in the metadata.' );
				}
			}
			++$outputs;
		}
		if ( 0 === $outputs ) {
			throw new MissingDisclosure( 'Nothing to check: the payload has no output field.' );
		}
	}

	/**
	 * Whether the label is exactly what Label::for() produces.
	 *
	 * @param array $label Label found in the payload.
	 */
	private static function is_genuine( array $label ): bool {
		if ( ! is_string( $label['kind'] ?? null ) || ! is_string( $label['language'] ?? null ) ) {
			return false;
		}
		try {
			return Label::for( $label['kind'], $label ) === $label;
		} catch ( \InvalidArgumentException $e ) {
			return false;
		}
	}

	/**
	 * Drops HTML comments, scripts, styles and tags, so hidden markup does not count.
	 *
	 * @param string $value Output text or HTML.
	 */
	private static function visible( string $value ): string {
		$value = (string) preg_replace( '/<!--.*?(-->|$)|<(script|style|template)\b.*?(<\/\2\s*>|$)/is', '', $value );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- wp_strip_all_tags() is filterable.
		return strip_tags( $value );
	}
}
