<?php
/**
 * Choosing the place of each imported picture.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Import;

use Autonewshost\Admin\NewsroomGuard;

defined( 'ABSPATH' ) || exit;

/**
 * The browser sends what a person chose: the place of each picture, and, where it differs, the
 * source and the rights of use of that picture. A place that another picture of the same import
 * takes is refused, so that no picture disappears without a word.
 */
final class Assign {

	/**
	 * Applies the choices to an import.
	 *
	 * @param array<string,mixed> $index Data of the import.
	 * @param array<string,mixed> $input Body of the request: `files` by key, and `source`, `rights` for all.
	 * @return array<string,mixed>|\WP_Error The changed import.
	 */
	public static function apply( array $index, array $input ) {
		$group = (string) ( $index['group'] ?? '' );
		foreach ( array( 'source', 'rights' ) as $field ) {
			if ( isset( $input[ $field ] ) ) {
				$index[ $field ] = NewsroomGuard::text( $input[ $field ] );
			}
		}
		$changes = is_array( $input['files'] ?? null ) ? $input['files'] : array();
		$used    = array();
		$items   = array();
		foreach ( (array) ( $index['items'] ?? array() ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$key    = (string) ( $item['key'] ?? '' );
			$change = is_array( $changes[ $key ] ?? null ) ? $changes[ $key ] : array();
			if ( isset( $change['target'] ) ) {
				$item['target'] = NewsroomGuard::text( $change['target'] );
			}
			$item['target'] = (string) $item['target'];
			if ( '' !== $item['target'] && ! in_array( $item['target'], Targets::keys( $group ), true ) ) {
				/* translators: %s: name of the place. */
				return NewsroomGuard::invalid( array( sprintf( __( 'The place "%s" does not exist.', 'autonewshost' ), $item['target'] ) ) );
			}
			if ( '' !== $item['target'] && isset( $used[ $item['target'] ] ) ) {
				/* translators: %s: name of the place. */
				return NewsroomGuard::invalid( array( sprintf( __( 'Two pictures ask for the place "%s". Choose another place for one of them.', 'autonewshost' ), $item['target'] ) ) );
			}
			if ( '' !== $item['target'] ) {
				$used[ $item['target'] ] = true;
			}
			foreach ( array( 'source', 'rights' ) as $field ) {
				if ( isset( $change[ $field ] ) ) {
					$item[ $field ] = NewsroomGuard::text( $change[ $field ] );
				}
				$item[ $field ] = (string) ( $item[ $field ] ?? '' );
			}
			$item['note'] = '';
			$items[]      = $item;
		}
		$index['items'] = $items;
		return $index;
	}

	/**
	 * The source of a picture: its own, else the one of the whole import.
	 *
	 * @param array<string,mixed> $index Data of the import.
	 * @param array<string,mixed> $item  Picture.
	 */
	public static function source( array $index, array $item ): string {
		return (string) ( $item['source'] ?? '' ) !== '' ? (string) $item['source'] : (string) ( $index['source'] ?? '' );
	}

	/**
	 * The rights of use of a picture: its own, else the ones of the whole import.
	 *
	 * @param array<string,mixed> $index Data of the import.
	 * @param array<string,mixed> $item  Picture.
	 */
	public static function rights( array $index, array $item ): string {
		return (string) ( $item['rights'] ?? '' ) !== '' ? (string) $item['rights'] : (string) ( $index['rights'] ?? '' );
	}
}
