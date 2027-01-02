<?php
/**
 * Show format catalogue.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Show;

use Autonewshost\Script\Commentary;
use Autonewshost\Script\Segment;
use Autonewshost\Selection\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and checks the formats in assets/show-formats/*.json.
 *
 * A format is `array( 'id', 'title', 'kind', 'duration' => array( 'target', 'min', 'max' ),
 * 'max_items', 'presenters' => array( 'min', 'max' ), 'segments' => array( array( 'type' ), ... ) )`.
 * Durations are seconds; without `presenters` there is one. A segment "stories" with `roles`
 * (Script\Segment::ROLES) has only these blocks of each story; several such segments go through
 * the stories one after the other. A segment "intro" with `insert` starts with this scene
 * (Scenes::INSERTS). `focus` means that the show is about one focus topic, "optional" that it can
 * be; `min_media` is how many media have to report on a story and `positions` how many positions
 * on a claim they have to take. `defaults` are the fields of Template::defaults() that a new show
 * starts with instead. `commentary` is the section a show of this format may switch on: `roles` of
 * its blocks and the scene over its first one (see commentary()).
 *
 * `source` names where the material comes from (Selection\Sources), the newsdesk without it. A
 * format with a source of its own has that source's section in `segments` instead of "stories".
 * `fields` switches off fields of a show that this format does not need, e.g. the minimum rating
 * of a show type without news: `array( 'min_rating' => false )`.
 */
final class Formats {

	public const KINDS = array( 'regular', 'breaking' );

	public const SEGMENT_TYPES = array( 'intro', 'alert', 'headlines', 'stories', 'recap', 'outro' );

	private const ID_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,63}$/';

	/**
	 * All valid formats by id. Invalid files and repeated ids are left out.
	 *
	 * @param string|null $dir Folder with the JSON files, the plugin's catalogue by default.
	 * @return array<string,array<string,mixed>>
	 */
	public static function load( ?string $dir = null ): array {
		$formats = array();
		foreach ( self::read( $dir ) as $format ) {
			if ( ! self::validate_format( $format ) && ! isset( $formats[ $format['id'] ] ) ) {
				$formats[ $format['id'] ] = $format;
			}
		}
		/**
		 * Filters the formats, so a component can add one that ships without a file.
		 *
		 * @param array<string,array<string,mixed>> $formats Valid formats by id.
		 */
		return (array) apply_filters( 'anh_show_formats', $formats );
	}

	/**
	 * Decoded content of every file, unchecked. A file that is no JSON object becomes an empty array.
	 *
	 * @param string|null $dir Folder with the JSON files.
	 * @return array<string,array<string,mixed>> By file name.
	 */
	public static function read( ?string $dir = null ): array {
		$dir   = $dir ?? ANH_DIR . 'assets/show-formats';
		$files = glob( rtrim( $dir, '/' ) . '/*.json' );
		$read  = array();
		foreach ( $files ? $files : array() as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of the plugin.
			$data                      = json_decode( (string) file_get_contents( $file ), true );
			$read[ basename( $file ) ] = is_array( $data ) ? $data : array();
		}
		return $read;
	}

	/**
	 * Errors of a whole catalogue, repeated ids included.
	 *
	 * @param array<int|string,array<string,mixed>> $formats Formats, e.g. from read().
	 * @return string[] Empty when everything is valid.
	 */
	public static function validate( array $formats ): array {
		$errors = array();
		$seen   = array();
		foreach ( $formats as $name => $format ) {
			foreach ( self::validate_format( $format ) as $error ) {
				$errors[] = $name . ': ' . $error;
			}
			$id = is_string( $format['id'] ?? null ) ? $format['id'] : '';
			if ( '' !== $id && isset( $seen[ $id ] ) ) {
				/* translators: %s: format id. */
				$errors[] = $name . ': ' . sprintf( __( 'Duplicate format id "%s".', 'autonewshost' ), $id );
			}
			$seen[ $id ] = true;
		}
		return $errors;
	}

	/**
	 * Errors of one format.
	 *
	 * @param array<string,mixed> $format Format.
	 * @return string[] Empty when the format is valid.
	 */
	public static function validate_format( array $format ): array {
		$errors = array();
		if ( ! is_string( $format['id'] ?? null ) || ! preg_match( self::ID_PATTERN, $format['id'] ) ) {
			$errors[] = __( 'The format id is missing or invalid.', 'autonewshost' );
		}
		if ( ! is_string( $format['title'] ?? null ) || '' === trim( $format['title'] ) ) {
			$errors[] = __( 'The format title is missing.', 'autonewshost' );
		}
		if ( ! in_array( $format['kind'] ?? null, self::KINDS, true ) ) {
			$errors[] = __( 'Unknown format kind.', 'autonewshost' );
		}
		$duration = is_array( $format['duration'] ?? null ) ? $format['duration'] : array();
		$min      = $duration['min'] ?? null;
		$target   = $duration['target'] ?? null;
		$max      = $duration['max'] ?? null;
		if ( ! is_int( $min ) || ! is_int( $target ) || ! is_int( $max ) || $min < 1 || $min > $target || $target > $max ) {
			$errors[] = __( 'The duration needs whole seconds with min <= target <= max.', 'autonewshost' );
		}
		if ( ! is_int( $format['max_items'] ?? null ) || $format['max_items'] < 1 ) {
			$errors[] = __( 'max_items must be a positive number.', 'autonewshost' );
		}
		$presenters = is_array( $format['presenters'] ?? array() ) ? self::presenters( $format ) : array();
		$least      = $presenters['min'] ?? null;
		$most       = $presenters['max'] ?? null;
		if ( ! is_int( $least ) || ! is_int( $most ) || $least < 1 || $least > $most ) {
			$errors[] = __( 'The number of presenters needs whole numbers with 1 <= min <= max.', 'autonewshost' );
		}
		if ( ! in_array( $format['focus'] ?? false, array( true, false, 'optional' ), true ) || ! is_int( $format['min_media'] ?? 1 ) || ! is_int( $format['positions'] ?? 0 ) ) {
			$errors[] = __( 'focus must be true, false or "optional", min_media and positions whole numbers.', 'autonewshost' );
		}
		if ( ! is_array( $format['defaults'] ?? array() ) || array_diff_key( $format['defaults'] ?? array(), Template::defaults() ) ) {
			$errors[] = __( 'defaults may only have fields of a show.', 'autonewshost' );
		}
		if ( ! self::validate_source( $format['source'] ?? Sources::STORIES ) ) {
			$errors[] = __( 'Unknown source of the material.', 'autonewshost' );
		}
		if ( ! is_array( $format['fields'] ?? array() ) || array_diff_key( $format['fields'] ?? array(), Template::defaults() )
			|| array_filter( (array) ( $format['fields'] ?? array() ), static fn( $visible ): bool => ! is_bool( $visible ) ) ) {
			$errors[] = __( 'fields may only name fields of a show and switch them off with false.', 'autonewshost' );
		}
		return array_merge( $errors, self::validate_segments( $format['segments'] ?? null, self::section( $format ) ), self::validate_commentary( $format['commentary'] ?? null ) );
	}

	/**
	 * Whether a format names a source that exists.
	 *
	 * @param mixed $source Value of the field `source`.
	 */
	private static function validate_source( $source ): bool {
		return is_string( $source ) && null !== Sources::get( $source );
	}

	/**
	 * All block types a script can have: the fixed ones, the section of each source and the ones a
	 * component adds with the filter `anh_show_segment_types`.
	 *
	 * @return string[]
	 */
	public static function segment_types(): array {
		$types = array_merge( self::SEGMENT_TYPES, Sources::sections() );
		/**
		 * Filters the block types, so a component can add its own.
		 *
		 * @param string[] $types Block types besides the fixed ones and the sections of the sources.
		 */
		foreach ( (array) apply_filters( 'anh_show_segment_types', array() ) as $type ) {
			if ( is_string( $type ) && preg_match( self::ID_PATTERN, $type ) && ! in_array( $type, $types, true ) ) {
				$types[] = $type;
			}
		}
		return $types;
	}

	/**
	 * Where the material of a show of this format comes from; the newsdesk without the field.
	 *
	 * @param array<string,mixed> $format Format from load().
	 */
	public static function source( array $format ): string {
		$source = $format['source'] ?? Sources::STORIES;
		return is_string( $source ) && null !== Sources::get( $source ) ? $source : Sources::STORIES;
	}

	/**
	 * The block a format must have: the section of its source, "stories" for the newsdesk.
	 *
	 * @param array<string,mixed> $format Format from load().
	 */
	public static function section( array $format ): string {
		$source = Sources::get( self::source( $format ) );
		return null === $source ? 'stories' : $source['section'];
	}

	/**
	 * Whether a format tells stories of the newsdesk, so that its show needs news.
	 *
	 * @param array<string,mixed> $format Format from load().
	 */
	public static function uses_stories( array $format ): bool {
		return ! Sources::outside( self::source( $format ) );
	}

	/**
	 * Fields of a show this format does not need, empty when it needs them all.
	 *
	 * @param array<string,mixed> $format Format from load().
	 * @return string[]
	 */
	public static function hidden( array $format ): array {
		$fields = is_array( $format['fields'] ?? null ) ? $format['fields'] : array();
		return array_values( array_keys( array_filter( $fields, static fn( $visible ): bool => false === $visible ) ) );
	}

	/**
	 * Whether a format shows a field of a show.
	 *
	 * @param array<string,mixed> $format Format from load().
	 * @param string              $field  Field of Template::defaults().
	 */
	public static function shows( array $format, string $field ): bool {
		return ! in_array( $field, self::hidden( $format ), true );
	}

	/**
	 * Errors of the commentary section a format may offer.
	 *
	 * @param mixed $part Descriptor, null for none.
	 * @return string[]
	 */
	private static function validate_commentary( $part ): array {
		if ( null === $part ) {
			return array();
		}
		$roles  = is_array( $part ) ? ( $part['roles'] ?? null ) : null;
		$insert = is_array( $part ) ? ( $part['insert'] ?? '' ) : '';
		if ( ! is_array( $roles ) || ! $roles || array_filter( $roles, static fn( $role ): bool => ! is_string( $role ) )
			|| array_diff( $roles, Segment::ROLES ) || ! in_array( Commentary::ANALYSIS, $roles, true )
			|| ! in_array( $insert, Scenes::INSERTS, true ) ) {
			return array( __( 'A commentary section needs roles of blocks with the analysis among them, and a scene as insert.', 'autonewshost' ) );
		}
		return array();
	}

	/**
	 * Errors of the segment list. Every format needs the segment of its source.
	 *
	 * @param mixed  $segments Segment list.
	 * @param string $required The block its source fills, "stories" for the newsdesk.
	 * @return string[]
	 */
	private static function validate_segments( $segments, string $required ): array {
		if ( ! is_array( $segments ) || ! $segments ) {
			return array( __( 'The format has no segments.', 'autonewshost' ) );
		}
		$errors = array();
		$types  = array();
		foreach ( $segments as $segment ) {
			$type    = is_array( $segment ) && is_string( $segment['type'] ?? null ) ? $segment['type'] : '';
			$types[] = $type;
			if ( ! in_array( $type, self::segment_types(), true ) ) {
				/* translators: %s: segment type. */
				$errors[] = sprintf( __( 'Unknown segment type "%s".', 'autonewshost' ), $type );
			}
		}
		foreach ( $segments as $segment ) {
			$roles = is_array( $segment ) ? $segment['roles'] ?? array() : array();
			if ( ! is_array( $roles ) || array_diff( $roles, Segment::ROLES ) || ( $roles && 'stories' !== ( $segment['type'] ?? '' ) ) ) {
				$errors[] = __( 'A segment has unknown roles.', 'autonewshost' );
			}
			if ( isset( $segment['insert'] ) && ! in_array( $segment['insert'], Scenes::INSERTS, true ) ) {
				$errors[] = __( 'A segment has an unknown insert.', 'autonewshost' );
			}
		}
		if ( ! in_array( $required, $types, true ) ) {
			$errors[] = 'stories' === $required
				? __( 'The format has no segment for stories.', 'autonewshost' )
				/* translators: %s: block type. */
				: sprintf( __( 'The format has no segment of type "%s" for its source.', 'autonewshost' ), $required );
		}
		return $errors;
	}

	/**
	 * How many presenters an episode can have.
	 *
	 * @param array<string,mixed> $format Format from load().
	 * @return array{min:int,max:int}
	 */
	public static function presenters( array $format ): array {
		return $format['presenters'] ?? array(
			'min' => 1,
			'max' => 1,
		);
	}

	/**
	 * The section a show of this format may switch on: the roles of its blocks and the scene over
	 * its first one. Null for formats without one, such as a short update and a breaking news
	 * edition, and for the format that is an analysis itself.
	 *
	 * @param array<string,mixed> $format Format from load().
	 * @return array{roles:string[],insert:string}|null
	 */
	public static function commentary( array $format ): ?array {
		$part = $format['commentary'] ?? null;
		if ( ! is_array( $part ) ) {
			return null;
		}
		return array(
			'roles'  => array_values( array_filter( (array) ( $part['roles'] ?? array() ), 'is_string' ) ),
			'insert' => (string) ( $part['insert'] ?? '' ),
		);
	}

	/**
	 * Whether an episode is about a focus topic, so that only its stories count.
	 *
	 * @param array<string,mixed> $format Format from load().
	 * @param string              $focus  Slug the show has chosen, empty for none.
	 */
	public static function has_focus( array $format, string $focus ): bool {
		return true === ( $format['focus'] ?? false ) || ( ! empty( $format['focus'] ) && '' !== $focus );
	}

	/**
	 * The roles of the blocks a story is told in, empty if it is told in one block.
	 *
	 * @param array<string,mixed> $format Format from load().
	 * @return string[]
	 */
	public static function roles( array $format ): array {
		return array_merge( ...array_map( static fn( array $segment ): array => $segment['roles'] ?? array(), array_values( $format['segments'] ) ) );
	}

	/**
	 * Translated name of a format.
	 *
	 * @param array<string,mixed> $format Format from load().
	 */
	public static function label( array $format ): string {
		$labels = array(
			'main'       => __( 'Main edition', 'autonewshost' ),
			'short'      => __( 'Short update', 'autonewshost' ),
			'weekly'     => __( 'Weekly review', 'autonewshost' ),
			'breaking'   => __( 'Breaking news edition', 'autonewshost' ),
			'theme'      => __( 'Topic show', 'autonewshost' ),
			'press'      => __( 'Press review', 'autonewshost' ),
			'talk'       => __( 'Expert talk', 'autonewshost' ),
			'discussion' => __( 'Virtual discussion', 'autonewshost' ),
			'analysis'   => __( 'Commentary and analysis', 'autonewshost' ),
			'partner'    => __( 'Partner newsroom', 'autonewshost' ),
		);
		return $labels[ $format['id'] ?? '' ] ?? (string) ( $format['title'] ?? '' );
	}
}
