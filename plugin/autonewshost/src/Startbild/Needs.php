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
use Autonewshost\Studio\Seating;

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
	 * Name of a picture that shows two presenters together. The places are part of the name: the lower
	 * staff id stands on the left, the higher on the right, in every scene and format. Swapping the two
	 * is therefore the same picture and not a new one.
	 *
	 * @param int    $one    Staff id.
	 * @param int    $two    Staff id.
	 * @param string $scene  Scene.
	 * @param string $format One of Settings::FORMATS.
	 * @return string Empty if it is not a pair of two different people.
	 */
	public static function pair_key( int $one, int $two, string $scene, string $format ): string {
		if ( $one <= 0 || $two <= 0 || $one === $two ) {
			return '';
		}
		return min( $one, $two ) . '+' . max( $one, $two ) . '-' . $scene . '-' . $format;
	}

	/**
	 * Name of a picture that shows three or four presenters together, the group of a discussion. The
	 * people are part of the name, in the order they sit: the first is the leader, the second sits on
	 * the left, the third on the right, the fourth opposite the leader.
	 *
	 * @param int[]  $people Staff ids, in the order of the cast.
	 * @param string $scene  Scene.
	 * @param string $format One of Settings::FORMATS.
	 * @return string Empty if it is not a group of three or more different people.
	 */
	public static function group_key( array $people, string $scene, string $format ): string {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $people ), static fn( int $id ): bool => $id > 0 ) ) );
		return count( $ids ) > 2 ? implode( '+', $ids ) . '-' . $scene . '-' . $format : '';
	}

	/**
	 * Parts of a name.
	 *
	 * @param string $key Result of key(), pair_key() or group_key().
	 * @return array{person:int,partner:int,people:int[],scene:string,format:string} `people`: all staff ids
	 *         of the picture, in the order they sit; `partner`: the second of them, 0 for a picture of
	 *         one person.
	 */
	public static function parts( string $key ): array {
		$parts = explode( '-', $key ) + array( '', '', '' );
		$ids   = array_values( array_filter( array_map( 'intval', explode( '+', $parts[0] ) ) ) );
		return array(
			'person'  => $ids[0] ?? 0,
			'partner' => $ids[1] ?? 0,
			'people'  => $ids,
			'scene'   => $parts[1],
			'format'  => $parts[2],
		);
	}

	/**
	 * Who stands where in a pair picture.
	 *
	 * @param string $key Result of pair_key().
	 * @return array{left:int,right:int} Staff ids, 0 for a picture of one person.
	 */
	public static function places( string $key ): array {
		$parts = self::parts( $key );
		return array(
			'left'  => $parts['partner'] > 0 ? $parts['person'] : 0,
			'right' => $parts['partner'],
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
		foreach ( self::pairs( $show ) as $key ) {
			if ( in_array( self::parts( $key )['format'], $formats, true ) ) {
				$found[] = $key;
			}
		}
		foreach ( self::groups( $show ) as $key ) {
			if ( in_array( self::parts( $key )['format'], $formats, true ) ) {
				$found[] = $key;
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
		$turn = self::rotation( $show );
		if ( ! $turn ) {
			return array();
		}
		$scenes = self::scenes( $turn['format'], $turn['count'] > 1 && $turn['others'], $turn['shared'] );
		$people = array();
		foreach ( array_keys( $turn['days'] ) as $id ) {
			$seen = array_merge( isset( $turn['first'][ $id ] ) ? $scenes['first'] : array(), isset( $turn['others'][ $id ] ) ? $scenes['others'] : array() );
			if ( $seen ) {
				$people[ $id ] = array_values( array_unique( $seen ) );
			}
		}
		return $people;
	}

	/**
	 * Pictures with both presenters together, for each pair the moderation can bring on air and each
	 * scene in which both are shown, in 16:9 only: in 9:16 short videos keep one person.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return string[] Names from pair_key().
	 */
	public static function pairs( array $show ): array {
		$turn = self::rotation( $show );
		if ( ! $turn || ! $turn['shared'] || ! $turn['pairs'] ) {
			return array();
		}
		$scenes = self::pair_scenes( $turn['format'], (string) ( $show['together'] ?? '' ) );
		$found  = array();
		foreach ( $turn['pairs'] as $pair ) {
			foreach ( $scenes as $scene ) {
				$key = self::pair_key( $pair[0], $pair[1], $scene, Settings::LANDSCAPE );
				if ( '' !== $key ) {
					$found[] = $key;
				}
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * The people of the show in the order of the cast: the leader first, then the sides of the
	 * conversation, see Studio\Seating.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return int[] Staff ids.
	 */
	public static function cast( array $show ): array {
		$choice = Presenters::of_show( (int) $show['id'] );
		if ( $choice['ids'] ) {
			return $choice['ids'];
		}
		return array_values( array_map( static fn( object $member ): int => (int) $member->id, Repository::staff( (int) $show['newsroom_id'], Roles::PRESENTER ) ) );
	}

	/**
	 * Which of the cast a person is, counted from 1; 0 if she or he is not of the cast.
	 *
	 * @param array<string,mixed> $show   Show.
	 * @param int                 $person Staff id.
	 */
	public static function place_in_cast( array $show, int $person ): int {
		$index = array_search( $person, self::cast( $show ), true );
		return false === $index ? 0 : (int) $index + 1;
	}

	/**
	 * Pictures with the whole group of a discussion, for each group the moderation can bring on air, in
	 * the wide shot and in 16:9 only: in 9:16 short videos keep one person.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return string[] Names from group_key().
	 */
	public static function groups( array $show ): array {
		$turn = self::rotation( $show );
		if ( ! $turn || ! $turn['groups'] || (int) ( $turn['format']['presenters']['min'] ?? 1 ) < 3 ) {
			return array();
		}
		$found = array();
		foreach ( $turn['groups'] as $group ) {
			$key = self::group_key( $group, Seating::TOTAL, Settings::LANDSCAPE );
			if ( '' !== $key ) {
				$found[] = $key;
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * Who can be on air on which day, in which scenes, and which pairs occur.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array{format:array<string,mixed>,days:array<int,int[]>,count:int,first:array<int,bool>,others:array<int,bool>,pairs:array<int,int[]>,groups:array<int,int[]>,shared:bool}|array{}
	 *         `pairs`: staff ids of each pair that can occur, left first.
	 *         `groups`: staff ids of each group of three or more that can occur, in the order they sit.
	 */
	private static function rotation( array $show ): array {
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
		$pairs  = array();
		$groups = array();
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
				if ( count( $picked ) > 1 ) {
					$two                              = array_slice( array_values( $picked ), 0, 2 );
					$pairs[ $two[0] . '+' . $two[1] ] = $two;
				}
				if ( count( $picked ) > 2 ) {
					$group                            = array_values( $picked );
					$groups[ implode( '+', $group ) ] = $group;
				}
			}
		}
		if ( Breaking::applies( $show ) ) {
			// The deputy can take over on any day.
			$first += array_fill_keys( $choice['ids'], true );
		}
		return array(
			'format' => $format,
			'days'   => $days,
			'count'  => $count,
			'first'  => $first,
			'others' => $others,
			'pairs'  => array_values( $pairs ),
			'groups' => array_values( $groups ),
			'shared' => Together::applies( $show, $format, $count ),
		);
	}

	/**
	 * Scenes in which two presenters are shown together.
	 *
	 * @param array<string,mixed> $format Format from Formats::load().
	 * @param string              $mode   Together::ENDS or Together::ALWAYS.
	 * @return string[]
	 */
	private static function pair_scenes( array $format, string $mode ): array {
		$roles = Formats::roles( $format );
		$talk  = (bool) array_intersect( array( 'question', 'answer', 'position' ), $roles );
		$found = array();
		foreach ( self::blocks( $format ) as $block ) {
			foreach ( array( true, false ) as $picture ) {
				if ( Together::shown( $block, $mode, $picture ) ) {
					$found[] = Scenes::of( $block, 'breaking' === $format['kind'], $talk, true, $picture, in_array( 'position', $roles, true ) );
				}
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * The blocks of a format as segments.
	 *
	 * @param array<string,mixed> $format Format from Formats::load().
	 * @return Segment[]
	 */
	private static function blocks( array $format ): array {
		$blocks = array();
		foreach ( $format['segments'] as $segment ) {
			if ( 'stories' !== $segment['type'] ) {
				$blocks[] = new Segment( $segment['type'], '' );
			}
			foreach ( 'stories' === $segment['type'] ? ( $segment['roles'] ?? array( '' ) ) : array() as $role ) {
				$blocks[] = new Segment( 'story', '', 0, Segment::ORIGIN_TEMPLATE, 0, $role );
			}
		}
		return $blocks;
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
		$roles = Formats::roles( $format );
		$found = array(
			'first'  => array(),
			'others' => array(),
		);
		foreach ( self::blocks( $format ) as $block ) {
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
