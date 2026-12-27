<?php
/**
 * WPML.
 *
 * @package Autonewshost
 */

namespace Autonewshost\I18n;

use Autonewshost\Episode\PostType;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the hooks are those of WPML.

/**
 * Written after the documented hooks of WPML. Not tested against a live WPML.
 */
final class Wpml implements Adapter {

	private const TYPE = 'post_' . PostType::NAME;

	/**
	 * Whether WPML is active.
	 */
	public static function available(): bool {
		return defined( 'ICL_SITEPRESS_VERSION' ) && has_filter( 'wpml_active_languages' );
	}

	public function languages(): array {
		$found = array();
		foreach ( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) as $code => $language ) {
			$found[ (string) $code ] = (string) ( ( (array) $language )['default_locale'] ?? '' );
		}
		return $found;
	}

	public function assign( int $post_id, string $slug, array $siblings ): void {
		$trid   = false;
		$source = null;
		foreach ( $siblings as $sibling_slug => $sibling_id ) {
			$found = apply_filters( 'wpml_element_trid', null, (int) $sibling_id, self::TYPE );
			if ( $found ) {
				$trid   = (int) $found;
				$source = (string) $sibling_slug;
				break;
			}
		}
		do_action(
			'wpml_set_element_language_details',
			array(
				'element_id'           => $post_id,
				'element_type'         => self::TYPE,
				'trid'                 => $trid,
				'language_code'        => $slug,
				'source_language_code' => $source,
			)
		);
	}
}
