<?php
/**
 * The places an imported picture can go to.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Import;

use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * A caller says which group of places it fills: the scenes of a studio or the views of a person.
 * The keys are the fixed file names an import is matched by.
 */
final class Targets {

	public const STUDIO = 'studio';
	public const PERSON = 'person';

	/**
	 * Group => the right it needs and the keys of its places.
	 */
	private const GROUPS = array(
		self::STUDIO => array(
			'capability' => Capabilities::MANAGE_STUDIO,
			'targets'    => array( 'total', 'desk', 'screen', 'pair', 'talk', 'round', 'close', 'breaking' ),
		),
		self::PERSON => array(
			'capability' => Capabilities::MANAGE_STAFF,
			'targets'    => array( 'front', 'side', 'full' ),
		),
	);

	/**
	 * Whether such a group exists.
	 *
	 * @param string $group Group.
	 */
	public static function exists( string $group ): bool {
		return isset( self::GROUPS[ $group ] );
	}

	/**
	 * The right an import into that group needs; empty for an unknown group.
	 *
	 * @param string $group Group.
	 */
	public static function capability( string $group ): string {
		return self::GROUPS[ $group ]['capability'] ?? '';
	}

	/**
	 * The keys of the places of a group.
	 *
	 * @param string $group Group.
	 * @return string[]
	 */
	public static function keys( string $group ): array {
		return self::GROUPS[ $group ]['targets'] ?? array();
	}

	/**
	 * The places of a group, key => translated text; empty for an unknown group.
	 *
	 * @param string $group Group.
	 * @return array<string,string>
	 */
	public static function of( string $group ): array {
		$texts = array();
		foreach ( self::keys( $group ) as $target ) {
			$texts[ $target ] = self::describe( $group, $target );
		}
		return $texts;
	}

	/**
	 * The translated text of a place; empty when the group has no such place. Every text stands
	 * here as its own call, so that the translation files find them.
	 *
	 * @param string $group  Group.
	 * @param string $target Place.
	 */
	public static function describe( string $group, string $target ): string {
		if ( ! in_array( $target, self::keys( $group ), true ) ) {
			return '';
		}
		switch ( $target ) {
			case 'total':
				return __( 'Wide view', 'autonewshost' );
			case 'desk':
				return __( 'Desk', 'autonewshost' );
			case 'screen':
				return __( 'Desk with screen', 'autonewshost' );
			case 'pair':
				return __( 'Desk for two', 'autonewshost' );
			case 'talk':
				return __( 'Conversation', 'autonewshost' );
			case 'round':
				return __( 'Discussion round', 'autonewshost' );
			case 'close':
				return __( 'Close view', 'autonewshost' );
			case 'breaking':
				return __( 'Breaking news', 'autonewshost' );
			case 'front':
				return __( 'Face, looking into the camera.', 'autonewshost' );
			case 'side':
				return __( 'Half profile, looking to the side.', 'autonewshost' );
			case 'full':
				return __( 'Whole person, standing.', 'autonewshost' );
			default:
				return '';
		}
	}

	/**
	 * Every group with translated texts, for the interface.
	 *
	 * @return array<string,array{targets:array<string,string>,capability:string}>
	 */
	public static function catalogue(): array {
		$all = array();
		foreach ( array_keys( self::GROUPS ) as $group ) {
			$all[ $group ] = array(
				'targets'    => self::of( $group ),
				'capability' => self::capability( $group ),
			);
		}
		return $all;
	}
}
