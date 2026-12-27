<?php
/**
 * Language of the episode posts.
 *
 * @package Autonewshost
 */

namespace Autonewshost\I18n;

use Autonewshost\Episode\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * If Polylang or WPML runs, every episode post is put into the language of its script, so it
 * appears in the language switcher, the archive and the player of that language. Without
 * such a plugin nothing happens.
 */
final class Module {

	/**
	 * Key shared by the language versions of one episode.
	 */
	public const GROUP = '_anh_translation_group';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		// The record is written once the post exists, for drafts too.
		add_action( 'added_post_meta', array( self::class, 'on_meta' ), 10, 4 );
		add_action( 'updated_post_meta', array( self::class, 'on_meta' ), 10, 4 );
		add_filter( 'pll_get_post_types', array( self::class, 'translatable' ) );
	}

	/**
	 * Lets Polylang treat episodes as translatable (WPML reads wpml-config.xml).
	 *
	 * @param mixed $types Post types.
	 * @return array<string,string>
	 */
	public static function translatable( $types ): array {
		return array( PostType::NAME => PostType::NAME ) + (array) $types;
	}

	/**
	 * A post has got or changed its record.
	 *
	 * @param mixed  $meta_id Meta id.
	 * @param int    $post_id Post.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Record.
	 */
	public static function on_meta( $meta_id, $post_id, $key, $value ): void {
		if ( PostType::RECORD === $key && is_array( $value ) && ! empty( $value['language'] ) ) {
			self::apply( (int) $post_id, (string) $value['language'] );
		}
	}

	/**
	 * The active multilingual plugin, or null.
	 */
	public static function adapter(): ?Adapter {
		$adapter = null;
		if ( Polylang::available() ) {
			$adapter = new Polylang();
		} elseif ( Wpml::available() ) {
			$adapter = new Wpml();
		}
		/**
		 * Filters the connection to the multilingual plugin.
		 *
		 * @param Adapter|null $adapter Polylang, WPML or null.
		 */
		$filtered = apply_filters( 'anh_translation_adapter', $adapter );
		return $filtered instanceof Adapter ? $filtered : null;
	}

	/**
	 * Puts a post into its language and joins it to its language versions.
	 *
	 * @param int    $post_id  Post.
	 * @param string $language Language of the script.
	 * @return bool Whether a language was set (false: no plugin, or it lacks the language).
	 */
	public static function apply( int $post_id, string $language ): bool {
		$adapter = self::adapter();
		if ( ! $adapter ) {
			return false;
		}
		$languages = $adapter->languages();
		$slug      = self::slug_for( $language, $languages );
		if ( '' === $slug ) {
			return false;
		}
		/**
		 * Filters the key shared by the language versions of one episode. Empty (the default)
		 * means: no linking.
		 *
		 * @param string $group    Key.
		 * @param int    $post_id  Episode post.
		 * @param string $language Language of the episode.
		 */
		$group = sanitize_key( (string) apply_filters( 'anh_translation_group', '', $post_id, $language ) );
		if ( '' === $group ) {
			delete_post_meta( $post_id, self::GROUP );
		} else {
			update_post_meta( $post_id, self::GROUP, $group );
		}
		$adapter->assign( $post_id, $slug, '' === $group ? array() : self::siblings( $adapter, $group, $post_id, $slug ) );
		return true;
	}

	/**
	 * The slug of the multilingual plugin for a language: the slug itself, else the first
	 * language whose locale starts with it.
	 *
	 * @param string               $language  Code or locale.
	 * @param array<string,string> $languages Slug => locale.
	 */
	public static function slug_for( string $language, array $languages ): string {
		$wanted = Language::of( $language );
		if ( isset( $languages[ $wanted ] ) ) {
			return $wanted;
		}
		foreach ( $languages as $slug => $locale ) {
			if ( Language::of( '' !== $locale ? $locale : (string) $slug ) === $wanted ) {
				return (string) $slug;
			}
		}
		return '';
	}

	/**
	 * The newest other post of each other language with the same key.
	 *
	 * @param Adapter $adapter Multilingual plugin.
	 * @param string  $group   Key.
	 * @param int     $post_id Post to leave out.
	 * @param string  $own     Its language.
	 * @return array<string,int>
	 */
	private static function siblings( Adapter $adapter, string $group, int $post_id, string $own ): array {
		$ids   = get_posts(
			array(
				'post_type'        => PostType::NAME,
				'post_status'      => 'any',
				'numberposts'      => 20,
				'fields'           => 'ids',
				'post__not_in'     => array( $post_id ),
				'meta_key'         => self::GROUP, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- few posts per key.
				'meta_value'       => $group, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'lang'             => '', // Polylang: all languages.
				'suppress_filters' => true,
			)
		);
		$found = array();
		foreach ( $ids as $id ) {
			$record = get_post_meta( (int) $id, PostType::RECORD, true );
			$slug   = is_array( $record ) ? self::slug_for( (string) ( $record['language'] ?? '' ), $adapter->languages() ) : '';
			if ( '' !== $slug && $slug !== $own && ! isset( $found[ $slug ] ) ) {
				$found[ $slug ] = (int) $id;
			}
		}
		return $found;
	}
}
