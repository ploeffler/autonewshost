<?php
/**
 * Where the material of an episode comes from.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Selection;

use Autonewshost\Show\Formats;

defined( 'ABSPATH' ) || exit;

/**
 * The sources a show format can name in its field `source`. Without one a show tells stories of
 * the newsdesk; a show type without news brings its own source, such as the saying of the day.
 *
 * A source adds itself with the filter `anh_show_sources`, an array id => array(
 * 'section' => the block it fills in a script, 'label' => its name for people,
 * 'material' => callable( array $show, array $format ): Script\Segment[]|\WP_Error ).
 */
final class Sources {

	/**
	 * The newsdesk: stories selected from the events of the newsroom.
	 */
	public const STORIES = 'stories';

	private const PATTERN = '/^[a-z][a-z0-9_-]{0,31}$/';

	/**
	 * All sources by id, with the newsdesk first. Unknown entries of the filter are left out.
	 *
	 * @return array<string,array{section:string,label:string,material:callable|null}>
	 */
	public static function all(): array {
		$sources = array(
			self::STORIES => array(
				'section'  => 'stories',
				'label'    => __( 'Stories of the newsdesk', 'autonewshost' ),
				'material' => null,
			),
		);
		$added   = apply_filters( 'anh_show_sources', array() );
		foreach ( is_array( $added ) ? $added : array() as $id => $source ) {
			$id = is_string( $id ) ? $id : '';
			if ( ! preg_match( self::PATTERN, $id ) || isset( $sources[ $id ] ) || ! is_array( $source ) ) {
				continue;
			}
			$section = is_string( $source['section'] ?? null ) ? $source['section'] : '';
			// A source brings a block of its own, never one of the fixed blocks of a script.
			if ( ! preg_match( self::PATTERN, $section ) || in_array( $section, Formats::SEGMENT_TYPES, true ) || ! is_callable( $source['material'] ?? null ) ) {
				continue;
			}
			$label          = is_string( $source['label'] ?? null ) && '' !== trim( $source['label'] ) ? $source['label'] : $id;
			$sources[ $id ] = array(
				'section'  => $section,
				'label'    => $label,
				'material' => $source['material'],
			);
		}
		return $sources;
	}

	/**
	 * One source, null if there is none of that id.
	 *
	 * @param string $id Id a format names.
	 * @return array{section:string,label:string,material:callable|null}|null
	 */
	public static function get( string $id ): ?array {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * Ids of all sources, the newsdesk first.
	 *
	 * @return string[]
	 */
	public static function ids(): array {
		return array_keys( self::all() );
	}

	/**
	 * The blocks the sources bring, for the segment list of a format.
	 *
	 * @return string[]
	 */
	public static function sections(): array {
		$sections = array();
		foreach ( self::all() as $id => $source ) {
			if ( self::STORIES !== $id ) {
				$sections[] = $source['section'];
			}
		}
		return array_values( array_unique( $sections ) );
	}

	/**
	 * Whether a source brings its own material instead of stories of the newsdesk.
	 *
	 * @param string $id Id a format names.
	 */
	public static function outside( string $id ): bool {
		return self::STORIES !== $id;
	}
}
