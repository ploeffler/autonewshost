<?php
/**
 * Show templates: what a show contains and how it is released.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Show;

use Autonewshost\Special\Link;
use Autonewshost\Special\Migration;
use Autonewshost\Special\Repository;
use Autonewshost\Style\Styles;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes show templates (post type `anh_show`, all fields in one meta entry).
 *
 * Callers check capability and nonce before save().
 */
final class Template {

	public const META = '_anh_show';

	/**
	 * Field of a show that names its specialist editor; empty for a show with news.
	 */
	public const FIELD_EDITOR = 'special_editor';

	/**
	 * Lowest rating a show can ask for, by rank. Keys are Cross-Source Fact Check ratings.
	 */
	public const MIN_RATINGS = array(
		'single'   => 1,
		'multiple' => 2,
		'official' => 3,
	);

	/**
	 * Longest text of one announcement of the station.
	 */
	public const ANNOUNCEMENT_LENGTH = 300;

	public const APPROVALS = array( 'auto', 'auto_rules', 'human_draft', 'human_required' );

	public const CHANNELS = array( 'website', 'feed', 'telegram', 'social' );

	/**
	 * Value of every field of a new template.
	 *
	 * 0 or an empty string means "take it from the format or the newsroom", empty `sections`
	 * means all sections of the newsroom. `focus` is the slug of a focus topic, for formats about one.
	 * `style` is an id of Style\Styles or Styles::OWN, then `style_text` has the description; empty means none.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'title'                 => '',
			'newsroom_id'           => 0,
			'format'                => 'main',
			// The specialist editor of a show type without news, 0 for none.
			'special_editor'        => 0,
			// For the format "analysis": "analysis" of the AI or "comment" of a named person.
			'commentary'            => 'analysis',
			'comment_author'        => '',
			// Whether the show tells one such block as a section after its stories (Formats::commentary()).
			'commentary_section'    => false,
			// With two presenters, one of Together::MODES.
			'together'              => Together::ALTERNATE,
			'length'                => 0,
			'max_items'             => 0,
			'sections'              => array(),
			'focus'                 => '',
			'blocked_sources'       => array(),
			'blocked_terms'         => array(),
			'min_rating'            => 'multiple',
			'include_contradictory' => false,
			'include_unverifiable'  => false,
			'language'              => '',
			'studio_id'             => 0,
			'schedule_id'           => 0,
			'approval'              => 'auto_rules',
			'channels'              => array( 'website' ),
			'style'                 => '',
			'style_text'            => '',
			// Announcement of the station before and after each episode, off unless chosen.
			'announcement'          => false,
			'announcement_opening'  => '',
			'announcement_closing'  => '',
		);
	}

	/**
	 * Value of every field of a new template of a format.
	 *
	 * @param string $format Format id.
	 * @return array<string,mixed>
	 */
	public static function defaults_for( string $format ): array {
		return array_merge( self::defaults(), Formats::load()[ $format ]['defaults'] ?? array() );
	}

	/**
	 * One template, `id` included.
	 *
	 * @param int $id Post id.
	 * @return array<string,mixed> Empty when there is no such show.
	 */
	public static function get( int $id ): array {
		$post = get_post( $id );
		if ( ! $post || PostType::NAME !== $post->post_type || 'trash' === $post->post_status ) {
			return array();
		}
		$meta = get_post_meta( $id, self::META, true );
		$data = array_merge( self::defaults(), is_array( $meta ) ? $meta : array() );
		return array_merge(
			$data,
			Styles::sanitize( $data['style'], $data['style_text'] ),
			array(
				'id'    => $id,
				'title' => $post->post_title,
			)
		);
	}

	/**
	 * Sanitises, checks and stores a template.
	 *
	 * @param array<string,mixed> $data Fields as in defaults().
	 * @param int                 $id   Existing show, 0 for a new one.
	 * @return int|\WP_Error Post id.
	 */
	public static function save( array $data, int $id = 0 ) {
		$given                      = array_key_exists( self::FIELD_EDITOR, $data ) ? max( 0, (int) $data[ self::FIELD_EDITOR ] ) : null;
		$stored                     = $id ? max( 0, (int) ( self::get( $id )[ self::FIELD_EDITOR ] ?? 0 ) ) : 0;
		$data                       = self::sanitize( $data );
		$data[ self::FIELD_EDITOR ] = self::editor( $data, $given, $stored );
		$errors                     = self::validate( $data );
		if ( $id && ! self::get( $id ) ) {
			$errors[] = __( 'This show does not exist.', 'autonewshost' );
		}
		if ( $errors ) {
			return new \WP_Error( 'anh_show_invalid', implode( ' ', $errors ), $errors );
		}
		$post = array(
			'post_type'   => PostType::NAME,
			'post_status' => 'publish',
			'post_title'  => $data['title'],
		);
		if ( $id ) {
			// wp_update_post() keeps the date, which tells the tick since when the show exists.
			$post['ID'] = $id;
			$saved      = wp_update_post( wp_slash( $post ), true );
		} else {
			$saved = wp_insert_post( wp_slash( $post ), true );
		}
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		unset( $data['title'] );
		update_post_meta( $saved, self::META, wp_slash( $data ) );
		// A show type without news names its specialist editor; a show that names none gets one.
		Migration::for_show( (int) $saved );
		return $saved;
	}

	/**
	 * The editor a saved show names. One taken over from the stored show falls away when the show
	 * type or the newsroom changed, so that Migration::for_show() brings a fitting one; a chosen
	 * editor stays even when it does not fit, so that validate() reports it. A show whose editor is
	 * gone counts as one without an editor.
	 *
	 * @param array<string,mixed> $data   Sanitised fields.
	 * @param int|null            $given  Editor from the input, null when the input names none.
	 * @param int                 $stored Editor of the stored show, 0 for a new one.
	 */
	private static function editor( array $data, ?int $given, int $stored ): int {
		$editor = null === $given ? $stored : $given;
		if ( $editor < 1 || ! Repository::get( $editor ) ) {
			return 0;
		}
		if ( null === $given && ! Link::fits( $editor, $data ) ) {
			return 0;
		}
		return $editor;
	}

	/**
	 * Sets the schedule of a show. Nothing else changes, in particular not its state or date.
	 *
	 * Callers check capability and nonce.
	 *
	 * @param int $id       Show id.
	 * @param int $schedule Schedule id, 0 for none.
	 */
	public static function set_schedule( int $id, int $schedule ): void {
		if ( ! self::get( $id ) ) {
			return;
		}
		$meta                = get_post_meta( $id, self::META, true );
		$meta                = is_array( $meta ) ? $meta : array();
		$meta['schedule_id'] = max( 0, $schedule );
		update_post_meta( $id, self::META, wp_slash( $meta ) );
	}

	/**
	 * Names the specialist editor of a show. Nothing else changes, in particular not its state or date.
	 *
	 * Callers check capability and nonce.
	 *
	 * @param int $id     Show id.
	 * @param int $editor Staff post id, 0 for none.
	 */
	public static function set_editor( int $id, int $editor ): void {
		if ( ! self::get( $id ) ) {
			return;
		}
		$meta                       = get_post_meta( $id, self::META, true );
		$meta                       = is_array( $meta ) ? $meta : array();
		$meta[ self::FIELD_EDITOR ] = max( 0, $editor );
		update_post_meta( $id, self::META, wp_slash( $meta ) );
	}

	/**
	 * Brings input into the shape of defaults(). Unknown keys are dropped; values that are
	 * wrong but well formed stay, so that validate() can report them.
	 *
	 * @param array<string,mixed> $input Raw fields.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $input ): array {
		$data = self::defaults();
		$in   = array_merge( $data, array_intersect_key( $input, $data ) );

		$data['title'] = sanitize_text_field( self::text( $in['title'] ) );
		foreach ( array( 'newsroom_id', 'length', 'max_items', 'studio_id', 'schedule_id', 'special_editor' ) as $key ) {
			$data[ $key ] = max( 0, (int) $in[ $key ] );
		}
		$data['comment_author'] = sanitize_text_field( self::text( $in['comment_author'] ) );
		foreach ( array( 'format', 'commentary', 'together', 'min_rating', 'approval' ) as $key ) {
			$data[ $key ] = sanitize_key( self::text( $in[ $key ] ) );
		}
		foreach ( array( 'announcement_opening', 'announcement_closing' ) as $key ) {
			$data[ $key ] = trim( mb_substr( sanitize_text_field( self::text( $in[ $key ] ) ), 0, self::ANNOUNCEMENT_LENGTH ) );
		}
		foreach ( array( 'include_contradictory', 'include_unverifiable', 'announcement', 'commentary_section' ) as $key ) {
			$data[ $key ] = filter_var( $in[ $key ], FILTER_VALIDATE_BOOLEAN );
		}
		$data['focus']           = sanitize_title( self::text( $in['focus'] ) );
		$data['language']        = sanitize_text_field( self::text( $in['language'] ) );
		$data['sections']        = self::sections( $in['sections'] );
		$data['blocked_sources'] = self::unique( array_map( array( self::class, 'domain' ), (array) $in['blocked_sources'] ) );
		$data['blocked_terms']   = self::unique( array_map( static fn( $term ): string => sanitize_text_field( self::text( $term ) ), (array) $in['blocked_terms'] ) );
		$data['channels']        = self::unique( array_map( static fn( $channel ): string => sanitize_key( self::text( $channel ) ), (array) $in['channels'] ) );
		return array_merge( $data, Styles::sanitize( $in['style'], $in['style_text'] ) );
	}

	/**
	 * Errors of a sanitised template. The newsroom is referenced by id only.
	 *
	 * @param array<string,mixed> $data Result of sanitize().
	 * @return string[] Empty when the template is valid.
	 */
	public static function validate( array $data ): array {
		$errors = array();
		if ( '' === $data['title'] ) {
			$errors[] = __( 'The show needs a title.', 'autonewshost' );
		}
		if ( $data['newsroom_id'] < 1 ) {
			$errors[] = __( 'The show needs a newsroom.', 'autonewshost' );
		}
		$formats = Formats::load();
		$format  = $formats[ $data['format'] ] ?? null;
		if ( null === $format ) {
			$errors[] = __( 'Unknown show format.', 'autonewshost' );
		} elseif ( $data['length'] && ( $data['length'] < $format['duration']['min'] || $data['length'] > $format['duration']['max'] ) ) {
			/* translators: 1: shortest, 2: longest length in seconds. */
			$errors[] = sprintf( __( 'The length must be between %1$d and %2$d seconds for this format.', 'autonewshost' ), $format['duration']['min'], $format['duration']['max'] );
		}
		if ( ! in_array( $data['commentary'], array( 'analysis', 'comment' ), true ) ) {
			$errors[] = __( 'Choose an analysis or a commentary.', 'autonewshost' );
		} elseif ( 'comment' === $data['commentary'] && '' === $data['comment_author'] && ( 'analysis' === $data['format'] || $data['commentary_section'] ) ) {
			$errors[] = __( 'A commentary needs the name of the person who writes it.', 'autonewshost' );
		}
		if ( $data['commentary_section'] ) {
			if ( null !== $format && null === Formats::commentary( $format ) ) {
				$errors[] = __( 'This show type has no commentary section: a short update and a breaking news edition have none, and an analysis is one itself.', 'autonewshost' );
			}
			// A person writes the words of a commentary first; nobody may release them before that.
			if ( 'comment' === $data['commentary'] && ! in_array( $data['approval'], array( 'human_draft', 'human_required' ), true ) ) {
				$errors[] = __( 'A commentary section written by a person is only released by a person: choose a draft for people or an approval by a person for this show.', 'autonewshost' );
			}
		}
		if ( ! in_array( $data['together'], Together::MODES, true ) ) {
			$errors[] = __( 'Unknown way of presenting with two people.', 'autonewshost' );
		}
		if ( ! isset( self::MIN_RATINGS[ $data['min_rating'] ] ) ) {
			$errors[] = __( 'Unknown minimum rating.', 'autonewshost' );
		}
		if ( ! in_array( $data['approval'], self::APPROVALS, true ) ) {
			$errors[] = __( 'Unknown approval level.', 'autonewshost' );
		}
		if ( '' !== $data['language'] && ! preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?$/', $data['language'] ) ) {
			$errors[] = __( 'The language must be a code such as de or en_US.', 'autonewshost' );
		}
		if ( array_diff( $data['channels'], self::CHANNELS ) ) {
			$errors[] = __( 'Unknown distribution channel.', 'autonewshost' );
		}
		if ( $data['special_editor'] > 0 && ! Link::fits( (int) $data['special_editor'], $data ) ) {
			$errors[] = __( 'This specialist editor does not bring the material of this show type, or it belongs to another newsroom.', 'autonewshost' );
		}
		return $errors;
	}

	/**
	 * Sections with weights 1 to 100, one entry per section.
	 *
	 * @param mixed $input List of `array( 'section' => slug, 'weight' => int )`.
	 * @return array<int,array{section:string,weight:int}>
	 */
	private static function sections( $input ): array {
		$sections = array();
		foreach ( is_array( $input ) ? $input : array() as $entry ) {
			$slug = is_array( $entry ) ? sanitize_title( self::text( $entry['section'] ?? '' ) ) : '';
			if ( '' !== $slug ) {
				$sections[ $slug ] = array(
					'section' => $slug,
					'weight'  => min( 100, max( 1, (int) ( $entry['weight'] ?? 1 ) ) ),
				);
			}
		}
		return array_values( $sections );
	}

	/**
	 * Host name of a source without "www.", empty when the input has none.
	 *
	 * @param mixed $input Domain or address.
	 */
	private static function domain( $input ): string {
		$value = strtolower( trim( self::text( $input ) ) );
		$value = preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $value );
		$value = preg_replace( '#[/?\#:].*$#', '', (string) $value );
		$value = preg_replace( '#^www\.#', '', (string) $value );
		return preg_match( '/^([\p{L}\p{N}-]+\.)+[\p{L}\p{N}-]{2,}$/u', (string) $value ) ? (string) $value : '';
	}

	/**
	 * A scalar as string, anything else as empty string.
	 *
	 * @param mixed $value Value.
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Non-empty values, each once.
	 *
	 * @param string[] $values Values.
	 * @return string[]
	 */
	private static function unique( array $values ): array {
		return array_values( array_unique( array_filter( $values, static fn( string $v ): bool => '' !== $v ) ) );
	}
}
