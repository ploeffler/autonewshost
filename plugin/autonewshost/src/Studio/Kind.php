<?php
/**
 * What kind of studio it is: a news desk, a sofa, armchairs, free floor, the open air, or a room of
 * its own description.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

defined( 'ABSPATH' ) || exit;

/**
 * The kind is stored with the studio. It decides what the camera sees in each scene, what the
 * scenes are called in the workspace, where the person is in a start picture, and which pieces of
 * the appearance can be clicked together. Everything written for a model is English and stays
 * untranslated; the names in the workspace are translated.
 *
 * A studio of the kind "news desk" is every studio that was there before the kind existed, and
 * every studio whose kind nobody has chosen: nothing about it changes.
 */
final class Kind {

	public const DESK     = 'desk';
	public const SOFA     = 'sofa';
	public const ARMCHAIR = 'armchair';
	public const STANDING = 'standing';
	public const OUTDOOR  = 'outdoor';
	public const OWN      = 'own';

	/**
	 * All kinds, in the order the assistant offers them.
	 */
	public const KINDS = array( self::DESK, self::SOFA, self::ARMCHAIR, self::STANDING, self::OUTDOOR, self::OWN );

	/**
	 * Kinds whose studio has neither a news desk nor a table.
	 */
	public const DESKLESS = array( self::SOFA, self::ARMCHAIR, self::STANDING, self::OUTDOOR, self::OWN );

	/**
	 * The room, as the first sentence of a scene prompt names it.
	 */
	private const SETTING = array(
		self::DESK     => 'an empty television news studio with a news desk',
		self::SOFA     => 'an empty television studio with a sofa and a coffee table',
		self::ARMCHAIR => 'an empty television studio with two armchairs and a low table',
		self::STANDING => 'an empty television studio without furniture and with free floor',
		self::OUTDOOR  => 'an empty outdoor location of a television news programme',
		self::OWN      => 'an empty studio of a television news programme',
	);

	/**
	 * What the camera sees in each scene, by kind. The kind "news desk" keeps the viewpoints of
	 * Scenes::VIEWPOINTS, which are the ones of every studio before this choice existed.
	 */
	private const VIEWPOINTS = array(
		self::SOFA     => array(
			'total'    => 'Wide shot of the whole empty studio from the front, slightly raised camera: the sofa, the coffee table, the screens and the lighting rig are visible.',
			'desk'     => 'Medium shot of the sofa from the front at eye level. The seat is low in the picture, with a calm wall behind it, so that one presenter can be placed on it.',
			'screen'   => 'Medium shot of the sofa from a slight angle, with one large screen on the wall behind it. The screen shows a soft abstract glow only.',
			'pair'     => 'Medium shot of a wide sofa from the front at eye level, with room for two presenters side by side.',
			'talk'     => 'Conversation corner of the studio with the sofa and the coffee table in front of it, seen at eye level, room for two people turned towards each other.',
			'round'    => 'Discussion area of the studio with a low round table and four chairs, seen from slightly above.',
			'close'    => 'Close view of the studio wall behind the sofa, strongly out of focus, calm and even, as the background for the portrait of one speaker.',
			'breaking' => 'Medium shot of the sofa from the front at eye level, with stronger contrast and red accent light, urgent but orderly.',
		),
		self::ARMCHAIR => array(
			'total'    => 'Wide shot of the whole empty studio from the front, slightly raised camera: the armchairs, the low table, the screens and the lighting rig are visible.',
			'desk'     => 'Medium shot of one empty armchair from the front at eye level, with a calm wall behind it, so that one presenter can be placed in it.',
			'screen'   => 'Medium shot of an armchair from a slight angle, with one large screen on the wall behind it. The screen shows a soft abstract glow only.',
			'pair'     => 'Medium shot of two empty armchairs standing side by side, seen from the front at eye level.',
			'talk'     => 'Conversation corner of the studio with two empty armchairs facing each other at a slight angle and a low table between them, at eye level.',
			'round'    => 'Discussion area of the studio with a low round table and four chairs, seen from slightly above.',
			'close'    => 'Close view of the studio wall behind the armchairs, strongly out of focus, calm and even, as the background for the portrait of one speaker.',
			'breaking' => 'Medium shot of one armchair from the front at eye level, with stronger contrast and red accent light, urgent but orderly.',
		),
		self::STANDING => array(
			'total'    => 'Wide shot of the whole empty studio from the front, slightly raised camera: free floor, the screens and the lighting rig are visible.',
			'desk'     => 'Medium shot of free floor in the middle of the studio from the front at eye level, with a calm wall behind it, so that one presenter can stand in front.',
			'screen'   => 'Medium shot of the studio from a slight angle, with one large screen on the wall and free floor beside it. The screen shows a soft abstract glow only.',
			'pair'     => 'Medium shot of free floor in the studio from the front at eye level, with room for two presenters side by side.',
			'talk'     => 'Free corner of the studio with nothing in it but floor and light, at eye level, room for two people turned towards each other.',
			'round'    => 'Open part of the studio seen from slightly above, with free floor where a group can stand.',
			'close'    => 'Close view of the studio wall, strongly out of focus, calm and even, as the background for the portrait of one speaker.',
			'breaking' => 'Medium shot of free floor in the studio from the front at eye level, with stronger contrast and red accent light, urgent but orderly.',
		),
		self::OUTDOOR  => array(
			'total'    => 'Wide shot of an empty outdoor location from the front, slightly raised camera: the ground, the surroundings and the lighting are visible.',
			'desk'     => 'Medium shot of an empty spot in the open air from the front at eye level, with a calm background, so that one presenter can stand in front.',
			'screen'   => 'Medium shot of the location from a slight angle, with one large screen standing on the ground beside it. The screen shows a soft abstract glow only.',
			'pair'     => 'Medium shot of the location from the front at eye level, with room for two presenters side by side.',
			'talk'     => 'Quiet spot of the location in the open air, at eye level, room for two people turned towards each other.',
			'round'    => 'Open part of the location seen from slightly above, with room for a group.',
			'close'    => 'Close view of the background of the location, strongly out of focus, calm and even, as the background for the portrait of one speaker.',
			'breaking' => 'Medium shot of the location from the front at eye level, with stronger contrast and red accent light, urgent but orderly.',
		),
		self::OWN      => array(
			'total'    => 'Wide shot of the whole empty studio from the front, slightly raised camera, showing everything the description of the studio names.',
			'desk'     => 'Medium shot of the studio from the front at eye level, with the furniture the description names low in the picture and a calm wall behind it, so that one presenter can be placed there.',
			'screen'   => 'Medium shot of the studio from a slight angle, with one large screen on the wall behind it. The screen shows a soft abstract glow only.',
			'pair'     => 'Medium shot of the studio from the front at eye level, with room for two presenters side by side.',
			'talk'     => 'Corner of the studio at eye level, room for two people turned towards each other, with the furniture the description names.',
			'round'    => 'Discussion area of the studio seen from slightly above, with the furniture the description names.',
			'close'    => 'Close view of the studio wall, strongly out of focus, calm and even, as the background for the portrait of one speaker.',
			'breaking' => 'Medium shot of the studio from the front at eye level, with stronger contrast and red accent light, urgent but orderly.',
		),
	);

	/**
	 * Pose and framing of a person in each scene, by kind, for one presenter. The kind "news desk"
	 * keeps the poses of Prompts, which are the ones of every studio before this choice existed.
	 */
	private const POSES = array(
		self::SOFA     => array(
			'total'    => 'seated on the sofa, seen from the front with much of the studio around',
			'desk'     => 'seated on the sofa, medium shot from the front, upper body and hands visible',
			'screen'   => 'seated on the sofa, medium shot, a little to the side so that the large screen stays visible',
			'pair'     => 'seated on one side of the sofa, medium shot, the other place stays empty',
			'talk'     => 'seated on the sofa, turned slightly, medium shot, the other place stays empty',
			'round'    => 'seated on the sofa, medium shot, the other places stay empty',
			'close'    => 'close view of head and shoulders, the studio behind out of focus',
			'breaking' => 'seated upright on the sofa with a serious expression, medium shot from the front',
		),
		self::ARMCHAIR => array(
			'total'    => 'seated upright in one of the armchairs, seen from the front with much of the studio around',
			'desk'     => 'seated upright in one of the armchairs, medium shot from the front, upper body and hands visible',
			'screen'   => 'seated upright in one of the armchairs, medium shot, a little to the side so that the large screen stays visible',
			'pair'     => 'seated upright in one of the armchairs, medium shot, the other armchair stays empty',
			'talk'     => 'seated upright in one of the armchairs, turned slightly, medium shot, the other armchair stays empty',
			'round'    => 'seated upright in one of the armchairs, medium shot, the other places stay empty',
			'close'    => 'close view of head and shoulders, the studio behind out of focus',
			'breaking' => 'seated upright in one of the armchairs with a serious expression, medium shot from the front',
		),
		self::STANDING => array(
			'total'    => 'standing upright, seen from the front with much of the studio around',
			'desk'     => 'standing upright, medium shot from the front, upper body and hands visible, nothing in front of the person',
			'screen'   => 'standing upright, medium shot, a little to the side so that the large screen stays visible',
			'pair'     => 'standing upright at one side of the picture, medium shot, the other half stays empty',
			'talk'     => 'standing upright, turned slightly, medium shot, the other half stays empty',
			'round'    => 'standing upright, medium shot, the other places stay empty',
			'close'    => 'close view of head and shoulders, the studio behind out of focus',
			'breaking' => 'standing upright with a serious expression, medium shot from the front',
		),
		self::OUTDOOR  => array(
			'total'    => 'standing in the open air, seen from the front with much of the location around',
			'desk'     => 'standing in the open air, medium shot from the front, upper body and hands visible, nothing in front of the person',
			'screen'   => 'standing in the open air, medium shot, a little to the side so that the large screen stays visible',
			'pair'     => 'standing in the open air at one side of the picture, medium shot, the other half stays empty',
			'talk'     => 'standing in the open air, turned slightly, medium shot, the other half stays empty',
			'round'    => 'standing in the open air, medium shot, the other places stay empty',
			'close'    => 'close view of head and shoulders, the location behind out of focus',
			'breaking' => 'standing in the open air with a serious expression, medium shot from the front',
		),
		self::OWN      => array(
			'total'    => 'placed as the description of the studio suggests, seen from the front with much of the studio around',
			'desk'     => 'placed as the description of the studio suggests, medium shot from the front, upper body and hands visible',
			'screen'   => 'placed as the description of the studio suggests, medium shot, a little to the side so that the large screen stays visible',
			'pair'     => 'placed as the description of the studio suggests, medium shot, the other place stays empty',
			'talk'     => 'placed as the description of the studio suggests, turned slightly, medium shot, the other place stays empty',
			'round'    => 'placed as the description of the studio suggests, medium shot, the other places stay empty',
			'close'    => 'close view of head and shoulders, the studio behind out of focus',
			'breaking' => 'placed as the description of the studio suggests, with a serious expression, medium shot from the front',
		),
	);

	/**
	 * The same for two presenters who are shown together: both places are taken.
	 */
	private const PAIR_POSES = array(
		self::SOFA     => array(
			'total'    => 'both seated on the sofa, seen from the front with much of the studio around',
			'desk'     => 'both seated on the sofa side by side, medium shot from the front, upper bodies and hands visible',
			'screen'   => 'both seated on the sofa side by side, medium shot, the large screen stays visible beside them',
			'pair'     => 'both seated on the sofa, one at the left place and one at the right place, medium shot from the front',
			'talk'     => 'both seated on the sofa, one on the left and one on the right, turned slightly towards each other, medium shot',
			'round'    => 'both seated on the sofa, one on the left and one on the right, medium shot',
			'close'    => 'close view of both heads and shoulders, one on the left and one on the right, the studio behind out of focus',
			'breaking' => 'both seated upright on the sofa side by side, medium shot from the front',
		),
		self::ARMCHAIR => array(
			'total'    => 'both seated in an armchair each, seen from the front with much of the studio around',
			'desk'     => 'both seated in an armchair each side by side, medium shot from the front, upper bodies and hands visible',
			'screen'   => 'both seated in an armchair each side by side, medium shot, the large screen stays visible beside them',
			'pair'     => 'both seated in an armchair each, one on the left and one on the right, medium shot from the front',
			'talk'     => 'both seated in the two armchairs, one on the left and one on the right, turned slightly towards each other, medium shot',
			'round'    => 'both seated in an armchair each, one on the left and one on the right, medium shot',
			'close'    => 'close view of both heads and shoulders, one on the left and one on the right, the studio behind out of focus',
			'breaking' => 'both seated upright in an armchair each side by side, medium shot from the front',
		),
		self::STANDING => array(
			'total'    => 'both standing, seen from the front with much of the studio around',
			'desk'     => 'both standing side by side, medium shot from the front, upper bodies and hands visible',
			'screen'   => 'both standing side by side, medium shot, the large screen stays visible beside them',
			'pair'     => 'both standing, one on the left and one on the right, medium shot from the front',
			'talk'     => 'both standing, one on the left and one on the right, turned slightly towards each other, medium shot',
			'round'    => 'both standing, one on the left and one on the right, medium shot',
			'close'    => 'close view of both heads and shoulders, one on the left and one on the right, the studio behind out of focus',
			'breaking' => 'both standing side by side with a serious expression, medium shot from the front',
		),
		self::OUTDOOR  => array(
			'total'    => 'both standing in the open air, seen from the front with much of the location around',
			'desk'     => 'both standing in the open air side by side, medium shot from the front, upper bodies and hands visible',
			'screen'   => 'both standing in the open air side by side, medium shot, the large screen stays visible beside them',
			'pair'     => 'both standing in the open air, one on the left and one on the right, medium shot from the front',
			'talk'     => 'both standing in the open air, one on the left and one on the right, turned slightly towards each other, medium shot',
			'round'    => 'both standing in the open air, one on the left and one on the right, medium shot',
			'close'    => 'close view of both heads and shoulders, one on the left and one on the right, the location behind out of focus',
			'breaking' => 'both standing in the open air side by side with a serious expression, medium shot from the front',
		),
		self::OWN      => array(
			'total'    => 'both placed as the description of the studio suggests, seen from the front with much of the studio around',
			'desk'     => 'both placed as the description of the studio suggests, medium shot from the front, upper bodies and hands visible',
			'screen'   => 'both placed as the description of the studio suggests, medium shot, the large screen stays visible beside them',
			'pair'     => 'both placed as the description of the studio suggests, one on the left and one on the right, medium shot from the front',
			'talk'     => 'both placed as the description of the studio suggests, turned slightly towards each other, medium shot',
			'round'    => 'both placed as the description of the studio suggests, medium shot',
			'close'    => 'close view of both heads and shoulders, one on the left and one on the right, the studio behind out of focus',
			'breaking' => 'both placed as the description of the studio suggests, with a serious expression, medium shot from the front',
		),
	);

	/**
	 * The appearance of the room, in pieces that can be clicked together. Every piece has a name in
	 * the workspace and its own words for the model.
	 */
	private const SUGGESTIONS = array(
		'room'       => array(
			'loft'    => array( 'Loft with large windows', 'an open loft with large windows' ),
			'hall'    => array( 'Hall with a high ceiling', 'a hall with a high ceiling' ),
			'floor'   => array( 'Open-plan office floor', 'an open-plan office floor' ),
			'classic' => array( 'Classic television studio', 'a classic television studio' ),
			'small'   => array( 'Small room', 'a small, quiet room' ),
		),
		'materials'  => array(
			'wood'     => array( 'Warm wood', 'warm wood' ),
			'concrete' => array( 'Fair-faced concrete', 'smooth fair-faced concrete' ),
			'glass'    => array( 'Glass and steel', 'glass and steel' ),
			'fabric'   => array( 'Fabric and carpet', 'fabric and carpet' ),
			'stone'    => array( 'Natural stone', 'natural stone' ),
		),
		'background' => array(
			'city'     => array( 'City at night', 'a city skyline at night behind the windows' ),
			'newsroom' => array( 'Newsroom behind glass', 'a busy newsroom behind glass' ),
			'panorama' => array( 'Wide panorama', 'a wide panorama' ),
			'wall'     => array( 'Calm wall', 'a calm, even wall' ),
			'screens'  => array( 'Wall of screens', 'a large wall of screens' ),
		),
		'time'       => array(
			'morning' => array( 'Morning', 'in the morning' ),
			'day'     => array( 'Daytime', 'in the middle of the day' ),
			'evening' => array( 'Evening', 'in the evening' ),
			'night'   => array( 'Night', 'at night' ),
			'blue'    => array( 'Blue hour', 'in the blue hour' ),
		),
		'light'      => array(
			'daylight' => array( 'Daylight', 'soft daylight' ),
			'warm'     => array( 'Warm artificial light', 'warm artificial light' ),
			'cool'     => array( 'Cool even light', 'cool, even light' ),
			'accent'   => array( 'Accent light', 'dramatic accent light' ),
			'soft'     => array( 'Soft light', 'soft diffuse light' ),
		),
	);

	/**
	 * Longest own description of the appearance.
	 */
	public const MAX_OWN = 500;

	/**
	 * Whether this is a kind the studio may have.
	 *
	 * @param string $kind Kind.
	 */
	public static function exists( string $kind ): bool {
		return in_array( $kind, self::KINDS, true );
	}

	/**
	 * The kind as it is stored, "news desk" for everything unknown or missing.
	 *
	 * @param mixed $kind Raw value.
	 */
	public static function sanitize( $kind ): string {
		$kind = is_scalar( $kind ) ? sanitize_key( (string) $kind ) : '';
		return self::exists( $kind ) ? $kind : self::DESK;
	}

	/**
	 * The kind of a studio.
	 *
	 * @param int $studio Studio, 0 for the standard studio.
	 */
	public static function of( int $studio ): string {
		return $studio > 0 ? self::sanitize( Repository::get( $studio )['kind'] ?? '' ) : self::DESK;
	}

	/**
	 * Whether the studio of this kind has a news desk.
	 *
	 * @param string $kind Kind.
	 */
	public static function has_desk( string $kind ): bool {
		return ! in_array( self::sanitize( $kind ), self::DESKLESS, true );
	}

	/**
	 * The kinds with their names, for the assistant.
	 *
	 * @return array<string,string> Kind => translated name.
	 */
	public static function catalogue(): array {
		return array(
			self::DESK     => __( 'News desk', 'autonewshost' ),
			self::SOFA     => __( 'Sofa and coffee table', 'autonewshost' ),
			self::ARMCHAIR => __( 'Armchairs', 'autonewshost' ),
			self::STANDING => __( 'Standing, without furniture', 'autonewshost' ),
			self::OUTDOOR  => __( 'Out in the open', 'autonewshost' ),
			self::OWN      => __( 'A room of its own description', 'autonewshost' ),
		);
	}

	/**
	 * What the first sentence of every scene prompt says the room is.
	 *
	 * @param string $kind Kind.
	 */
	public static function setting( string $kind ): string {
		return self::SETTING[ self::sanitize( $kind ) ];
	}

	/**
	 * The viewpoints of a kind, by scene.
	 *
	 * @param string $kind Kind.
	 * @return array<string,string>
	 */
	public static function viewpoints( string $kind ): array {
		$kind = self::sanitize( $kind );
		return self::VIEWPOINTS[ $kind ] ?? Scenes::VIEWPOINTS;
	}

	/**
	 * Pose and framing of one person in a scene; empty for the kind "news desk", which keeps the
	 * poses of Prompts.
	 *
	 * @param string $kind  Kind.
	 * @param string $scene Scene.
	 * @param bool   $pair  Whether two presenters are in the picture.
	 */
	public static function pose( string $kind, string $scene, bool $pair = false ): string {
		$kind = self::sanitize( $kind );
		if ( self::DESK === $kind ) {
			return '';
		}
		$poses = $pair ? self::PAIR_POSES[ $kind ] : self::POSES[ $kind ];
		return (string) ( $poses[ $scene ] ?? $poses['desk'] );
	}

	/**
	 * The names of the scenes in the workspace, as this kind of studio shows them.
	 *
	 * @param string $kind Kind.
	 * @return array<string,string>
	 */
	public static function labels( string $kind ): array {
		$kind = self::sanitize( $kind );
		if ( self::DESK === $kind ) {
			return Repository::scene_labels();
		}
		$labels = Repository::scene_labels();
		$own    = array(
			self::SOFA     => array(
				'desk'   => __( 'Moderation on the sofa', 'autonewshost' ),
				'screen' => __( 'Sofa with screen', 'autonewshost' ),
				'pair'   => __( 'Sofa for two', 'autonewshost' ),
				'talk'   => __( 'Conversation on the sofa', 'autonewshost' ),
			),
			self::ARMCHAIR => array(
				'desk'   => __( 'Moderation in an armchair', 'autonewshost' ),
				'screen' => __( 'Armchair with screen', 'autonewshost' ),
				'pair'   => __( 'Two armchairs', 'autonewshost' ),
				'talk'   => __( 'Conversation in armchairs', 'autonewshost' ),
			),
			self::STANDING => array(
				'desk'   => __( 'Moderation standing', 'autonewshost' ),
				'screen' => __( 'Standing, with screen', 'autonewshost' ),
				'pair'   => __( 'Two, standing', 'autonewshost' ),
				'talk'   => __( 'Conversation, standing', 'autonewshost' ),
			),
			self::OUTDOOR  => array(
				'desk'   => __( 'Moderation outside', 'autonewshost' ),
				'screen' => __( 'Outside, with screen', 'autonewshost' ),
				'pair'   => __( 'Two, outside', 'autonewshost' ),
				'talk'   => __( 'Conversation outside', 'autonewshost' ),
			),
		);
		return array_merge( $labels, $own[ $kind ] ?? array() );
	}

	/**
	 * One sentence per scene, so that a picture can be put where it belongs.
	 *
	 * @param string $kind Kind.
	 * @return array<string,string>
	 */
	public static function hints( string $kind ): array {
		$kind  = self::sanitize( $kind );
		$hints = array(
			'total'    => __( 'Camera from the front, slightly raised: the whole room.', 'autonewshost' ),
			'desk'     => __( 'Camera at eye level: one person presents.', 'autonewshost' ),
			'screen'   => __( 'Camera a little to the side: the large screen stays visible.', 'autonewshost' ),
			'pair'     => __( 'Camera at eye level: room for two side by side.', 'autonewshost' ),
			'talk'     => __( 'Camera at eye level: two people turned towards each other.', 'autonewshost' ),
			'round'    => __( 'Camera slightly raised: a whole round of people.', 'autonewshost' ),
			'close'    => __( 'Close view: only the background, out of focus.', 'autonewshost' ),
			'breaking' => __( 'Camera at eye level, stronger contrast, red accent light.', 'autonewshost' ),
		);
		if ( self::has_desk( $kind ) ) {
			return $hints;
		}
		$hints['desk']  = __( 'Camera at eye level: one person presents, without a desk.', 'autonewshost' );
		$hints['round'] = __( 'Camera slightly raised: a whole group, without a desk.', 'autonewshost' );
		return $hints;
	}

	/**
	 * The appearance of the room, in pieces that can be clicked together.
	 *
	 * @return array<string,array<string,array{label:string,text:string}>>
	 */
	public static function suggestions(): array {
		$all = array();
		foreach ( self::SUGGESTIONS as $field => $pieces ) {
			$all[ $field ] = array();
			foreach ( $pieces as $key => list( $label, $text ) ) {
				$all[ $field ][ $key ] = array(
					'label' => $label,
					'text'  => $text,
				);
			}
		}
		return $all;
	}

	/**
	 * The names of the pieces of the appearance, for the form.
	 *
	 * @return array<string,string>
	 */
	public static function fields(): array {
		return array(
			'room'       => __( 'Room', 'autonewshost' ),
			'materials'  => __( 'Materials', 'autonewshost' ),
			'background' => __( 'Background', 'autonewshost' ),
			'time'       => __( 'Time of day', 'autonewshost' ),
			'light'      => __( 'Light', 'autonewshost' ),
		);
	}

	/**
	 * Brings the chosen pieces into a shape that can be stored.
	 *
	 * @param mixed $input Raw value of `look`.
	 * @return array<string,string> Keys of fields(), empty for nothing chosen.
	 */
	public static function look( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$look  = array();
		foreach ( array_keys( self::SUGGESTIONS ) as $field ) {
			$key = is_scalar( $input[ $field ] ?? null ) ? sanitize_key( (string) $input[ $field ] ) : '';
			if ( isset( self::SUGGESTIONS[ $field ][ $key ] ) ) {
				$look[ $field ] = $key;
			}
		}
		$own = is_scalar( $input['own'] ?? null ) ? sanitize_textarea_field( (string) $input['own'] ) : '';
		$own = mb_substr( trim( $own ), 0, self::MAX_OWN );
		if ( '' !== $own ) {
			$look['own'] = $own;
		}
		return $look;
	}

	/**
	 * The appearance as a model reads it, empty when nothing was chosen.
	 *
	 * @param array<string,string> $look Result of look().
	 */
	public static function appearance( array $look ): string {
		$look  = self::look( $look );
		$piece = static fn( string $field ): string => isset( self::SUGGESTIONS[ $field ][ $look[ $field ] ?? '' ] ) ? self::SUGGESTIONS[ $field ][ $look[ $field ] ][1] : '';
		$parts = array(
			'room'       => '' === $piece( 'room' ) ? '' : 'The room is ' . $piece( 'room' ) . '.',
			'materials'  => '' === $piece( 'materials' ) ? '' : 'Materials: ' . $piece( 'materials' ) . '.',
			'background' => '' === $piece( 'background' ) ? '' : 'Behind it: ' . $piece( 'background' ) . '.',
			'time'       => '' === $piece( 'time' ) ? '' : 'The scene takes place ' . $piece( 'time' ) . '.',
			'light'      => '' === $piece( 'light' ) ? '' : 'Light: ' . $piece( 'light' ) . '.',
			'own'        => '' === (string) ( $look['own'] ?? '' ) ? '' : rtrim( (string) $look['own'], '.' ) . '.',
		);
		return implode( ' ', array_filter( $parts ) );
	}
}
