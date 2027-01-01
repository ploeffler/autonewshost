<?php
/**
 * Which place a file name asks for.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Import;

defined( 'ABSPATH' ) || exit;

/**
 * An import is matched by the fixed names of the places, not by a path: "desk.png", "desk-2.jpg"
 * and "12-desk-landscape.webp" all ask for the desk. Everything else asks for nothing and stays
 * unassigned until a person chooses.
 */
final class Names {

	/**
	 * The place a file name asks for; empty when it asks for none of the given places.
	 *
	 * @param string   $name    File name, with or without a folder.
	 * @param string[] $targets Names of the places.
	 */
	public static function target( string $name, array $targets ): string {
		$targets = array_values( array_filter( array_map( 'strtolower', $targets ), static fn( string $key ): bool => '' !== $key ) );
		if ( ! $targets ) {
			return '';
		}
		$base = strtolower( pathinfo( self::base( $name ), PATHINFO_FILENAME ) );
		if ( in_array( $base, $targets, true ) ) {
			return $base;
		}
		foreach ( preg_split( '/[^a-z0-9]+/', $base ) ?: array() as $part ) {
			if ( '' !== $part && in_array( $part, $targets, true ) ) {
				return $part;
			}
		}
		return '';
	}

	/**
	 * The name without any folder, with the endings Windows and macOS add removed.
	 *
	 * @param string $name File name.
	 */
	public static function base( string $name ): string {
		$name = trim( str_replace( '\\', '/', $name ) );
		$at   = strrpos( $name, '/' );
		return false === $at ? $name : trim( substr( $name, $at + 1 ) );
	}
}
