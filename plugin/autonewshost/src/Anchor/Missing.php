<?php
/**
 * What a presenter still needs.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Figure;
use Autonewshost\Staff\Presenters;

defined( 'ABSPATH' ) || exit;

/**
 * The short list "what is still missing" of a person, each point with the place where it is
 * added. Only what the ways of this site really need counts as needed; more views of a person
 * are at most recommended, because most video models take one picture.
 */
final class Missing {

	public const PICTURE    = 'picture';
	public const VIEWS      = 'views';
	public const APPEARANCE = 'appearance';
	public const VOICE      = 'voice';
	public const SERVICE    = 'service';
	public const SHOW       = 'show';

	/**
	 * The points of the list, in the order they are shown.
	 */
	public const KEYS = array( self::PICTURE, self::VIEWS, self::APPEARANCE, self::VOICE, self::SERVICE, self::SHOW );

	/**
	 * What a person still needs, with the way to add it. Empty for somebody who is no presenter.
	 *
	 * @param int $member Staff id.
	 * @return array<int,array{key:string,label:string,needed:bool,parts:string[]}>
	 */
	public static function of( int $member ): array {
		$person = $member > 0 ? Repository::member( $member ) : null;
		if ( ! $person || Roles::PRESENTER !== $person->role ) {
			return array();
		}
		$config = Config::all();
		$figure = Figure::of( $member );
		return self::list(
			array(
				self::PICTURE    => (bool) array_filter( (array) $person->images, 'wp_attachment_is_image' ),
				self::VIEWS      => isset( $figure[ Figure::SIDE ] ) || isset( $figure[ Figure::FULL ] ),
				self::APPEARANCE => '' !== Presenters::appearance( $member ),
				self::VOICE      => '' !== (string) $person->voice,
				self::SERVICE    => '' !== (string) ( $config['voices'][ $member ] ?? '' ),
				self::SHOW       => self::on_air( $person ),
			),
			(bool) $config['enabled'],
			$member
		);
	}

	/**
	 * The list from what a person has already. Everything that is there is left out.
	 *
	 * @param array<string,bool> $have    Point => whether it is there.
	 * @param bool               $service Whether the avatar service is set up; only then is its voice needed.
	 * @param int                $member  Staff id, for the link to the person.
	 * @return array<int,array{key:string,label:string,needed:bool,parts:string[]}>
	 */
	public static function list( array $have, bool $service, int $member = 0 ): array {
		$found = array();
		foreach ( self::KEYS as $key ) {
			if ( ! empty( $have[ $key ] ) ) {
				continue;
			}
			$found[] = array(
				'key'    => $key,
				'label'  => self::label( $key ),
				'needed' => self::needed( $key, $service ),
				'parts'  => self::parts( $key, $member ),
			);
		}
		return $found;
	}

	/**
	 * Whether a point is needed, or only recommended. More views are recommended, and the voice of
	 * the avatar service only counts when that service is set up.
	 *
	 * @param string $key     One of KEYS.
	 * @param bool   $service Whether the avatar service is set up.
	 */
	public static function needed( string $key, bool $service ): bool {
		if ( self::VIEWS === $key ) {
			return false;
		}
		return self::SERVICE === $key ? $service : true;
	}

	/**
	 * The text of a point. Every text stands here as its own call, so that the translation files find it.
	 *
	 * @param string $key One of KEYS.
	 */
	public static function label( string $key ): string {
		switch ( $key ) {
			case self::PICTURE:
				return __( 'A picture from the front', 'autonewshost' );
			case self::VIEWS:
				return __( 'More views: half profile and whole figure', 'autonewshost' );
			case self::APPEARANCE:
				return __( 'Description of the looks for videos', 'autonewshost' );
			case self::VOICE:
				return __( 'Voice of this server', 'autonewshost' );
			case self::SERVICE:
				return __( 'Voice of the avatar service', 'autonewshost' );
			case self::SHOW:
				return __( 'A show the person appears in', 'autonewshost' );
			default:
				return '';
		}
	}

	/**
	 * Where a point is added: the steps of the workspace.
	 *
	 * @param string $key    One of KEYS.
	 * @param int    $member Staff id, for the person's own page.
	 * @return string[] For link() of the workspace.
	 */
	public static function parts( string $key, int $member = 0 ): array {
		switch ( $key ) {
			case self::PICTURE:
			case self::VIEWS:
				return array( 'anchor' );
			case self::SHOW:
				return array( 'sendungen' );
			default:
				return $member > 0 ? array( 'redaktion', 'team', (string) $member ) : array( 'redaktion', 'team' );
		}
	}

	/**
	 * Whether the person appears in a show: chosen for one, or nobody is chosen and so everybody is.
	 *
	 * @param \Autonewshost\Newsroom\StaffMember $person Presenter.
	 */
	private static function on_air( $person ): bool {
		foreach ( Repository::shows( (int) $person->newsroom_id ) as $show ) {
			$chosen = Presenters::of_show( $show )['ids'];
			if ( ! $chosen || in_array( (int) $person->id, $chosen, true ) ) {
				return true;
			}
		}
		return false;
	}
}
