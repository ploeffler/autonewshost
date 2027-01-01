<?php
/**
 * Prompts of the assistant "Create anchor".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Fal\Loras;
use Autonewshost\Style\Layers;
use Autonewshost\Style\Prompt;
use Autonewshost\Style\Styles;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the texts for the kinds of pictures from the fields of a draft. A person can
 * replace each text; the style of the station and the ban on real people are added anyway.
 */
final class Prompts {

	/** One picture with several proposals. */
	public const OVERVIEW = 'overview';

	/** One proposal worked out as a picture of its own. */
	public const PORTRAIT = 'portrait';

	/** The same person in other clothes. */
	public const OUTFIT = 'outfit';

	/** Proposals from the LoRA of the person, each a picture of its own. */
	public const LORA = 'lora';

	/** One picture with further views of the chosen person, for the digital figure. */
	public const VIEWS = 'views';

	public const KINDS = array( self::OVERVIEW, self::PORTRAIT, self::OUTFIT, self::LORA, self::VIEWS );

	/**
	 * Whether a picture of this kind shows several panels and is never a person on its own.
	 *
	 * @param string $kind Kind.
	 */
	public static function is_sheet( string $kind ): bool {
		return in_array( $kind, array( self::OVERVIEW, self::VIEWS ), true );
	}

	/**
	 * Fields that describe the person.
	 */
	public const FIELDS = array( 'age', 'looks', 'hair', 'clothing', 'expression', 'light', 'outfit' );

	/**
	 * Longest text of a field, and of a whole prompt of one's own.
	 */
	public const MAX_FIELD  = 200;
	public const MAX_PROMPT = 2000;

	/**
	 * Added to every prompt, also to changed ones.
	 */
	public const INVENTED = 'The person is invented. Not resembling any real person.';

	/**
	 * What the proposals differ in; everything else comes from the fields.
	 */
	private const PROPOSALS = array(
		'a narrow face with fine features',
		'a round face with soft features',
		'an angular face with strong eyebrows',
		'an oval face with freckles',
	);

	/**
	 * Clothes with a lapel. On others a small microphone looks like a logo.
	 */
	private const LAPEL = '/blazer|jacket|suit\b|tuxedo|sakko|anzug|jackett|kostüm/iu';

	/**
	 * Columns and rows of an overview.
	 *
	 * @param int $panels 3 or 4.
	 * @return array{0:int,1:int}
	 */
	public static function grid( int $panels ): array {
		return 3 === $panels ? array( 3, 1 ) : array( 2, 2 );
	}

	/**
	 * The text for one kind of picture, as built from the fields.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param string              $kind  One of KINDS.
	 */
	public static function built( array $draft, string $kind ): string {
		$fields = array_map( static fn( $text ): string => rtrim( (string) $text, " .,;\t\n" ), $draft['fields'] );
		if ( self::OUTFIT === $kind ) {
			return self::outfit( (string) ( $fields['outfit'] ?? '' ), self::styled( $draft ) );
		}
		if ( self::VIEWS === $kind ) {
			return 'One image divided into 3 equal panels side by side in one row with thin plain borders. '
				. 'Every panel shows exactly the same person as in the attached picture: same face, hair, clothes, build and visual style. '
				. '1) head and shoulders from the front; 2) head and shoulders from the side, in profile; 3) the whole figure standing, from head to feet, facing the camera. '
				. 'Plain neutral background, the same light in every panel, mouth closed. No text, no numbers, no logos, no other people.';
		}
		$person = self::person( $draft, $fields );
		if ( self::LORA === $kind ) {
			return $person; // What the person looks like is in the LoRA; the fields add to it.
		}
		if ( self::PORTRAIT === $kind ) {
			return 'Use the person in the attached picture: same face, facial features, hair and clothing. Make one new, complete picture of this person alone, without borders or panels. '
				. ( self::styled( $draft ) ? 'Show the person in the visual style given below, even if the attached picture looks different. ' : '' ) . $person;
		}
		$count = (int) ( $fields['panels'] ?? 4 );
		$count = 3 === $count ? 3 : 4;
		$list  = array();
		foreach ( array_slice( self::PROPOSALS, 0, $count ) as $i => $proposal ) {
			$list[] = ( $i + 1 ) . ') ' . $proposal;
		}
		return 'One image divided into ' . $count . ' equal panels in a clean grid with thin plain borders, ' . ( 3 === $count ? 'side by side in one row' : 'two rows of two' ) . '. '
			. 'Each panel shows a different proposal, a different person with: ' . implode( '; ', $list ) . '. '
			. 'Same camera height and framing in every panel. No text, no numbers, no logos. In every panel: ' . $person;
	}

	/**
	 * The text that changes only the clothes of a person, from a description of them.
	 *
	 * @param string $outfit Description of the clothes; empty for a plain default.
	 * @param bool   $styled Whether the person has a visual style of their own, which stays.
	 */
	public static function outfit( string $outfit, bool $styled = false ): string {
		$keep = $styled
			// The picture has its style already; naming one would change more than the clothes.
			? 'Keep everything else exactly as in the source picture: same visual style, face,'
			: 'Keep everything else exactly as in the source photo: same face,';
		return 'Change only this person\'s outfit to ' . ( '' === $outfit ? 'a dark blue blazer over a white shirt' : $outfit ) . '. '
			. ( '' === $outfit || self::lapel( $outfit ) ? 'Keep the lapel microphone if there is one. ' : '' )
			. $keep . ' facial features, hair, expression, gaze into the camera, pose, desk, background, framing and lighting.' . ( $styled ? '' : ' Photorealistic.' );
	}

	/**
	 * Whether a description names clothes with a lapel. On others a small microphone looks like a logo.
	 *
	 * @param string $text Description of the clothes.
	 */
	public static function lapel( string $text ): bool {
		return 1 === preg_match( self::LAPEL, $text );
	}

	/**
	 * Whether the person of a draft has a visual style of their own.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	private static function styled( array $draft ): bool {
		return '' !== Draft::look( $draft )['style'];
	}

	/**
	 * The person and the picture around them. With a visual style, light and lens are left to it,
	 * unless somebody has chosen the light.
	 *
	 * @param array<string,mixed>  $draft  Draft.
	 * @param array<string,string> $fields Fields.
	 */
	private static function person( array $draft, array $fields ): string {
		$looks    = array_filter( array( 'fictional news anchor', $fields['age'] ?? '', $fields['looks'] ?? '', $fields['hair'] ?? '' ) );
		$clothing = $fields['clothing'] ?? '';
		$station  = Layers::of( (int) $draft['newsroom_id'] )[ Prompt::STATION ] ?? array();
		$place    = empty( $station['imagery'] ) ? 'a modern news desk in a neutral blue newsroom' : 'a news desk in a studio in the visual language described below';
		$look     = Draft::look( $draft );
		$light    = $fields['light'] ?? '';
		$manner   = self::styled( $draft )
			? ( '' === $light ? '' : $light . ', ' ) . Styles::word( $look, $look )
			: ( $light ?: 'soft studio broadcast lighting' ) . ', 85mm lens, ' . Styles::REAL;
		return 'Medium close-up portrait of a ' . implode( ', ', $looks ) . '. '
			. ( '' === $clothing ? '' : 'Wearing ' . $clothing . ( preg_match( self::LAPEL, $clothing ) ? ', small black lapel microphone' : '' ) . '. ' )
			. 'Sitting at ' . $place . ', the background softly out of focus. '
			. ucfirst( ( $fields['expression'] ?? '' ) ?: 'friendly, confident expression' ) . ', mouth closed, looking directly into the camera, face fully visible and evenly lit. '
			. ucfirst( $manner ) . ', sharp focus. No text, no logos, no other people.';
	}

	/**
	 * Text to copy for another service: the person in the three views an import knows, packed into
	 * one ZIP. Written for a model, so not translated.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	public static function import_text( array $draft ): string {
		$fields  = array_map( static fn( $text ): string => trim( (string) $text ), $draft['fields'] );
		$looks   = array_filter( array( 'fictional news anchor', $fields['age'] ?? '', $fields['looks'] ?? '', $fields['hair'] ?? '' ) );
		$clothes = trim( (string) ( $fields['clothing'] ?? '' ) );
		return 'Make three pictures of one invented person: ' . implode( ', ', $looks ) . '. '
			. ( '' === $clothes ? '' : 'Wearing ' . $clothes . '. ' )
			. ucfirst( ( $fields['expression'] ?? '' ) ?: 'friendly, confident expression' ) . ', mouth closed, face fully visible, looking into the camera. '
			. 'Plain, even background and the same light in all three pictures. The same person with the same face, hair and clothes in every picture. '
			. '1) from the front, head and shoulders; 2) half profile, looking to the side; 3) the whole person standing, from head to feet. '
			. 'No text, no logos, no other people. '
			. 'Then put the three pictures into one ZIP file and name them front.png, side.png and full.png. '
			. self::INVENTED;
	}

	/**
	 * The description of the looks to store with the person, from the fields.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	public static function appearance( array $draft ): string {
		return implode( ', ', array_filter( array_map( static fn( string $field ): string => trim( (string) ( $draft['fields'][ $field ] ?? '' ) ), array( 'age', 'looks', 'hair', 'clothing' ) ) ) );
	}

	/**
	 * The text of a draft for one kind: the person's own one, else the built one.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param string              $kind  One of KINDS.
	 */
	public static function text( array $draft, string $kind ): string {
		$own = (string) ( $draft['prompts'][ $kind ] ?? '' );
		return '' === $own ? self::built( $draft, $kind ) : $own;
	}

	/**
	 * The whole prompt with its parts, to be stored with the picture.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @param string              $kind  One of KINDS.
	 * @return array<string,mixed> As from Prompt::snapshot().
	 */
	public static function snapshot( array $draft, string $kind ): array {
		$fields = $draft['fields'];
		$layers = Layers::of( (int) $draft['newsroom_id'] );
		if ( self::VIEWS === $kind || self::OUTFIT === $kind ) {
			// Everything but the clothes stays as in the picture, so the rest of the style must not change it.
			$layers = array( Prompt::STATION => array_intersect_key( $layers[ Prompt::STATION ] ?? array(), array_flip( array( 'rules', Prompt::BANS, 'version' ) ) ) );
			$own    = self::OUTFIT === $kind ? array( 'clothing' => $fields['outfit'] ?? '' ) : array();
		} else {
			$layers[ Prompt::PERSON ] = array_filter( array( 'style_figure' => Styles::texts( Draft::look( $draft ) )['figure'] ) );

			$own = array(
				'clothing' => $fields['clothing'] ?? '',
				'lighting' => $fields['light'] ?? '',
				'framing'  => 'medium close-up of one person at the desk',
			);
		}
		$style = Prompt::snapshot( array_filter( $layers ) + array( Prompt::EPISODE => array_filter( $own ) ) );
		array_unshift( $style['parts'], self::part( 'task', self::text( $draft, $kind ) ) );
		$trigger = self::LORA === $kind ? (string) ( Loras::get( Lora::of_draft( $draft ) )['trigger'] ?? '' ) : '';
		if ( '' !== $trigger ) {
			array_unshift( $style['parts'], self::part( 'trigger', $trigger ) );
		}
		$style['parts'][] = self::part( 'invented', self::INVENTED );
		$style['text']    = implode( "\n", array_column( $style['parts'], 'line' ) );
		return $style;
	}

	/**
	 * One part of the plugin.
	 *
	 * @param string $field Name.
	 * @param string $text  Text.
	 * @return array{level:string,field:string,text:string,line:string,replaces:string[]}
	 */
	private static function part( string $field, string $text ): array {
		return array(
			'level'    => Prompt::PLUGIN,
			'field'    => $field,
			'text'     => $text,
			'line'     => $text,
			'replaces' => array(),
		);
	}
}
