<?php
/**
 * The show type "saying of the day".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

use Autonewshost\Approval\Episode;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks the show type: its collection, its source, its rules and its part of the workspace. Nothing
 * here changes what the other show types say or check.
 */
final class Module {

	/**
	 * Key of the area of this show type in the workspace.
	 */
	public const AREA = 'spruch';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		PostType::register();
		add_filter( 'anh_show_sources', array( self::class, 'sources' ) );
		add_filter( 'anh_approval_checks', array( self::class, 'checks' ), 10, 3 );
		add_filter( 'anh_redaktion_parts', array( self::class, 'parts' ) );
		add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
		add_action( 'rest_api_init', array( Api::class, 'register_routes' ) );
	}

	/**
	 * Adds the source of this show type to the sources of the show formats.
	 *
	 * @param array<string,mixed> $sources Sources by id.
	 * @return array<string,mixed>
	 */
	public static function sources( array $sources ): array {
		$sources['saying'] = array(
			'section'  => 'saying',
			'label'    => __( 'Saying of the day', 'autonewshost' ),
			'material' => new Material(),
		);
		return $sources;
	}

	/**
	 * Adds the rules of this show type.
	 *
	 * @param array<int,mixed>    $checks  Rules.
	 * @param Episode             $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 * @param string              $source  Id of the source of the material.
	 * @return array<int,mixed>
	 */
	public static function checks( array $checks, Episode $episode, array $show, string $source = '' ): array {
		foreach ( Checks::of( $episode, $show, $source ) as $check ) {
			$checks[] = $check;
		}
		return $checks;
	}

	/**
	 * Adds the settings of this show type to the workspace, as a part of its own.
	 *
	 * @param array<int,string> $parts Names of the parts.
	 * @return array<int,string>
	 */
	public static function parts( array $parts ): array {
		$parts[] = 'spruch';
		return $parts;
	}

	/**
	 * Adds the area of this show type: its settings, its collection and the import.
	 *
	 * @param mixed $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		$areas = (array) $areas;
	
		$areas[ self::AREA ] = array(
			'title'      => __( 'Sayings of the day', 'autonewshost' ),
			'capability' => Capabilities::VIEW,
			'nav'        => true,
		);
	
		return $areas;
	}
}
