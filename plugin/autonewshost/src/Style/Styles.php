<?php
/**
 * The library of visual styles for shows and presenters.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Reads data/stile.json. A style only says how something is drawn or filmed; it names no work, studio,
 * brand or character. Not to be confused with the station style (Store).
 *
 * Every entry has: id, name, scene and figure (each with `text` for the prompt and `word`, which
 * stands where a prompt would otherwise say "photorealistic"), image (file in assets/style-library/),
 * alt and note. Scene and figure are separate, because a presenter can have another style than the show.
 *
 * A show and a presenter store a look: `style` (id, OWN or empty for none) and `style_text` (only for OWN).
 */
final class Styles {

	public const SCHEMA = 1;

	/**
	 * Instead of an id: a style in the user's own words.
	 */
	public const OWN = 'own';

	/**
	 * Longest text of an own style.
	 */
	public const MAX_TEXT = 500;

	/**
	 * What prompts say without a style.
	 */
	public const REAL = 'photorealistic';

	/**
	 * The same for an own style: its text says the rest.
	 */
	private const OWN_WORD = 'custom style';

	private const ID_PATTERN = '/^[a-z0-9][a-z0-9-]{0,63}$/';

	/**
	 * The file, decoded and checked.
	 *
	 * @var array<string,array<string,mixed>>|null
	 */
	private static ?array $all = null;

	/**
	 * Every valid style, in the order of the file.
	 *
	 * @return array<string,array{id:string,name:string,scene:array{text:string,word:string},figure:array{text:string,word:string},image:string,alt:string,note:string}> By id.
	 */
	public static function all(): array {
		if ( null === self::$all ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of the plugin.
			$json      = is_readable( self::file() ) ? (string) file_get_contents( self::file() ) : '';
			self::$all = self::parse( json_decode( $json, true ) );
		}
		return self::$all;
	}

	/**
	 * Path of the file.
	 */
	public static function file(): string {
		return ANH_DIR . 'data/stile.json';
	}

	/**
	 * The styles for a selection, in the language of the user. "None" and OWN are not among them.
	 *
	 * @return array<int,array{id:string,name:string,image:string,alt:string,note:string}> `image` is an address.
	 */
	public static function choices(): array {
		$labels = self::labels();
		$list   = array();
		foreach ( self::all() as $id => $style ) {
			$list[] = array(
				'id'    => $id,
				'name'  => $labels[ $id ]['name'] ?? $style['name'],
				'image' => plugins_url( 'assets/style-library/' . $style['image'], ANH_FILE ),
				'alt'   => $labels[ $id ]['alt'] ?? $style['alt'],
				'note'  => $labels[ $id ]['note'] ?? $style['note'],
			);
		}
		return $list;
	}

	/**
	 * A look as it is stored. An unknown id and an own style without a text count as no style.
	 *
	 * @param mixed $style Id, OWN or empty.
	 * @param mixed $text  Text of an own style.
	 * @return array{style:string,style_text:string}
	 */
	public static function sanitize( $style, $text = '' ): array {
		$style = is_string( $style ) ? $style : '';
		$text  = self::OWN === $style && is_scalar( $text ) ? trim( mb_substr( sanitize_text_field( (string) $text ), 0, self::MAX_TEXT ) ) : '';
		if ( self::OWN === $style ? '' === $text : ( '' !== $style && ! isset( self::all()[ $style ] ) ) ) {
			$style = '';
		}
		return array(
			'style'      => $style,
			'style_text' => $text,
		);
	}

	/**
	 * The texts of a look for the prompt.
	 *
	 * @param array<string,mixed> $look Has `style` and `style_text`, such as a show or the result of Presenters::style().
	 * @return array{scene:string,figure:string} Empty without a style.
	 */
	public static function texts( array $look ): array {
		$look  = self::sanitize( $look['style'] ?? '', $look['style_text'] ?? '' );
		$style = self::all()[ $look['style'] ] ?? array();
		return array(
			'scene'  => $style['scene']['text'] ?? $look['style_text'],
			'figure' => $style['figure']['text'] ?? $look['style_text'],
		);
	}

	/**
	 * What a prompt says instead of "photorealistic", as in "Make one … picture". Without a style
	 * it is that very word.
	 *
	 * For a picture of a person alone, where the surroundings are to match, pass their look twice.
	 *
	 * @param array<string,mixed> $show   Look of the show, for the scene and for a person without a style.
	 * @param array<string,mixed> $person Look of the person.
	 */
	public static function word( array $show, array $person = array() ): string {
		$scene  = self::word_of( $show, 'scene' );
		$figure = self::word_of( $person, 'figure' );
		$figure = '' === $figure ? self::word_of( $show, 'figure' ) : $figure;
		$scene  = '' === $scene ? self::REAL : $scene;
		$figure = '' === $figure ? self::REAL : $figure;
		return $scene === $figure ? $scene : sprintf( 'mixed-media (person: %1$s; surroundings: %2$s)', $figure, $scene );
	}

	/**
	 * Word of one side of a look.
	 *
	 * @param array<string,mixed> $look Look.
	 * @param string              $side scene or figure.
	 * @return string Empty without a style.
	 */
	private static function word_of( array $look, string $side ): string {
		$id = self::sanitize( $look['style'] ?? '', $look['style_text'] ?? '' )['style'];
		return self::OWN === $id ? self::OWN_WORD : ( self::all()[ $id ][ $side ]['word'] ?? '' );
	}

	/**
	 * The valid styles of decoded data; everything else is left out.
	 *
	 * @param mixed $data Decoded file.
	 * @return array<string,array<string,mixed>> By id.
	 */
	public static function parse( $data ): array {
		$all = array();
		if ( ! is_array( $data ) || self::SCHEMA !== ( $data['schema'] ?? null ) || ! is_array( $data['styles'] ?? null ) ) {
			return $all;
		}
		foreach ( $data['styles'] as $style ) {
			if ( ! self::errors( $style ) && ! isset( $all[ $style['id'] ] ) ) {
				$all[ $style['id'] ] = $style;
			}
		}
		return $all;
	}

	/**
	 * Errors of one style.
	 *
	 * @param mixed $style Style from the file.
	 * @return string[] Names of the wrong fields, empty when valid.
	 */
	public static function errors( $style ): array {
		if ( ! is_array( $style ) ) {
			return array( 'style' );
		}
		$filled = static fn( $value ): bool => is_string( $value ) && '' !== trim( $value );
		$errors = array();
		if ( ! $filled( $style['id'] ?? null ) || ! preg_match( self::ID_PATTERN, $style['id'] ) || self::OWN === $style['id'] ) {
			$errors[] = 'id';
		}
		foreach ( array( 'name', 'alt' ) as $key ) {
			if ( ! $filled( $style[ $key ] ?? null ) ) {
				$errors[] = $key;
			}
		}
		foreach ( array( 'scene', 'figure' ) as $side ) {
			foreach ( array( 'text', 'word' ) as $key ) {
				$value = is_array( $style[ $side ] ?? null ) ? $style[ $side ][ $key ] ?? null : null;
				if ( ! $filled( $value ) || mb_strlen( $value ) > Prompt::MAX_LENGTH ) {
					$errors[] = $side . '.' . $key;
				}
			}
		}
		if ( ! is_string( $style['image'] ?? null ) || ! preg_match( '/^[a-z0-9-]+\.webp$/', $style['image'] ) ) {
			$errors[] = 'image';
		}
		if ( ! is_string( $style['note'] ?? null ) ) {
			$errors[] = 'note';
		}
		return $errors;
	}

	/**
	 * The texts of the file that users read, for the translation. StylesTest compares both.
	 *
	 * @return array<string,array{name:string,alt:string,note?:string}> By id.
	 */
	private static function labels(): array {
		return array(
			'cinema'                => array(
				'name' => __( 'Cinema film', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “Cinema film”: a fictional reporter with a microphone by a river with an arched bridge.', 'autonewshost' ),
			),
			'nature'                => array(
				'name' => __( 'Nature documentary', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “Nature documentary”: a fictional reporter with a microphone by a river with an arched bridge.', 'autonewshost' ),
			),
			'grainy-film'           => array(
				'name' => __( 'Grainy retro film', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “Grainy retro film”: a fictional reporter with a microphone by a river with an arched bridge.', 'autonewshost' ),
			),
			'video-game'            => array(
				'name' => __( 'Computer game, science fiction', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “Computer game, science fiction”: a fictional reporter with a microphone by a river with an arched bridge.', 'autonewshost' ),
			),
			'japanese-animation'    => array(
				'name' => __( 'Japanese animation', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “Japanese animation”: a fictional reporter with a microphone by a river with an arched bridge.', 'autonewshost' ),
			),
			'black-white-comic'     => array(
				'name' => __( 'Comic in black and white', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “Comic in black and white”: a fictional reporter with a microphone by a river with an arched bridge.', 'autonewshost' ),
			),
			'flat-graphic'          => array(
				'name' => __( 'Flat graphic', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “Flat graphic”: a fictional reporter with a microphone by a river with an arched bridge.', 'autonewshost' ),
			),
			'wooden-figure'         => array(
				'name' => __( 'Wooden figure, stop motion', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “Wooden figure, stop motion”: a wooden figure with a microphone by a river with an arched bridge.', 'autonewshost' ),
				'note' => __( 'This figure has no face: the lips do not move, only the head moves slightly along.', 'autonewshost' ),
			),
			'storybook-cartoon'     => array(
				'name' => __( 'Storybook cartoon', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “Storybook cartoon”: a fictional reporter with a microphone by a river with an arched bridge.', 'autonewshost' ),
			),
			'cartoon-in-real-scene' => array(
				'name' => __( 'Cartoon figure in front of a real background', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “Cartoon figure in front of a real background”: a fictional reporter with a microphone by a river with an arched bridge.', 'autonewshost' ),
			),
			'seventies-cartoon'     => array(
				'name' => __( 'Cartoon of the 1970s', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “Cartoon of the 1970s”: a fictional reporter with a microphone by a river with an arched bridge.', 'autonewshost' ),
			),
			'sunny-3d'              => array(
				'name' => __( '3D children\'s film, sunny', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “3D children\'s film, sunny”: a fictional reporter with a microphone by a river with an arched bridge.', 'autonewshost' ),
			),
			'white-lines'           => array(
				'name' => __( 'White line drawing', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “White line drawing”: a fictional reporter with a microphone by a river with an arched bridge.', 'autonewshost' ),
			),
			'animated-3d'           => array(
				'name' => __( '3D animated film', 'autonewshost' ),
				'alt'  => __( 'AI-generated example of the style “3D animated film”: a fictional reporter with a microphone by a river with an arched bridge.', 'autonewshost' ),
			),
		);
	}
}
