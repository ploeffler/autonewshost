<?php
/**
 * The collection of sayings.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes sayings in `anh_saying`. A saying that is imported twice stays one: the hash of
 * its text is the key. Only a person releases a saying, the collection itself never does.
 */
final class Store {

	public const META = '_anh_saying';

	/**
	 * The hash of the text in a meta key of its own, so that an import can tell a known saying.
	 */
	public const HASH = '_anh_saying_hash';

	/**
	 * All fields of the meta of one saying.
	 */
	private const FIELDS = array( 'kind', 'language', 'origin', 'rights', 'source', 'day', 'note', 'approved', 'blocked', 'used_at', 'hash' );

	/**
	 * Adds a saying, or hands back the one that already carries the same text.
	 *
	 * @param Saying $saying   Saying.
	 * @param bool   $approved Whether it is released at once: true only for a collection that
	 *                         was checked once for all of its entries.
	 * @return int Post id, 0 on failure.
	 */
	public static function add( Saying $saying, bool $approved = false ): int {
		$text = trim( $saying->text );
		if ( '' === $text ) {
			return 0;
		}
		$known = self::by_hash( $saying->hash() );
		if ( $known ) {
			return $known->id;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => PostType::NAME,
				'post_status'  => 'publish',
				'post_title'   => mb_substr( $text, 0, 200 ),
				'post_content' => $text,
				'meta_input'   => array(
					self::HASH => $saying->hash(),
					self::META => array(
						'kind'     => $saying->kind,
						'language' => $saying->language,
						'origin'   => $saying->origin,
						'rights'   => $saying->rights,
						'source'   => $saying->source,
						'day'      => $saying->day,
						'note'     => $saying->note,
						'approved' => $approved,
						'blocked'  => false,
						'used_at'  => 0,
						'hash'     => $saying->hash(),
					),
				),
			),
			true
		);
		return is_wp_error( $id ) ? 0 : (int) $id;
	}

	/**
	 * One saying.
	 *
	 * @param int $id Post id.
	 */
	public static function find( int $id ): ?Saying {
		$post = $id > 0 ? get_post( $id ) : null;
		return $post && PostType::NAME === $post->post_type ? self::of( $post ) : null;
	}

	/**
	 * The saying with this text, null if the collection has none.
	 *
	 * @param string $text Spoken or stored text.
	 */
	public static function by_text( string $text ): ?Saying {
		$saying = self::by_hash( hash( 'sha256', Dict::normal( $text ) ) );
		if ( $saying ) {
			return $saying;
		}
		$bare = Speech::saying( $text );
		return trim( $text ) === $bare ? null : self::by_hash( hash( 'sha256', Dict::normal( $bare ) ) );
	}

	/**
	 * Sayings of the collection.
	 *
	 * @param array<string,mixed> $args Optional "kind", "source", "language", "approved", "limit".
	 * @return Saying[]
	 */
	public static function sayings( array $args = array() ): array {
		$posts   = get_posts(
			array(
				'post_type'        => PostType::NAME,
				'post_status'      => 'publish',
				'numberposts'      => (int) ( $args['limit'] ?? -1 ),
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);
		$sayings = array();
		foreach ( $posts ? $posts : array() as $post ) {
			$saying = self::of( $post );
			if ( ! $saying ) {
				continue;
			}
			if ( isset( $args['kind'] ) && $saying->kind !== $args['kind'] ) {
				continue;
			}
			if ( isset( $args['source'] ) && $saying->source !== $args['source'] ) {
				continue;
			}
			if ( isset( $args['language'] ) && $saying->language !== $args['language'] ) {
				continue;
			}
			if ( isset( $args['approved'] ) && $saying->approved !== (bool) $args['approved'] ) {
				continue;
			}
			$sayings[] = $saying;
		}
		return $sayings;
	}

	/**
	 * How many sayings the collection holds.
	 *
	 * @param string $source Id of the source, empty for all.
	 */
	public static function count( string $source = '' ): int {
		return count( '' === $source ? self::sayings() : self::sayings( array( 'source' => $source ) ) );
	}

	/**
	 * Notes when a saying went on air.
	 *
	 * @param int $id   Post id.
	 * @param int $when Timestamp.
	 */
	public static function mark_used( int $id, int $when ): void {
		self::put( $id, array( 'used_at' => $when ) );
	}

	/**
	 * Releases a saying, or takes the release back. Only a person does this, see Checks.
	 *
	 * @param int  $id       Post id.
	 * @param bool $approved Whether it may go on air.
	 */
	public static function approve( int $id, bool $approved = true ): void {
		self::put( $id, array( 'approved' => $approved ) );
	}

	/**
	 * Takes a saying out of use, or back into use.
	 *
	 * @param int  $id      Post id.
	 * @param bool $blocked Whether it stays out.
	 */
	public static function block( int $id, bool $blocked = true ): void {
		self::put( $id, array( 'blocked' => $blocked ) );
	}

	/**
	 * How many sayings wait for a person.
	 */
	public static function waiting(): int {
		return count( self::sayings( array( 'approved' => false ) ) );
	}

	/**
	 * Writes fields of one saying.
	 *
	 * @param int                 $id     Post id.
	 * @param array<string,mixed> $fields Fields of FIELDS.
	 */
	private static function put( int $id, array $fields ): void {
		$saying = self::find( $id );
		if ( ! $saying ) {
			return;
		}
		$meta = get_post_meta( $id, self::META, true );
		$meta = is_array( $meta ) ? $meta : array();
		update_post_meta( $id, self::META, array_merge( $meta, array_intersect_key( $fields, array_flip( self::FIELDS ) ) ) );
	}

	/**
	 * The saying with this hash of its text.
	 *
	 * @param string $hash Hash of Dict::normal() of the text.
	 */
	private static function by_hash( string $hash ): ?Saying {
		$posts = get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => 'publish',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => self::HASH, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One key of the collection.
				'meta_value'  => $hash, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One key of the collection.
			)
		);
		$post  = $posts ? (int) $posts[0] : 0;
		return $post > 0 ? self::find( $post ) : null;
	}

	/**
	 * One saying from its post.
	 *
	 * @param \WP_Post $post Post.
	 */
	private static function of( \WP_Post $post ): ?Saying {
		$meta = get_post_meta( (int) $post->ID, self::META, true );
		if ( ! is_array( $meta ) ) {
			return null;
		}
		return Saying::from_array(
			$meta + array(
				'id'   => (int) $post->ID,
				'text' => (string) $post->post_content,
			)
		);
	}
}
