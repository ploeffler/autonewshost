<?php
/**
 * Polylang.
 *
 * @package Autonewshost
 */

namespace Autonewshost\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Written after the documented functions of Polylang. Not tested against a live Polylang.
 */
final class Polylang implements Adapter {

	/**
	 * Whether Polylang is active.
	 */
	public static function available(): bool {
		return function_exists( 'pll_languages_list' ) && function_exists( 'pll_set_post_language' ) && function_exists( 'pll_save_post_translations' );
	}

	public function languages(): array {
		$slugs   = array_values( (array) pll_languages_list( array( 'fields' => 'slug' ) ) );
		$locales = array_values( (array) pll_languages_list( array( 'fields' => 'locale' ) ) );
		$found   = array();
		foreach ( $slugs as $i => $slug ) {
			$found[ (string) $slug ] = (string) ( $locales[ $i ] ?? '' );
		}
		return $found;
	}

	public function assign( int $post_id, string $slug, array $siblings ): void {
		pll_set_post_language( $post_id, $slug );
		if ( $siblings ) {
			pll_save_post_translations( array( $slug => $post_id ) + $siblings );
		}
	}
}
