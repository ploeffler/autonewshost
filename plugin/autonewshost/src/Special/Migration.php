<?php
/**
 * Gives the shows that existed before the specialist editors their own editor.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Special;

use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * A show of a type without news keeps working without a hand: on the first request after the
 * update it gets an editor of its own logic, named after the show, with the settings it had so
 * far. Nothing else changes, so an episode of such a show sounds as before (issue #639).
 */
final class Migration {

	/**
	 * Set once the shows of the site have their editors.
	 */
	public const OPTION = 'anh_special_editors_migrated';

	/**
	 * Checks once per site, after the post types and the formats are there.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'run' ), 20 );
	}

	/**
	 * Gives every show of a type without news that names no editor one of its own. The step is
	 * safe to repeat: a show that names an editor is left alone.
	 */
	public static function run(): void {
		if ( 'done' === (string) get_option( self::OPTION, '' ) ) {
			return;
		}
		self::all();
		update_option( self::OPTION, 'done', false );
	}

	/**
	 * All shows of the site that are missing their editor.
	 *
	 * @return int How many got one.
	 */
	public static function all(): int {
		$adopted = 0;
		foreach ( get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		) as $id ) {
			$show = Template::get( (int) $id );
			if ( ! $show || (int) ( $show[ Template::FIELD_EDITOR ] ?? 0 ) > 0 ) {
				continue;
			}
			if ( self::for_show( (int) $id ) > 0 ) {
				++$adopted;
			}
		}
		return $adopted;
	}

	/**
	 * The editor of one show: the one it names, or a new one that takes over its settings.
	 *
	 * @param int $show_id Show id.
	 * @return int Staff post id, 0 for a show with news or a show that is not there.
	 */
	public static function for_show( int $show_id ): int {
		$show = Template::get( $show_id );
		if ( ! $show ) {
			return 0;
		}
		$named = (int) ( $show[ Template::FIELD_EDITOR ] ?? 0 );
		if ( $named > 0 && Repository::get( $named ) ) {
			return $named;
		}
		$logic = Link::logic( $show );
		if ( '' === $logic ) {
			return 0;
		}
		$id = Repository::create(
			array(
				'newsroom_id' => (int) $show['newsroom_id'],
				'name'        => self::name( $show, $logic ),
				'logic'       => $logic,
				'settings'    => self::settings( $show, $logic ),
			)
		);
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		Template::set_editor( $show_id, (int) $id );
		return (int) $id;
	}

	/**
	 * Name of the editor of a show: the title of the show, so that the team reads which show it
	 * belongs to, and the logic when the show has no title.
	 *
	 * @param array<string,mixed> $show  Result of Template::get().
	 * @param string              $logic Id of the logic.
	 */
	private static function name( array $show, string $logic ): string {
		$title = trim( (string) ( $show['title'] ?? '' ) );
		return '' === $title ? Logics::label( $logic ) : $title;
	}

	/**
	 * Settings a show kept itself before it had an editor.
	 *
	 * @param array<string,mixed> $show  Result of Template::get().
	 * @param string              $logic Id of the logic.
	 * @return array<string,mixed>
	 */
	private static function settings( array $show, string $logic ): array {
		$meta   = Logics::meta( $logic );
		$stored = '' === $meta ? array() : get_post_meta( (int) $show['id'], $meta, true );
		return is_array( $stored ) ? $stored : array();
	}
}
