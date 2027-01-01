<?php
/**
 * What the last episode of a show used.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

defined( 'ABSPATH' ) || exit;

/**
 * The saying that went into the last script of a show, with the text as spoken. The approval reads
 * it back, so it can tell which saying of the collection stands in the script and whether a person
 * released it. Without this note the rules would have to search the spokent text.
 */
final class Used {

	public const OPTION = 'anh_saying_used';

	/**
	 * Notes the saying of the last script of a show.
	 *
	 * @param int    $show_id Show.
	 * @param Saying $saying  Saying.
	 * @param string $text    Its block as it stands in the script.
	 * @param int    $when    Timestamp.
	 */
	public static function remember( int $show_id, Saying $saying, string $text, int $when ): void {
		if ( $show_id <= 0 ) {
			return;
		}
		$all             = self::all();
		$all[ $show_id ] = array(
			'id'   => $saying->id,
			'kind' => $saying->kind,
			'text' => $text,
			'at'   => $when,
		);
		update_option( self::OPTION, $all, false );
	}

	/**
	 * The saying of the last script of a show, empty if there is none.
	 *
	 * @param int $show_id Show.
	 * @return array{id:int,kind:string,text:string,at:int}
	 */
	public static function last( int $show_id ): array {
		$all = self::all();
		$one = $all[ $show_id ] ?? array();
		return array(
			'id'   => (int) ( $one['id'] ?? 0 ),
			'kind' => (string) ( $one['kind'] ?? '' ),
			'text' => (string) ( $one['text'] ?? '' ),
			'at'   => (int) ( $one['at'] ?? 0 ),
		);
	}

	/**
	 * Forgets what a show used.
	 *
	 * @param int $show_id Show.
	 */
	public static function forget( int $show_id ): void {
		$all = self::all();
		unset( $all[ $show_id ] );
		update_option( self::OPTION, $all, false );
	}

	/**
	 * All notes.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function all(): array {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}
}
