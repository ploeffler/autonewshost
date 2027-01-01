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
	 * Group => the right it needs and its places with the text the interface shows.
	 */
	private const GROUPS = array(
		self::STUDIO => array(
			'capability' => Capabilities::MANAGE_STUDIO,
			'targets'    => array(
				'total'    => 'Wide view',
				'desk'     => 'Desk',
				'screen'   => 'Desk with screen',
				'pair'     => 'Desk for two',
				'talk'     => 'Conversation',
				'round'    => 'Discussion round',
				'close'    => 'Close view',
				'breaking' => 'Breaking news',
			),
		),
		self::PERSON => array(
			'capability' => Capabilities::MANAGE_STAFF,
			'targets'    => array(
				'front' => 'Face, looking into the camera.',
				'side'  => 'Half profile, looking to the side.',
				'full'  => 'Whole person, standing.',
			),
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
	 * The places of a group, key => text; empty for an unknown group.
	 *
	 * @param string $group Group.
	 * @return array<string,string>
	 */
	public static function of( string $group ): array {
		return self::GROUPS[ $group ]['targets'] ?? array();
	}

	/**
	 * The keys of the places of a group.
	 *
	 * @param string $group Group.
	 * @return string[]
	 */
	public static function keys( string $group ): array {
		return array_keys( self::of( $group ) );
	}

	/**
	 * The translated text of a place; empty when the group has no such place.
	 *
	 * @param string $group  Group.
	 * @param string $target Place.
	 */
	public static function describe( string $group, string $target ): string {
		$text = self::of( $group )[ $target ] ?? '';
		return '' === $text ? '' : __( $text, 'autonewshost' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- fixed texts of this class.
	}

	/**
	 * Every group with translated texts, for the interface.
	 *
	 * @return array<string,array{targets:array<string,string>,capability:string}>
	 */
	public static function catalogue(): array {
		$all = array();
		foreach ( array_keys( self::GROUPS ) as $group ) {
			$texts = array();
			foreach ( array_keys( self::of( $group ) ) as $target ) {
				$texts[ $target ] = self::describe( $group, $target );
			}
			$all[ $group ] = array(
				'targets'    => $texts,
				'capability' => self::capability( $group ),
			);
		}
		return $all;
	}
}
