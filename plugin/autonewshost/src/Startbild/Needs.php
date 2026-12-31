<?php
/**
 * Which start pictures a show needs.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Startbild;

use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Script\Segment;
use Autonewshost\Show\Breaking;
use Autonewshost\Show\Formats;
use Autonewshost\Show\Scenes;
use Autonewshost\Show\Together;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;

defined( 'ABSPATH' ) || exit;

/**
 * One picture for each person in each scene they can speak in. Who can be on air follows from
 * Staff\Rotation and the scenes from Show\Scenes, by the same rules as in production.
 */
final class Needs {

	/**
	 * Types and roles of blocks that only the first presenter speaks, see Script\Writer and
	 * Script\Discussion.
	 */
	private const FIRST = array( 'intro', 'alert', 'headlines', 'recap', 'outro', 'question', 'facts', 'round', 'summary' );

	/**
	 * Roles that only the others speak.
	 */
	private const OTHERS = array( 'answer', 'position' );

	/**
	 * Name of a picture inside its show.
	 *
	 * @param int    $person Staff id.
	 * @param string $scene  Scene.
	 * @param string $format One of Settings::FORMATS.
	 */
	public static function key( int $person, string $scene, string $format ): string {
		return $person . '-' . $scene . '-' . $format;
	}

	/**
	 * Parts of a name.
	 *
	 * @param string $key Result of key().
	 * @return array{person:int,scene:string,format:string}
	 */
	public static function parts( string $key ): array {
		$parts = explode( '-', $key ) + array( '', '', '' );
		return array(
			'person' => (int) $parts[0],
			'scene'  => $parts[1],
			'format' => $parts[2],
		);
	}

	/**
	 * Everything a show needs in the formats it uses: what its format asks for and what
	 * episodes wait for, such as somebody who stepped in.
	 *
	 * @param array<string,mixed> $show Result of Show\Template::get().
	 * @return string[] Names as from key(), person by person.
	 */
	public static function of( array $show ): array {
		$settings = Settings::get( (int) $show['id'] );
		$formats  = array_filter( Settings::FORMATS, static fn( string $format ): bool => $settings[ $format ] );
		$found    = array();
		foreach ( self::people( $show ) as $person => $scenes ) {
			foreach ( $scenes as $scene ) {
				foreach ( $formats as $format ) {
					$found[] = self::key( $person, $scene, $format );
				}
			}
		}
		if ( $settings['on'] && $settings[ Settings::LANDSCAPE ] ) {
			array_push( $found, ...array_merge( ...array_values( Production::waiting( (int) $show['id'] ) ) ) );
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * Everybody who can be on air, with the scenes they can speak in.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array<int,string[]> Scenes by staff id.
	 */
	public static function people( array $show ): array {
		$format = Formats::load()[ $show['format'] ?? '' ] ?? null;
		if ( ! $format ) {
			return array();
		}
		$days = array();
		foreach ( Repository::staff( (int) $show['newsroom_id'], Roles::PRESENTER ) as $member ) {
			$days[ $member->id ] = Presenters::weekdays( $member->id );
		}
		$choice = Presenters::of_show( (int) $show['id'] );
		$range  = Formats::presenters( $format );
		$count  = min( max( $choice['count'], $range['min'] ), $range['max'] );
		$first  = array();
		$others = array();
		foreach ( range( 1, 7 ) as $day ) {
			foreach ( Rotation::ROTATE === $choice['mode'] ? array( 0, ...array_keys( $days ) ) : array( 0 ) as $last ) {
				$picked = Rotation::pick_several( $days, $choice['ids'], $choice['mode'], $day, $last, $count, $range['min'] );
				foreach ( $picked as $place => $id ) {
					if ( 0 === $place ) {
						$first[ $id ] = true;
					} else {
						$others[ $id ] = true;
					}
				}
			}
		}
		if ( Breaking::applies( $show ) ) {
			// The deputy can take over on any day.
			$first += array_fill_keys( $choice['ids'], true );
		}
		$scenes = self::scenes( $format, $count > 1 && $others, Together::applies( $show, $format, $count ) );
		$people = array();
		foreach ( array_keys( $days ) as $id ) {
			$seen = array_merge( isset( $first[ $id ] ) ? $scenes['first'] : array(), isset( $others[ $id ] ) ? $scenes['others'] : array() );
			if ( $seen ) {
				$people[ $id ] = array_values( array_unique( $seen ) );
			}
		}
		return $people;
	}

	/**
	 * Scenes in which somebody speaks in a format.
	 *
	 * @param array<string,mixed> $format  Format from Formats::load().
	 * @param bool                $several Whether several people speak.
	 * @param bool                $shared  Whether two share greeting and sign-off.
	 * @return array{first:string[],others:string[]} For the first presenter and for the others.
	 */
	private static function scenes( array $format, bool $several, bool $shared ): array {
		$roles  = Formats::roles( $format );
		$found  = array(
			'first'  => array(),
			'others' => array(),
		);
		$blocks = array();
		foreach ( $format['segments'] as $segment ) {
			if ( 'stories' !== $segment['type'] ) {
				$blocks[] = new Segment( $segment['type'], '' );
			}
			foreach ( 'stories' === $segment['type'] ? ( $segment['roles'] ?? array( '' ) ) : array() as $role ) {
				$blocks[] = new Segment( 'story', '', 0, Segment::ORIGIN_TEMPLATE, 0, $role );
			}
		}
		foreach ( $blocks as $block ) {
			$what = '' === $block->role ? $block->type : $block->role;
			foreach ( array( true, false ) as $picture ) {
				$scene = Scenes::of( $block, 'breaking' === $format['kind'], (bool) array_intersect( array( 'question', 'answer', 'position' ), $roles ), $several, $picture, in_array( 'position', $roles, true ) );
				if ( ! in_array( $what, self::OTHERS, true ) ) {
					$found['first'][] = $scene;
				}
				if ( ! in_array( $what, self::FIRST, true ) || ( $shared && ( 'intro' === $what || 'outro' === $what ) ) ) {
					$found['others'][] = $scene;
				}
			}
		}
		return $found;
	}
}
