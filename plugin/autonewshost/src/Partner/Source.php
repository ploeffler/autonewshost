<?php
/**
 * The source "partner" for shows that live from a partner newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Partner;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the source a show format names when it tells what a partner delivered. Like every source of
 * its own it brings a block of its own, here the block "partner".
 */
final class Source {

	/**
	 * Hooks the source.
	 */
	public static function register(): void {
		add_filter( 'anh_show_sources', array( self::class, 'sources' ) );
	}

	/**
	 * Adds the source to the sources of the show formats.
	 *
	 * @param mixed $sources Sources by id.
	 * @return array<string,mixed>
	 */
	public static function sources( $sources ): array {
		$sources = (array) $sources;

		$sources[ Logic::SOURCE ] = array(
			'section'  => Logic::SOURCE,
			'label'    => __( 'Partner newsroom', 'autonewshost' ),
			'material' => new Material(),
		);

		return $sources;
	}
}
