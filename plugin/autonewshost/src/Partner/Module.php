<?php
/**
 * The partner newsroom: partners of a newsroom, their sources and the inbox.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Partner;

use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks the partner newsrooms: the post type, the logic of the specialist editors, the source of a
 * show, the part of the workspace and the table of the inbox. The routes are registered with the
 * other controllers in Rest\Module (issue #635).
 */
final class Module {

	/**
	 * Key of the area of this part in the workspace.
	 */
	public const AREA = 'partner';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'init', array( Repository::class, 'register' ), 5 );
		Logic::register();
		Source::register();
		add_action( 'init', array( Inbox::class, 'install' ), 5 );
		add_filter( 'anh_redaktion_parts', array( self::class, 'parts' ) );
		add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
	}

	/**
	 * Adds the script of this part to the workspace.
	 *
	 * @param mixed $parts Names of the parts.
	 * @return array<int,string>
	 */
	public static function parts( $parts ): array {
		$parts   = (array) $parts;
		$parts[] = self::AREA;
		return array_values( array_unique( $parts ) );
	}

	/**
	 * Adds the area of this part: the partners of the newsroom and what they delivered.
	 *
	 * @param mixed $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		$areas = (array) $areas;

		$areas[ self::AREA ] = array(
			'title'      => __( 'Partner newsrooms', 'autonewshost' ),
			'capability' => Capabilities::VIEW,
			'nav'        => true,
		);

		return $areas;
	}
}
