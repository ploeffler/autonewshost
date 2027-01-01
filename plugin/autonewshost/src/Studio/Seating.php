<?php
/**
 * The discussion: who sits where, which cameras it starts with, and in which order a block is cut.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

defined( 'ABSPATH' ) || exit;

/**
 * A discussion is the one show where the people around a table are the picture. Its places come
 * from the room plan of the studio (Room::PLACES), its cameras from the scenes of the studio, so
 * nothing new is stored and a studio without a plan keeps every picture and every prompt as it was.
 *
 * The order of the seats is fixed for the whole episode: the leader first, then the two sides of
 * the conversation, then the person opposite the leader. The same person therefore keeps the same
 * place in every block, and the close-ups keep the place and the direction that the plan gives.
 */
final class Seating {

	/**
	 * Roles of the seats, in the order they are given to the people of the episode.
	 */
	public const LEADER = 'leader';
	public const LEFT   = 'left';
	public const RIGHT  = 'right';
	public const FRONT  = 'front';

	/**
	 * The place of the room plan behind each seat. `front` faces the leader across the table.
	 */
	public const SEATS = array(
		self::LEADER => 'round_1',
		self::LEFT   => 'round_2',
		self::RIGHT  => 'round_3',
		self::FRONT  => 'round_4',
	);

	/**
	 * The two sides of the conversation. The leader belongs to both and keeps the middle.
	 */
	public const SIDES = array(
		self::LEADER => 0,
		self::LEFT   => 1,
		self::RIGHT  => 2,
		self::FRONT  => 1,
	);

	/**
	 * Kinds of shot a discussion starts with, in the order of the cut.
	 */
	public const TOTAL = 'total';
	public const PAIR  = 'pair';
	public const CLOSE = 'close';

	/**
	 * Shortest time a shot stays in the picture, in seconds. Fixed rules, not a setting: what a
	 * person may change is KS-A (issue #92).
	 */
	public const MIN_SECONDS = array(
		self::TOTAL => 4,
		self::PAIR  => 3,
		self::CLOSE => 5,
	);

	/**
	 * The cameras a discussion starts with: everybody, the leader with the person speaking, and
	 * the person speaking alone. `people` is how many people are in the picture, 0 for everybody.
	 *
	 * @return array<int,array{shot:string,aim:string,people:int,min:int}>
	 */
	public static function cameras(): array {
		return array(
			array(
				'shot'   => self::TOTAL,
				'aim'    => 'group',
				'people' => 0,
				'min'    => self::MIN_SECONDS[ self::TOTAL ],
			),
			array(
				'shot'   => self::PAIR,
				'aim'    => 'leader_and_speaker',
				'people' => 2,
				'min'    => self::MIN_SECONDS[ self::PAIR ],
			),
			array(
				'shot'   => self::CLOSE,
				'aim'    => 'speaker',
				'people' => 1,
				'min'    => self::MIN_SECONDS[ self::CLOSE ],
			),
		);
	}

	/**
	 * Which seat each person of the episode takes, in the order of the cast.
	 *
	 * @param int                            $people How many people speak, 3 or 4.
	 * @param array<string,array<string,mixed>> $places Places of the room plan.
	 * @return array<int,array{person:int,seat:string,place:string,label:string,side:int,facing:string,posture:string}>
	 */
	public static function order( int $people, array $places ): array {
		$order = array();
		$roles = array_slice( array_keys( self::SEATS ), 0, max( 0, min( count( self::SEATS ), $people ) ) );
		$index = 1;
		foreach ( $roles as $role ) {
			$place = self::SEATS[ $role ];
			if ( ! isset( $places[ $place ] ) ) {
				continue;
			}
			$order[] = array(
				'person'  => $index,
				'seat'    => $role,
				'place'   => $place,
				'label'   => self::seat_labels()[ $role ] ?? $role,
				'side'    => self::SIDES[ $role ] ?? 0,
				'facing'  => (string) ( $places[ $place ]['facing'] ?? Room::FRONT ),
				'posture' => (string) ( $places[ $place ]['posture'] ?? Room::SEATED ),
			);
			++$index;
		}
		return $order;
	}

	/**
	 * How a prompt calls the seat of a person.
	 */
	public const WORDS = array(
		self::LEADER => 'in the middle',
		self::LEFT   => 'on the left',
		self::RIGHT  => 'on the right',
		self::FRONT  => 'opposite the moderation',
	);

	/**
	 * Where the nth person of the cast sits, from the room plan.
	 *
	 * @param int                               $person Which person of the cast, counted from 1.
	 * @param array<string,array<string,mixed>> $places Places of the room plan.
	 * @return array{person:int,seat:string,place:string,label:string,side:int,facing:string,posture:string}|array{}
	 */
	public static function seat( int $person, array $places ): array {
		return self::order( count( self::SEATS ), $places )[ max( 0, $person - 1 ) ] ?? array();
	}

	/**
	 * Where the nth person of the cast sits and where she or he looks, for a prompt. The close-up of a
	 * discussion takes its place from here, not from the camera, because the person moves from seat to
	 * seat and the camera does not.
	 *
	 * @param int                               $person Which person of the cast, counted from 1.
	 * @param array<string,array<string,mixed>> $places Places of the room plan.
	 */
	public static function words( int $person, array $places ): string {
		$seat = self::seat( $person, $places );
		if ( ! $seat ) {
			return '';
		}
		return sprintf(
			'The person sits %1$s, at the place "%2$s" of the room plan, %3$s.',
			self::WORDS[ $seat['seat'] ] ?? '',
			Room::place_labels()[ $seat['place'] ] ?? $seat['place'],
			self::facing_words( (string) $seat['facing'], (string) $seat['posture'] )
		);
	}

	/**
	 * Where the people of a group picture sit, for a prompt: one sentence per person, in the order of
	 * the cast, so that the model puts the same person in the same place as the video.
	 *
	 * @param int[]                             $people Staff ids, in the order of the cast.
	 * @param array<string,array<string,mixed>> $places Places of the room plan.
	 * @return string[] Empty when the plan has no seats.
	 */
	public static function group_words( array $people, array $places ): array {
		$words = array();
		foreach ( array_values( $people ) as $index => $person ) {
			$seat = self::seat( $index + 1, $places );
			if ( $seat ) {
				$words[] = ucfirst(
					sprintf(
						'%1$s sits %2$s, at the place "%3$s" of the room plan.',
						self::person_words( $index ),
						self::WORDS[ $seat['seat'] ] ?? '',
						Room::place_labels()[ $seat['place'] ] ?? $seat['place']
					)
				);
			}
		}
		return $words;
	}

	/**
	 * How a prompt calls the nth person of a group picture.
	 *
	 * @param int $index Which person, counted from 0.
	 */
	private static function person_words( int $index ): string {
		if ( 0 === $index ) {
			return 'the person from image 1';
		}
		return sprintf( 'the person from image %d', $index + 1 );
	}

	/**
	 * How the person sits or stands and where she or he looks, in the words of a prompt.
	 *
	 * @param string $facing  Where the person looks, see Room.
	 * @param string $posture Seated or standing, see Room.
	 */
	private static function facing_words( string $facing, string $posture ): string {
		$look = array(
			Room::FRONT => 'looking into the camera',
			Room::LEFT  => 'looking towards the left of the picture',
			Room::RIGHT => 'looking towards the right of the picture',
			Room::ROUND => 'turned towards the others at the table',
		);
		return ( Room::STANDING === $posture ? 'standing' : 'seated' ) . ', ' . ( $look[ $facing ] ?? $look[ Room::FRONT ] );
	}

	/**
	 * The seats a plan cannot offer, because its places are not in it.
	 *
	 * @param array<string,array<string,mixed>> $places Places of the room plan.
	 * @return string[] Names of the seats, empty when the plan has all of them.
	 */
	public static function missing( array $places ): array {
		$labels = self::seat_labels();
		$out    = array();
		foreach ( self::SEATS as $role => $place ) {
			if ( ! isset( $places[ $place ] ) ) {
				$out[] = $labels[ $role ] ?? $role;
			}
		}
		return $out;
	}

	/**
	 * The line of the conversation: through the two seats that stand furthest apart. Every camera
	 * belongs on one side of it, otherwise the picture jumps from one side to the other.
	 *
	 * @param array<string,array<string,mixed>> $places Places of the room plan.
	 * @return array{from:array{x:float,y:float},to:array{x:float,y:float}}|null Null when the plan
	 *                                                                       has fewer than two seats.
	 */
	public static function axis( array $places ): ?array {
		$points = array();
		foreach ( self::SEATS as $place ) {
			if ( isset( $places[ $place ] ) ) {
				$points[ $place ] = array(
					'x' => (float) ( $places[ $place ]['x'] ?? 0.5 ),
					'y' => (float) ( $places[ $place ]['y'] ?? 0.5 ),
				);
			}
		}
		if ( count( $points ) < 2 ) {
			return null;
		}
		$best     = null;
		$distance = -1.0;
		$keys     = array_keys( $points );
		foreach ( $keys as $i => $one ) {
			foreach ( array_slice( $keys, $i + 1 ) as $two ) {
				$dx   = $points[ $one ]['x'] - $points[ $two ]['x'];
				$dy   = $points[ $one ]['y'] - $points[ $two ]['y'];
				$away = $dx * $dx + $dy * $dy;
				if ( $away > $distance ) {
					$distance = $away;
					$best     = array(
						'from' => $points[ $one ],
						'to'   => $points[ $two ],
					);
				}
			}
		}
		return $best;
	}

	/**
	 * The cameras that stand on the other side of the line of the conversation than most of them.
	 *
	 * @param array<string,array<string,mixed>> $places  Places of the room plan.
	 * @param array<string,array<string,mixed>> $cameras Cameras as from Room::camera().
	 * @return string[] Ids of the cameras beyond the line, empty when all stand on one side.
	 */
	public static function crossing( array $places, array $cameras ): array {
		$axis = self::axis( $places );
		if ( null === $axis || count( $cameras ) < 2 ) {
			return array();
		}
		$sides = array();
		foreach ( $cameras as $id => $camera ) {
			$side = self::side( $axis, (float) ( $camera['x'] ?? 0.5 ), (float) ( $camera['y'] ?? 0.5 ) );
			if ( 0 !== $side ) {
				$sides[ (string) $id ] = $side;
			}
		}
		$left  = count( array_filter( $sides, static fn( int $side ): bool => $side < 0 ) );
		$right = count( $sides ) - $left;
		if ( 0 === $left || 0 === $right ) {
			return array();
		}
		$most = $left >= $right ? -1 : 1;
		return array_keys( array_filter( $sides, static fn( int $side ): bool => $side !== $most ) );
	}

	/**
	 * Which side of the line a point stands on: negative, positive or 0 on the line.
	 *
	 * @param array{from:array{x:float,y:float},to:array{x:float,y:float}} $axis Line.
	 * @param float                                                        $x    Point.
	 * @param float                                                        $y    Point.
	 */
	private static function side( array $axis, float $x, float $y ): int {
		$value = ( $axis['to']['x'] - $axis['from']['x'] ) * ( $y - $axis['from']['y'] )
			- ( $axis['to']['y'] - $axis['from']['y'] ) * ( $x - $axis['from']['x'] );
		if ( abs( $value ) < 0.000001 ) {
			return 0;
		}
		return $value > 0 ? 1 : -1;
	}

	/**
	 * The shot a round begins with: the whole table for the first round, the leader with the
	 * person speaking for the next, and so on.
	 *
	 * @param int $round Which round of the episode, counted from 0.
	 */
	public static function insert_for( int $round ): string {
		return 0 === $round % 2 ? self::TOTAL : self::PAIR;
	}

	/**
	 * How one block of a discussion is cut: what stands at its start and what follows.
	 *
	 * @param string $role Role of the block, see Segment::ROLES.
	 * @param int    $round Which round of the episode the block belongs to, counted from 0.
	 * @param bool   $first Whether it is the first block of the episode.
	 * @return array<int,array{shot:string,min:int,aim:string}>
	 */
	public static function block( string $role, int $round, bool $first ): array {
		$shots = array();
		if ( $first ) {
			$shots[] = self::shot( self::TOTAL, 'group' );
		}
		if ( 'round' === $role ) {
			$shots[] = self::shot( self::insert_for( $round ), 'round' === $role ? 'leader_and_speaker' : 'group' );
		}
		$shots[] = self::shot( self::CLOSE, 'speaker' );
		return $shots;
	}

	/**
	 * The cut of a whole episode, block by block, for the strip of stills.
	 *
	 * @param string[] $roles  Roles of the blocks, see Segment::ROLES.
	 * @param int[]    $people Number of the person speaking in each block, 1 for the first.
	 * @return array<int,array{role:string,person:int,shots:array<int,array{shot:string,min:int,aim:string}>}>
	 */
	public static function sequence( array $roles, array $people = array() ): array {
		$out   = array();
		$round = 0;
		foreach ( array_values( $roles ) as $index => $role ) {
			$out[] = array(
				'role'   => (string) $role,
				'person' => (int) ( $people[ $index ] ?? 0 ),
				'shots'  => self::block( (string) $role, $round, 0 === $index ),
			);
			if ( 'round' === $role ) {
				++$round;
			}
		}
		return $out;
	}

	/**
	 * One shot of a block.
	 *
	 * @param string $shot Kind of shot, one of TOTAL, PAIR, CLOSE.
	 * @param string $aim  What it aims at.
	 * @return array{shot:string,min:int,aim:string}
	 */
	private static function shot( string $shot, string $aim ): array {
		return array(
			'shot' => $shot,
			'aim'  => $aim,
			'min'  => self::MIN_SECONDS[ $shot ] ?? 0,
		);
	}

	/**
	 * The whole picture of a discussion for the workspace: the seats of the plan, the cameras it
	 * starts with, the cut of a block, and what is wrong with the plan.
	 *
	 * @param array<string,array<string,mixed>> $places  Places of the room plan.
	 * @param array<string,array<string,mixed>> $cameras Cameras as from Room::camera().
	 * @return array<string,mixed>
	 */
	public static function plan( array $places, array $cameras ): array {
		$order = self::order( count( self::SEATS ), $places );
		return array(
			'planned'  => (bool) $order,
			'order'    => $order,
			'missing'  => self::missing( $places ),
			'axis'     => self::axis( $places ),
			'crossing' => self::crossing( $places, $cameras ),
			'cameras'  => self::cameras(),
			'block'    => self::block( 'round', 0, true ),
			'labels'   => self::seat_labels(),
			'shots'    => Room::shot_labels(),
		);
	}

	/**
	 * Translated names of the seats.
	 *
	 * @return array<string,string>
	 */
	public static function seat_labels(): array {
		return array(
			self::LEADER => __( 'Leader, in the middle', 'autonewshost' ),
			self::LEFT   => __( 'Side A, left of the leader', 'autonewshost' ),
			self::RIGHT  => __( 'Side B, right of the leader', 'autonewshost' ),
			self::FRONT  => __( 'Opposite the leader', 'autonewshost' ),
		);
	}
}
