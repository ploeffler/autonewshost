<?php
/**
 * Wires the common picture import into the workspace.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Import;

defined( 'ABSPATH' ) || exit;

/**
 * The import is a part of the workspace: `assets/redaktion/bild-import.js` offers
 * `window.anhBildImport.Import` to every area that needs it, and the routes live under
 * `autonewshost/v1/bilder/import`. The areas say which places they fill, see Targets.
 */
final class Module {

	/**
	 * Name of the script among the parts of the workspace, see Redaktion\Page.
	 */
	public const PART = 'bild-import';

	/**
	 * Hooks the routes and the part of the workspace.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( Api::class, 'register_routes' ) );
		add_filter( 'anh_redaktion_parts', array( self::class, 'add_part' ) );
	}

	/**
	 * Loads the part with the other parts, before the areas that use it.
	 *
	 * @param mixed $parts Names of the parts.
	 * @return string[]
	 */
	public static function add_part( $parts ): array {
		$parts = is_array( $parts ) ? array_values( array_filter( $parts, 'is_string' ) ) : array();
		if ( in_array( self::PART, $parts, true ) ) {
			return $parts;
		}
		$parts[] = self::PART;
		return $parts;
	}
}
