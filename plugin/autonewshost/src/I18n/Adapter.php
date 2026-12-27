<?php
/**
 * What the episodes need from a multilingual plugin.
 *
 * @package Autonewshost
 */

namespace Autonewshost\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Implemented for Polylang and WPML.
 */
interface Adapter {

	/**
	 * Languages of the site: slug => locale.
	 *
	 * @return array<string,string>
	 */
	public function languages(): array;

	/**
	 * Puts a post into a language and joins it to its other language versions.
	 *
	 * @param int               $post_id  Post.
	 * @param string            $slug     One of languages().
	 * @param array<string,int> $siblings Other versions: slug => post id.
	 */
	public function assign( int $post_id, string $slug, array $siblings ): void;
}
