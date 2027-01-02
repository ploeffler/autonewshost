<?php
/**
 * The tie between a show and the specialist editor it names.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Special;

use Autonewshost\Show\Formats;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * A show of a type without news names the specialist editor it gets its material and its words
 * from. The editor holds the settings of its logic, so two shows that name the same editor report
 * the same way, and a second editor brings a second area (issue #639).
 *
 * Settings that a show kept itself before there were editors stay readable and writable: without a
 * specialist editor, settings() and store() go to the show as before.
 */
final class Link {

	/**
	 * The editor a show names, empty when it names none or the one named is gone.
	 *
	 * @param array<string,mixed> $show Result of Template::get().
	 * @return array<string,mixed>
	 */
	public static function editor( array $show ): array {
		$id = (int) ( $show[ Template::FIELD_EDITOR ] ?? 0 );
		return $id > 0 ? (array) Repository::get( $id ) : array();
	}

	/**
	 * Whether a show of that format needs a specialist editor, because its material comes from a
	 * source of its own instead of the newsdesk.
	 *
	 * @param array<string,mixed> $show Result of Template::get().
	 */
	public static function needed( array $show ): bool {
		return self::logic( $show ) !== '';
	}

	/**
	 * Id of the logic that a show of that format needs, empty for a show with news.
	 *
	 * @param array<string,mixed> $show Result of Template::get().
	 */
	public static function logic( array $show ): string {
		$formats = Formats::load();
		$format  = $formats[ (string) ( $show['format'] ?? '' ) ] ?? null;
		return null === $format ? '' : Logics::for_source( Formats::source( $format ) );
	}

	/**
	 * Settings of a show as its settings class expects them: from the specialist editor when it
	 * names one for this logic, otherwise from the show itself as before.
	 *
	 * @param int    $show_id Show id.
	 * @param string $meta    Meta key of the settings class.
	 * @return array<string,mixed>
	 */
	public static function settings( int $show_id, string $meta ): array {
		$show   = Template::get( $show_id );
		$editor = $show ? self::editor( $show ) : array();
		if ( $editor && Logics::meta( (string) $editor['logic'] ) === $meta ) {
			return (array) $editor['settings'];
		}
		$stored = get_post_meta( $show_id, $meta, true );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Stores settings of a show where they belong: at the specialist editor when it names one for
	 * this logic, otherwise at the show itself as before.
	 *
	 * Callers check capability and nonce.
	 *
	 * @param int                 $show_id  Show id.
	 * @param string              $meta     Meta key of the settings class.
	 * @param array<string,mixed> $settings Settings, already cleaned.
	 */
	public static function store( int $show_id, string $meta, array $settings ): void {
		$show   = Template::get( $show_id );
		$editor = $show ? self::editor( $show ) : array();
		if ( $editor && Logics::meta( (string) $editor['logic'] ) === $meta ) {
			Repository::write( (int) $editor['id'], $settings );
			return;
		}
		update_post_meta( $show_id, $meta, $settings );
	}

	/**
	 * Whether an editor may serve a show: it belongs to the same newsroom and its logic brings the
	 * material of that show type.
	 *
	 * @param int                 $editor_id Staff post id.
	 * @param array<string,mixed> $show      Result of Template::get().
	 */
	public static function fits( int $editor_id, array $show ): bool {
		$editor = Repository::get( $editor_id );
		return $editor
			&& (int) ( $show['newsroom_id'] ?? 0 ) === (int) $editor['newsroom_id']
			&& self::logic( $show ) === $editor['logic']
			&& '' !== (string) $editor['logic'];
	}

	/**
	 * Shows that name an editor, with their newsroom.
	 *
	 * @param int $editor_id Staff post id.
	 * @return array<int,array<string,mixed>> Id => id, title, newsroom_id.
	 */
	public static function shows( int $editor_id ): array {
		if ( $editor_id < 1 ) {
			return array();
		}
		$shows = array();
		foreach ( get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		) as $post ) {
			$show = Template::get( (int) $post->ID );
			if ( $show && (int) ( $show[ Template::FIELD_EDITOR ] ?? 0 ) === $editor_id ) {
				$shows[ (int) $post->ID ] = array(
					'id'          => (int) $post->ID,
					'title'       => (string) $show['title'],
					'newsroom_id' => (int) $show['newsroom_id'],
				);
			}
		}
		return $shows;
	}
}
