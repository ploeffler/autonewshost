<?php
/**
 * Import of the configuration of the former Python version.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Show;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a decoded `config.json` into show template data. Writes nothing.
 */
final class Importer {

	/**
	 * Settings of a show that have no field in a template.
	 */
	private const NOT_IMPORTED = array( 'feeds', 'host_id', 'co_host_id', 'studio_id', 'presenter_settings', 'presenter', 'studio', 'background', 'station_logo', 'schedule', 'automation', 'hosts', 'studios' );

	/**
	 * One template per entry of `shows`, or one show "main" when there is no such list.
	 * Fields of a show win over the common fields.
	 *
	 * @param array<string,mixed> $config      Decoded configuration.
	 * @param int                 $newsroom_id Newsroom the shows belong to.
	 * @return array{shows:array<string,array<string,mixed>>,notes:string[]} Templates by
	 *         old show id, ready for Template::save(); notes list what was not taken over.
	 */
	public static function from_config( array $config, int $newsroom_id ): array {
		$entries = isset( $config['shows'] ) && is_array( $config['shows'] ) ? $config['shows'] : array( array( 'id' => 'main' ) );
		unset( $config['shows'] );
		$shows = array();
		$notes = array();
		foreach ( $entries as $index => $entry ) {
			$id = is_array( $entry ) ? sanitize_key( (string) ( $entry['id'] ?? '' ) ) : '';
			if ( '' === $id || isset( $shows[ $id ] ) ) {
				/* translators: %d: position in the list. */
				$notes[] = sprintf( __( 'Show number %d has no unique id and was skipped.', 'autonewshost' ), (int) $index + 1 );
				continue;
			}
			$shows[ $id ] = self::show( $id, self::merge( $config, $entry ), $newsroom_id, $notes );
			foreach ( self::NOT_IMPORTED as $key ) {
				if ( array_key_exists( $key, $entry ) || array_key_exists( $key, $config ) ) {
					/* translators: 1: show id, 2: name of a setting. */
					$notes[] = sprintf( __( '%1$s: "%2$s" was not imported.', 'autonewshost' ), $id, $key );
				}
			}
		}
		return array(
			'shows' => $shows,
			'notes' => $notes,
		);
	}

	/**
	 * Template data of one show.
	 *
	 * @param string              $id          Old show id.
	 * @param array<string,mixed> $config      Common fields with the show's own on top.
	 * @param int                 $newsroom_id Newsroom.
	 * @param string[]            $notes       Notes, extended.
	 * @return array<string,mixed>
	 */
	private static function show( string $id, array $config, int $newsroom_id, array &$notes ): array {
		$formats = Formats::load();
		$length  = max( 0, (int) ( $config['target_duration_seconds'] ?? 0 ) );
		$format  = $length && $length <= $formats['short']['duration']['max'] ? 'short' : 'main';
		if ( $length ) {
			$clamped = min( $formats[ $format ]['duration']['max'], max( $formats[ $format ]['duration']['min'], $length ) );
			if ( $clamped !== $length ) {
				/* translators: 1: show id, 2: old length, 3: new length in seconds. */
				$notes[] = sprintf( __( '%1$s: length changed from %2$d to %3$d seconds.', 'autonewshost' ), $id, $length, $clamped );
				$length  = $clamped;
			}
		}
		$policy   = is_array( $config['source_policy'] ?? null ) ? $config['source_policy'] : array();
		$sections = array_map(
			static fn( $slug ): array => array(
				'section' => $slug,
				'weight'  => 1,
			),
			array_values( (array) ( $config['category_filter'] ?? array() ) )
		);
		if ( ! empty( $policy['weights'] ) ) {
			/* translators: %s: show id. */
			$notes[] = sprintf( __( '%s: source weights were not imported.', 'autonewshost' ), $id );
		}
		return Template::sanitize(
			array(
				'title'           => $config['title'] ?? $id,
				'newsroom_id'     => $newsroom_id,
				'format'          => $format,
				'length'          => $length,
				'max_items'       => $config['max_items'] ?? 0,
				'sections'        => $sections,
				'blocked_sources' => $policy['blocked_domains'] ?? array(),
				'blocked_terms'   => $policy['excluded_keywords'] ?? array(),
				'language'        => $config['language'] ?? '',
				'channels'        => empty( $config['telegram']['enabled'] ) ? array( 'website' ) : array( 'website', 'telegram' ),
			)
		);
	}

	/**
	 * Merges objects key by key; lists and scalars are replaced.
	 *
	 * @param array<mixed> $base     Common fields.
	 * @param array<mixed> $override Own fields.
	 * @return array<mixed>
	 */
	private static function merge( array $base, array $override ): array {
		foreach ( $override as $key => $value ) {
			$old          = $base[ $key ] ?? null;
			$base[ $key ] = is_array( $value ) && is_array( $old ) && ! array_is_list( $value ) && ! array_is_list( $old )
				? self::merge( $old, $value )
				: $value;
		}
		return $base;
	}
}
