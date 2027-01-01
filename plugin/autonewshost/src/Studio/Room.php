<?php
/**
 * The room plan of a studio: where the people sit and stand, where the cameras stand and what
 * each of them shows.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Admin\NewsroomGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Seen from above. A place is a point in the room with a posture and the direction the person
 * looks to; a camera is a point with a direction, an opening angle and a reach, and everything
 * inside that cone is in its picture. The scenes of a studio are its cameras, so a studio without
 * a room plan keeps every key, every picture and every prompt exactly as before.
 *
 * This is 2D and 2.5D only: the plan says where a camera stands and how its picture is cropped,
 * zoomed and layered, but it never turns a picture into another viewpoint. A camera that is not
 * where its picture was made from is marked, so that nobody is told a picture fits when it does
 * not. 3D cameras are named as not available instead of being offered.
 */
final class Room {

	/**
	 * Field of a studio that holds the plan.
	 */
	public const KEY = 'room';

	/**
	 * Postures of a person at a place. Written for a model, so not translated.
	 */
	public const SEATED   = 'seated';
	public const STANDING = 'standing';

	public const POSTURES = array( self::SEATED, self::STANDING );

	/**
	 * Where the person looks, seen from the plan. `round`: towards the others at the table.
	 */
	public const FRONT = 'front';
	public const LEFT  = 'left';
	public const RIGHT = 'right';
	public const ROUND = 'round';

	public const FACINGS = array( self::FRONT, self::LEFT, self::RIGHT, self::ROUND );

	/**
	 * Kinds of shot of a camera. `3d` is only named, never offered.
	 */
	public const TOTAL   = 'total';
	public const MEDIUM  = 'medium';
	public const CLOSE   = 'close';
	public const PAIR    = 'pair';
	public const SCREEN  = 'screen';
	public const THREE_D = '3d';

	public const SHOTS = array( self::TOTAL, self::MEDIUM, self::CLOSE, self::PAIR, self::SCREEN, self::THREE_D );

	/**
	 * What a camera may aim at besides a place of the plan.
	 */
	public const GROUP  = 'group';
	public const SCREEN_AIM = 'screen';

	/**
	 * Places of the room, with where they are, the posture and where the person looks. Seen from
	 * above: x from the left, y from the back wall to the viewer, both 0 to 1.
	 */
	public const PLACES = array(
		'desk_centre'    => array(
			'x'      => 0.5,
			'y'      => 0.55,
			'facing' => self::FRONT,
			'posture' => self::SEATED,
		),
		'desk_left'      => array(
			'x'      => 0.33,
			'y'      => 0.55,
			'facing' => self::FRONT,
			'posture' => self::SEATED,
		),
		'desk_right'     => array(
			'x'      => 0.67,
			'y'      => 0.55,
			'facing' => self::FRONT,
			'posture' => self::SEATED,
		),
		'floor_centre'   => array(
			'x'      => 0.5,
			'y'      => 0.55,
			'facing' => self::FRONT,
			'posture' => self::STANDING,
		),
		'couch_left'     => array(
			'x'      => 0.38,
			'y'      => 0.62,
			'facing' => self::FRONT,
			'posture' => self::SEATED,
		),
		'couch_right'    => array(
			'x'      => 0.62,
			'y'      => 0.62,
			'facing' => self::FRONT,
			'posture' => self::SEATED,
		),
		'armchair_left'  => array(
			'x'      => 0.3,
			'y'      => 0.62,
			'facing' => self::RIGHT,
			'posture' => self::SEATED,
		),
		'armchair_right' => array(
			'x'      => 0.7,
			'y'      => 0.62,
			'facing' => self::LEFT,
			'posture' => self::SEATED,
		),
		'round_1'        => array(
			'x'      => 0.5,
			'y'      => 0.34,
			'facing' => self::ROUND,
			'posture' => self::SEATED,
		),
		'round_2'        => array(
			'x'      => 0.27,
			'y'      => 0.55,
			'facing' => self::ROUND,
			'posture' => self::SEATED,
		),
		'round_3'        => array(
			'x'      => 0.73,
			'y'      => 0.55,
			'facing' => self::ROUND,
			'posture' => self::SEATED,
		),
		'round_4'        => array(
			'x'      => 0.5,
			'y'      => 0.76,
			'facing' => self::ROUND,
			'posture' => self::SEATED,
		),
		'screen'         => array(
			'x'      => 0.5,
			'y'      => 0.06,
			'facing' => self::FRONT,
			'posture' => self::SEATED,
		),
	);

	/**
	 * The places a plan starts with, and what each template is for.
	 */
	public const TEMPLATES = array(
		'desk_one'    => array( 'desk_centre' ),
		'desk_two'    => array( 'desk_left', 'desk_right' ),
		'standing'    => array( 'floor_centre' ),
		'couch'       => array( 'couch_left', 'couch_right' ),
		'talk_two'    => array( 'armchair_left', 'armchair_right' ),
		'round_three' => array( 'round_1', 'round_2', 'round_3' ),
		'round_four'  => array( 'round_1', 'round_2', 'round_3', 'round_4' ),
	);

	/**
	 * Cameras of the scenes, as long as nobody has changed them. `aim` is a place of the plan, or
	 * GROUP for whoever stands in the room, or SCREEN_AIM for the screen.
	 */
	private const CAMERAS = array(
		'total'    => array(
			'dir'   => 0,
			'angle' => 110,
			'aim'   => self::GROUP,
		),
		'desk'     => array(
			'dir'   => 0,
			'angle' => 60,
			'aim'   => 'desk_centre',
		),
		'screen'   => array(
			'dir'   => 340,
			'angle' => 55,
			'aim'   => self::SCREEN_AIM,
		),
		'pair'     => array(
			'dir'   => 0,
			'angle' => 75,
			'aim'   => self::GROUP,
		),
		'talk'     => array(
			'dir'   => 0,
			'angle' => 70,
			'aim'   => 'armchair_left',
		),
		'round'    => array(
			'dir'   => 0,
			'angle' => 100,
			'aim'   => self::GROUP,
		),
		'close'    => array(
			'dir'   => 0,
			'angle' => 30,
			'aim'   => 'desk_centre',
		),
		'breaking' => array(
			'dir'   => 0,
			'angle' => 60,
			'aim'   => 'desk_centre',
		),
	);

	/**
	 * Every camera stands in front of the room and looks towards the back wall.
	 */
	private const CAMERA_Y = 0.95;
	private const CAMERA_REACH = 1.2;

	/**
	 * Limits of the crop, the zoom and the layer of the 2D picture of a camera.
	 */
	public const ZOOM_MIN  = 0.5;
	public const ZOOM_MAX  = 4.0;
	public const ANGLE_MIN = 10;
	public const ANGLE_MAX = 180;

	/**
	 * A studio without a plan.
	 *
	 * @return array{template:string,places:array<string,mixed>,cameras:array<string,mixed>}
	 */
	public static function empty(): array {
		return array(
			'template' => '',
			'places'   => array(),
			'cameras'  => array(),
		);
	}

	/**
	 * The plan of a studio, as the room view draws it.
	 *
	 * @param array<string,mixed> $studio Result of Repository::get() or Repository::defaults().
	 * @return array<string,mixed> `planned` is false for a studio that never had a plan; `places`
	 *                             and `cameras` are then what the scenes alone say.
	 */
	public static function plan( array $studio ): array {
		$room     = self::saved( $studio );
		$places   = $room['places'];
		$cameras  = array();
		$labels   = self::place_labels();
		$shots    = self::shot_labels();
		$names    = Repository::scene_labels();
		foreach ( Repository::SCENES as $scene ) {
			$camera               = self::camera( $scene, $room );
			$camera['shot_name']  = $shots[ $camera['shot'] ] ?? $camera['shot'];
			$camera['aim_label']  = self::aim_label( (string) $camera['aim'], $labels );
			$camera['sees']       = self::seen( $camera, $places );
			$camera['available']  = self::THREE_D !== $camera['shot'];
			$camera['fits']       = self::fits( $studio, $scene );
			$cameras[ $scene ]    = $camera;
		}
		return array(
			'planned'   => '' !== $room['template'] || (bool) $room['places'] || (bool) $room['cameras'],
			'template'  => $room['template'],
			'templates' => self::template_choices(),
			'places'    => self::described_places( $places ),
			'cameras'   => $cameras,
			'postures'  => array(
				self::SEATED   => __( 'Seated', 'autonewshost' ),
				self::STANDING => __( 'Standing', 'autonewshost' ),
			),
			'facings'   => self::facing_labels(),
			'shots'     => $shots,
			'limits'    => array(
				'zoom'  => array( self::ZOOM_MIN, self::ZOOM_MAX ),
				'angle' => array( self::ANGLE_MIN, self::ANGLE_MAX ),
			),
		);
	}

	/**
	 * The plan as it is stored, in the shape of what a person sends.
	 *
	 * @param array<string,mixed> $studio Result of Repository::get() or Repository::defaults().
	 * @return array{template:string,places:array<string,array<string,mixed>>,cameras:array<string,array<string,mixed>>}
	 */
	public static function saved( array $studio ): array {
		$room = is_array( $studio[ self::KEY ] ?? null ) ? $studio[ self::KEY ] : array();
		$out  = array(
			'template' => (string) ( $room['template'] ?? '' ),
			'places'   => array(),
			'cameras'  => array(),
		);
		foreach ( (array) ( $room['places'] ?? array() ) as $key => $place ) {
			$key = sanitize_key( (string) $key );
			if ( isset( self::PLACES[ $key ] ) && is_array( $place ) ) {
				$out['places'][ $key ] = $place;
			}
		}
		foreach ( (array) ( $room['cameras'] ?? array() ) as $scene => $camera ) {
			$scene = sanitize_key( (string) $scene );
			if ( in_array( $scene, Repository::SCENES, true ) && is_array( $camera ) ) {
				$out['cameras'][ $scene ] = $camera;
			}
		}
		return $out;
	}

	/**
	 * One camera with everything a person may set, the stored value or the one of the scene.
	 *
	 * @param string              $scene Scene, which is the id of the camera.
	 * @param array<string,mixed> $room  Result of saved().
	 * @return array<string,mixed>
	 */
	public static function camera( string $scene, array $room ): array {
		$usual  = self::CAMERAS[ $scene ] ?? self::CAMERAS['desk'];
		$stored = (array) ( $room['cameras'][ $scene ] ?? array() );
		$places = $room['places'] ? array_keys( $room['places'] ) : array();
		$aim    = (string) ( $stored['aim'] ?? '' );
		if ( '' === $aim ) {
			$aim = $usual['aim'];
		}
		// A plan without that place aims at whoever is in the room.
		if ( ! in_array( $aim, array( self::GROUP, self::SCREEN_AIM ), true ) && ! in_array( $aim, $places, true ) ) {
			$aim = self::GROUP;
		}
		return array(
			'id'     => $scene,
			'name'   => (string) ( $stored['name'] ?? '' ) !== '' ? (string) $stored['name'] : ( Repository::scene_labels()[ $scene ] ?? $scene ),
			'shot'   => (string) ( $stored['shot'] ?? self::TOTAL ),
			'aim'    => $aim,
			'x'      => (float) ( $stored['x'] ?? 0.5 ),
			'y'      => (float) ( $stored['y'] ?? self::CAMERA_Y ),
			'dir'    => (float) ( $stored['dir'] ?? $usual['dir'] ),
			'angle'  => (float) ( $stored['angle'] ?? $usual['angle'] ),
			'reach'  => (float) ( $stored['reach'] ?? self::CAMERA_REACH ),
			'zoom'   => (float) ( $stored['zoom'] ?? 1.0 ),
			'frame'  => self::frame( (array) ( $stored['frame'] ?? array() ) ),
			'layer'  => (float) ( $stored['layer'] ?? 0.5 ),
		);
	}

	/**
	 * A crop in the picture of a camera, whole if nothing was chosen.
	 *
	 * @param array<string,mixed> $frame Raw value.
	 * @return array{x:float,y:float,w:float,h:float}
	 */
	private static function frame( array $frame ): array {
		$out = array();
		foreach ( array( 'x', 'y' ) as $key ) {
			$out[ $key ] = self::round( (float) ( $frame[ $key ] ?? 0 ) );
		}
		foreach ( array( 'w', 'h' ) as $key ) {
			$value       = (float) ( $frame[ $key ] ?? 1 );
			$out[ $key ] = self::round( $value > 0 ? $value : 1 );
		}
		return $out;
	}

	/**
	 * Whether a place is in the picture of a camera: inside its cone and near enough.
	 *
	 * @param array<string,mixed> $camera  Camera as from camera().
	 * @param array<string,mixed> $place   Place with `x` and `y`.
	 */
	public static function in_view( array $camera, array $place ): bool {
		$dx = (float) $place['x'] - (float) $camera['x'];
		$dy = (float) $place['y'] - (float) $camera['y'];
		$away = sqrt( $dx * $dx + $dy * $dy );
		if ( $away <= 0.0 ) {
			return true;
		}
		if ( $away > (float) $camera['reach'] ) {
			return false;
		}
		// 0 degrees is towards the back wall, 90 to the right.
		$towards = rad2deg( atan2( $dx, -$dy ) );
		$off     = abs( self::turn( $towards - (float) $camera['dir'] ) );
		return $off <= ( (float) $camera['angle'] ) / 2;
	}

	/**
	 * The places of a plan that are in the picture of a camera.
	 *
	 * @param array<string,mixed>                         $camera Camera as from camera().
	 * @param array<string,array<string,array<string,float|string>>> $places Places of the plan.
	 * @return string[]
	 */
	public static function seen( array $camera, array $places ): array {
		$seen = array();
		foreach ( $places as $key => $place ) {
			if ( self::in_view( $camera, $place ) ) {
				$seen[] = (string) $key;
			}
		}
		return $seen;
	}

	/**
	 * Where a place stands in the picture of a camera, from the left edge. Null when it is not in
	 * the picture at all.
	 *
	 * @param array<string,mixed> $camera Camera as from camera().
	 * @param array<string,mixed> $place  Place with `x` and `y`.
	 * @return float|null 0 for the left edge, 1 for the right edge.
	 */
	public static function across( array $camera, array $place ): ?float {
		$dx    = (float) $place['x'] - (float) $camera['x'];
		$dy    = (float) $place['y'] - (float) $camera['y'];
		$away  = sqrt( $dx * $dx + $dy * $dy );
		$half  = tan( deg2rad( ( (float) $camera['angle'] ) / 2 ) );
		if ( $away <= 0.0 || $half <= 0.0 || ! self::in_view( $camera, $place ) ) {
			return null;
		}
		$towards = deg2rad( (float) $camera['dir'] );
		$right   = $dx * cos( $towards ) + $dy * sin( $towards );
		return max( 0.0, min( 1.0, 0.5 + $right / ( 2 * $away * $half ) ) );
	}

	/**
	 * The sentence a start picture gets from the plan: the place of the person and where she or he
	 * looks. Empty for a studio without a plan, so that every prompt stays as it was.
	 *
	 * @param array<string,mixed> $studio Result of Repository::get() or Repository::defaults().
	 * @param string              $scene  Scene, which is the camera.
	 */
	public static function prompt_words( array $studio, string $scene ): string {
		$room = self::saved( $studio );
		if ( '' === $room['template'] && ! $room['places'] ) {
			return '';
		}
		$camera = self::camera( $scene, $room );
		$key    = self::aimed_place( $camera, $room['places'] );
		if ( '' === $key ) {
			return '';
		}
		$place = $room['places'][ $key ];
		$across = self::across( $camera, $place );
		$side   = null === $across ? 'middle' : ( $across < 0.34 ? 'left' : ( $across > 0.66 ? 'right' : 'middle' ) );
		return sprintf(
			'The person is in the %1$s of the picture, at the place "%2$s" of the room plan, %3$s.',
			$side,
			self::place_labels()[ $key ] ?? $key,
			self::facing_words( (string) ( $place['facing'] ?? self::FRONT ), (string) ( $place['posture'] ?? self::SEATED ) )
		);
	}

	/**
	 * The place a camera is about: the one it aims at, otherwise the one nearest to its middle.
	 *
	 * @param array<string,mixed> $camera Camera as from camera().
	 * @param array<string,array<string,mixed>> $places Places of the plan.
	 */
	private static function aimed_place( array $camera, array $places ): string {
		if ( ! $places ) {
			return '';
		}
		$aim = (string) $camera['aim'];
		if ( isset( $places[ $aim ] ) ) {
			return $aim;
		}
		$best     = '';
		$distance = INF;
		foreach ( $places as $key => $place ) {
			$across = self::across( $camera, $place );
			if ( null === $across ) {
				continue;
			}
			$off = abs( $across - 0.5 );
			if ( $off < $distance ) {
				$distance = $off;
				$best     = (string) $key;
			}
		}
		return $best;
	}

	/**
	 * A mark of what the plan says about one scene. It is stored beside a picture when it is taken
	 * into the scene; a picture whose mark is not the one the plan gives now no longer fits.
	 *
	 * @param array<string,mixed> $studio Result of Repository::get() or Repository::defaults().
	 * @param string              $scene  Scene.
	 */
	public static function mark( array $studio, string $scene ): string {
		$room = self::saved( $studio );
		if ( '' === $room['template'] && ! $room['places'] ) {
			return '';
		}
		$camera = self::camera( $scene, $room );
		$place  = $room['places'][ self::aimed_place( $camera, $room['places'] ) ] ?? array();
		return md5(
			(string) wp_json_encode(
				array(
					'aim'    => $camera['aim'],
					'shot'   => $camera['shot'],
					'across' => $place ? self::across( $camera, $place ) : null,
					'facing' => (string) ( $place['facing'] ?? '' ),
				)
			)
		);
	}

	/**
	 * Whether the picture of a scene was made for the plan as it stands now.
	 *
	 * @param array<string,mixed> $studio Result of Repository::get().
	 * @param string              $scene  Scene.
	 */
	public static function fits( array $studio, string $scene ): bool {
		$now = self::mark( $studio, $scene );
		if ( '' === $now ) {
			return true;
		}
		$stored = (string) ( $studio['scenes'][ $scene ]['plan'] ?? '' );
		if ( '' === $stored ) {
			return false;
		}
		return $stored === $now;
	}

	/**
	 * Brings what a person sent into the shape of saved(). Values that are wrong but well formed
	 * stay, so that errors() can name them. A camera list is only part of the answer when there is
	 * one, so that a plan that was stored without cameras is not mistaken for one that was sent
	 * with an empty list.
	 *
	 * @param mixed $input Raw field of the studio.
	 * @return array{template:string,places:array<string,array<string,mixed>>,cameras:array<string,array<string,mixed>>}
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = array(
			'template' => sanitize_key( is_scalar( $input['template'] ?? null ) ? (string) $input['template'] : '' ),
			'places'   => array(),
			'cameras'  => array(),
		);
		foreach ( (array) ( $input['places'] ?? array() ) as $key => $place ) {
			$key = sanitize_key( (string) $key );
			if ( ! isset( self::PLACES[ $key ] ) || ! is_array( $place ) ) {
				continue;
			}
			$out['places'][ $key ] = array(
				'x'       => self::number( $place['x'] ?? self::PLACES[ $key ]['x'] ),
				'y'       => self::number( $place['y'] ?? self::PLACES[ $key ]['y'] ),
				'facing'  => sanitize_key( is_scalar( $place['facing'] ?? null ) ? (string) $place['facing'] : self::PLACES[ $key ]['facing'] ),
				'posture' => sanitize_key( is_scalar( $place['posture'] ?? null ) ? (string) $place['posture'] : self::PLACES[ $key ]['posture'] ),
			);
		}
		foreach ( (array) ( $input['cameras'] ?? array() ) as $scene => $camera ) {
			$scene = sanitize_key( (string) $scene );
			if ( ! in_array( $scene, Repository::SCENES, true ) || ! is_array( $camera ) ) {
				continue;
			}
			$usual               = self::CAMERAS[ $scene ] ?? self::CAMERAS['desk'];
			$out['cameras'][ $scene ] = array(
				'name'  => mb_substr( sanitize_text_field( is_scalar( $camera['name'] ?? null ) ? (string) $camera['name'] : '' ), 0, 80 ),
				'shot'  => sanitize_key( is_scalar( $camera['shot'] ?? null ) ? (string) $camera['shot'] : self::TOTAL ),
				'aim'   => sanitize_key( is_scalar( $camera['aim'] ?? null ) ? (string) $camera['aim'] : (string) $usual['aim'] ),
				'x'     => self::number( $camera['x'] ?? 0.5 ),
				'y'     => self::number( $camera['y'] ?? self::CAMERA_Y ),
				'dir'   => self::number( $camera['dir'] ?? $usual['dir'] ),
				'angle' => self::number( $camera['angle'] ?? $usual['angle'] ),
				'reach' => self::number( $camera['reach'] ?? self::CAMERA_REACH ),
				'zoom'  => self::number( $camera['zoom'] ?? 1.0 ),
				'layer' => self::number( $camera['layer'] ?? 0.5 ),
				'frame' => self::frame( (array) ( $camera['frame'] ?? array() ) ),
			);
		}
		if ( ! $out['cameras'] ) {
			unset( $out['cameras'] );
		}
		return $out;
	}

	/**
	 * What is wrong with a sanitised plan.
	 *
	 * @param array<string,mixed> $room Result of sanitize().
	 * @return string[] Empty when the plan is fine.
	 */
	public static function errors( array $room ): array {
		$errors = array();
		$key    = (string) ( $room['template'] ?? '' );
		if ( '' !== $key && ! isset( self::TEMPLATES[ $key ] ) ) {
			$errors[] = __( 'There is no such template for the room plan.', 'autonewshost' );
		}
		foreach ( (array) ( $room['places'] ?? array() ) as $place => $values ) {
			if ( ! isset( self::PLACES[ $place ] ) ) {
				continue;
			}
			if ( ! self::between( $values['x'] ?? -1, 0.0, 1.0 ) || ! self::between( $values['y'] ?? -1, 0.0, 1.0 ) ) {
				/* translators: %s: place of the room plan. */
				$errors[] = sprintf( __( 'The place "%s" lies outside the room plan.', 'autonewshost' ), self::place_labels()[ $place ] ?? $place );
				continue;
			}
			if ( ! in_array( (string) ( $values['facing'] ?? '' ), self::FACINGS, true ) ) {
				/* translators: %s: place of the room plan. */
				$errors[] = sprintf( __( 'The place "%s" has no direction to look to.', 'autonewshost' ), self::place_labels()[ $place ] ?? $place );
			}
			if ( ! in_array( (string) ( $values['posture'] ?? '' ), self::POSTURES, true ) ) {
				/* translators: %s: place of the room plan. */
				$errors[] = sprintf( __( 'The place "%s" has no posture.', 'autonewshost' ), self::place_labels()[ $place ] ?? $place );
			}
		}
		$cameras = (array) ( $room['cameras'] ?? array() );
		// A camera list that was sent and is empty leaves the studio without a camera.
		if ( ! empty( $room['cameras_sent'] ) && ! $cameras ) {
			$errors[] = __( 'A studio needs at least one camera. Add a camera or leave the room plan as it is.', 'autonewshost' );
			return $errors;
		}
		foreach ( $cameras as $scene => $camera ) {
			$name   = (string) ( $camera['name'] ?? '' );
			$label  = '' !== $name ? $name : ( Repository::scene_labels()[ $scene ] ?? (string) $scene );
			$shot   = (string) ( $camera['shot'] ?? '' );
			if ( self::THREE_D === $shot ) {
				/* translators: %s: name of the camera. */
				$errors[] = sprintf( __( 'The camera "%s" is set to 3D, which autonewshost does not have. Choose one of the other kinds of shot.', 'autonewshost' ), $label );
				continue;
			}
			if ( ! in_array( $shot, self::SHOTS, true ) ) {
				/* translators: %s: name of the camera. */
				$errors[] = sprintf( __( 'The camera "%s" has no kind of shot.', 'autonewshost' ), $label );
			}
			$aim = (string) ( $camera['aim'] ?? '' );
			if ( '' === $aim ) {
				/* translators: %s: name of the camera. */
				$errors[] = sprintf( __( 'The camera "%s" has no target.', 'autonewshost' ), $label );
			} elseif ( ! in_array( $aim, array( self::GROUP, self::SCREEN_AIM ), true ) && ! isset( $room['places'][ $aim ] ) ) {
				/* translators: %s: name of the camera. */
				$errors[] = sprintf( __( 'The camera "%s" aims at a place that is not in the room plan.', 'autonewshost' ), $label );
			}
			if ( ! self::between( $camera['x'] ?? -1, 0.0, 1.0 ) || ! self::between( $camera['y'] ?? -1, 0.0, 1.0 ) ) {
				/* translators: %s: name of the camera. */
				$errors[] = sprintf( __( 'The camera "%s" stands outside the room plan.', 'autonewshost' ), $label );
			}
			if ( ! self::between( $camera['angle'] ?? 0, self::ANGLE_MIN, self::ANGLE_MAX ) ) {
				/* translators: 1: name of the camera, 2: smallest angle, 3: largest angle. */
				$errors[] = sprintf( __( 'The field of view of the camera "%1$s" must lie between %2$d and %3$d degrees.', 'autonewshost' ), $label, self::ANGLE_MIN, self::ANGLE_MAX );
			}
			if ( ! self::between( $camera['reach'] ?? 0, 0.1, 3.0 ) ) {
				/* translators: %s: name of the camera. */
				$errors[] = sprintf( __( 'The reach of the camera "%s" must lie between 0.1 and 3.', 'autonewshost' ), $label );
			}
			if ( ! self::between( $camera['zoom'] ?? 0, self::ZOOM_MIN, self::ZOOM_MAX ) ) {
				/* translators: 1: name of the camera, 2: smallest zoom, 3: largest zoom. */
				$errors[] = sprintf( __( 'The zoom of the camera "%1$s" must lie between %2$s and %3$s.', 'autonewshost' ), $label, (string) self::ZOOM_MIN, (string) self::ZOOM_MAX );
			}
			if ( ! self::between( $camera['layer'] ?? -1, 0.0, 1.0 ) ) {
				/* translators: %s: name of the camera. */
				$errors[] = sprintf( __( 'The layer of the camera "%s" must lie between 0 and 1.', 'autonewshost' ), $label );
			}
			$frame = (array) ( $camera['frame'] ?? array() );
			$crop  = true;
			foreach ( array( 'x', 'y', 'w', 'h' ) as $part ) {
				if ( ! self::between( $frame[ $part ] ?? -1, 0.0, 1.0 ) ) {
					$crop = false;
				}
			}
			if ( ! $crop || (float) ( $frame['w'] ?? 0 ) <= 0 || (float) ( $frame['h'] ?? 0 ) <= 0 ) {
				/* translators: %s: name of the camera. */
				$errors[] = sprintf( __( 'The crop of the camera "%s" does not lie inside the picture.', 'autonewshost' ), $label );
			}
		}
		return $errors;
	}

	/**
	 * Whether a plan was sent with a studio at all. Without it a studio keeps its plan and the
	 * empty camera list is not held against it.
	 *
	 * @param mixed $input Raw field of the studio.
	 */
	public static function sent( $input ): bool {
		return is_array( $input ) && array() !== $input;
	}

	/**
	 * The places of a template, as a plan stores them.
	 *
	 * @param string $template Key of TEMPLATES.
	 * @return array<string,array<string,mixed>>
	 */
	public static function from_template( string $template ): array {
		$places = array();
		foreach ( self::TEMPLATES[ $template ] ?? array() as $key ) {
			$places[ $key ] = self::PLACES[ $key ];
		}
		return $places;
	}

	/**
	 * The templates with their names and their places, so that the room view can put the
	 * places of a chosen template into the plan without a second request.
	 *
	 * @return array<string,array{label:string,places:array<int,array<string,mixed>>}>
	 */
	public static function template_choices(): array {
		$labels = self::template_labels();
		$names  = self::place_labels();
		$out    = array();
		foreach ( self::TEMPLATES as $key => $places ) {
			$list = array();
			foreach ( $places as $place ) {
				$list[] = array(
					'key'     => $place,
					'label'   => $names[ $place ] ?? $place,
					'x'       => (float) self::PLACES[ $place ]['x'],
					'y'       => (float) self::PLACES[ $place ]['y'],
					'facing'  => self::PLACES[ $place ]['facing'],
					'posture' => self::PLACES[ $place ]['posture'],
				);
			}
			$out[ $key ] = array(
				'label'  => $labels[ $key ] ?? $key,
				'places' => $list,
			);
		}
		return $out;
	}

	/**
	 * Translated names of the templates.
	 *
	 * @return array<string,string>
	 */
	public static function template_labels(): array {
		return array(
			'desk_one'    => __( 'One person at the desk', 'autonewshost' ),
			'desk_two'    => __( 'Two people at the desk', 'autonewshost' ),
			'standing'    => __( 'One person standing', 'autonewshost' ),
			'couch'       => __( 'Couch for two', 'autonewshost' ),
			'talk_two'    => __( 'Two armchairs facing each other', 'autonewshost' ),
			'round_three' => __( 'Round with three', 'autonewshost' ),
			'round_four'  => __( 'Round with four', 'autonewshost' ),
		);
	}

	/**
	 * Translated names of the places.
	 *
	 * @return array<string,string>
	 */
	public static function place_labels(): array {
		return array(
			'desk_centre'    => __( 'Desk, centre', 'autonewshost' ),
			'desk_left'      => __( 'Desk, left', 'autonewshost' ),
			'desk_right'     => __( 'Desk, right', 'autonewshost' ),
			'floor_centre'   => __( 'Free floor, centre', 'autonewshost' ),
			'couch_left'     => __( 'Couch, left', 'autonewshost' ),
			'couch_right'    => __( 'Couch, right', 'autonewshost' ),
			'armchair_left'  => __( 'Armchair, left', 'autonewshost' ),
			'armchair_right' => __( 'Armchair, right', 'autonewshost' ),
			'round_1'        => __( 'Round, place 1', 'autonewshost' ),
			'round_2'        => __( 'Round, place 2', 'autonewshost' ),
			'round_3'        => __( 'Round, place 3', 'autonewshost' ),
			'round_4'        => __( 'Round, place 4', 'autonewshost' ),
			'screen'         => __( 'Screen', 'autonewshost' ),
		);
	}

	/**
	 * Translated names of the kinds of shot.
	 *
	 * @return array<string,string>
	 */
	public static function shot_labels(): array {
		return array(
			self::TOTAL   => __( 'Wide shot', 'autonewshost' ),
			self::MEDIUM  => __( 'Medium shot', 'autonewshost' ),
			self::CLOSE   => __( 'Close shot', 'autonewshost' ),
			self::PAIR    => __( 'Two shot', 'autonewshost' ),
			self::SCREEN  => __( 'Screen shot', 'autonewshost' ),
			/* translators: %s: kind of shot that autonewshost does not have. */
			self::THREE_D => sprintf( __( '%s (not available)', 'autonewshost' ), '3D' ),
		);
	}

	/**
	 * Translated names of the directions a person looks to.
	 *
	 * @return array<string,string>
	 */
	public static function facing_labels(): array {
		return array(
			self::FRONT => __( 'To the front, into the camera', 'autonewshost' ),
			self::LEFT  => __( 'To the left in the picture', 'autonewshost' ),
			self::RIGHT => __( 'To the right in the picture', 'autonewshost' ),
			self::ROUND => __( 'To the others at the table', 'autonewshost' ),
		);
	}

	/**
	 * The places of a plan with their names, for the room view and the text view.
	 *
	 * @param array<string,array<string,mixed>> $places Places of the plan.
	 * @return array<string,array<string,mixed>> By place key.
	 */
	private static function described_places( array $places ): array {
		$labels = self::place_labels();
		$out    = array();
		foreach ( $places as $key => $place ) {
			$out[ $key ] = array(
				'key'     => (string) $key,
				'label'   => $labels[ $key ] ?? (string) $key,
				'x'       => (float) ( $place['x'] ?? 0 ),
				'y'       => (float) ( $place['y'] ?? 0 ),
				'facing'  => (string) ( $place['facing'] ?? self::FRONT ),
				'posture' => (string) ( $place['posture'] ?? self::SEATED ),
			);
		}
		return $out;
	}

	/**
	 * What a camera aims at, as a name.
	 *
	 * @param string                $aim    Value of the camera.
	 * @param array<string,string>  $labels Names of the places.
	 */
	private static function aim_label( string $aim, array $labels ): string {
		if ( self::GROUP === $aim ) {
			return __( 'Everybody in the room', 'autonewshost' );
		}
		if ( self::SCREEN_AIM === $aim ) {
			return __( 'The screen', 'autonewshost' );
		}
		return $labels[ $aim ] ?? $aim;
	}

	/**
	 * Where a person looks and how she or he stands, written for a model.
	 *
	 * @param string $facing  One of FACINGS.
	 * @param string $posture One of POSTURES.
	 */
	private static function facing_words( string $facing, string $posture ): string {
		$look = array(
			self::FRONT => 'looking into the camera',
			self::LEFT  => 'looking towards the left of the picture',
			self::RIGHT => 'looking towards the right of the picture',
			self::ROUND => 'turned towards the others at the table',
		);
		$stand = self::STANDING === $posture ? 'standing' : 'seated';
		return $stand . ', ' . ( $look[ $facing ] ?? $look[ self::FRONT ] );
	}

	/**
	 * A number from input: a number stays a number, anything else is 0.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function number( $value ): float {
		return is_numeric( $value ) ? self::round( (float) $value ) : 0.0;
	}

	/**
	 * A number with three decimals, so that stored plans stay readable and comparable.
	 *
	 * @param float $value Number.
	 */
	private static function round( float $value ): float {
		return round( $value, 3 );
	}

	/**
	 * A number inside its limits.
	 *
	 * @param mixed $value Raw value.
	 * @param float $min   Smallest allowed.
	 * @param float $max   Largest allowed.
	 */
	private static function between( $value, float $min, float $max ): bool {
		return is_numeric( $value ) && (float) $value >= $min && (float) $value <= $max;
	}

	/**
	 * An angle brought into -180 to 180.
	 *
	 * @param float $degrees Angle.
	 */
	private static function turn( float $degrees ): float {
		while ( $degrees > 180 ) {
			$degrees -= 360;
		}
		while ( $degrees < -180 ) {
			$degrees += 360;
		}
		return $degrees;
	}

	/**
	 * The plan of a studio as an error, for a studio that cannot keep it.
	 *
	 * @param array<string,mixed> $room Result of sanitize().
	 * @return \WP_Error|null Null when the plan is fine.
	 */
	public static function check( array $room ): ?\WP_Error {
		$errors = self::errors( $room );
		return $errors ? NewsroomGuard::invalid( $errors ) : null;
	}
}
