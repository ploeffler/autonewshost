<?php
/**
 * How a breaking news show stays ready.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Show;

use Autonewshost\I18n\Language;

defined( 'ABSPATH' ) || exit;

/**
 * Own post meta, because Template rewrites its entry as a whole. Off until somebody switches it
 * on; then the deputy, the deadline, the episode as text, the insert and the reserve of the
 * avatar service apply. Only for shows whose format has the kind "breaking".
 * Callers check capability and nonce before they save.
 */
final class Breaking {

	public const META = '_anh_breaking';

	/**
	 * Minutes from the approval until the text is published, as long as nobody sets another value.
	 */
	public const MINUTES = 15;

	/**
	 * Longest deadline: one day.
	 */
	public const LONGEST = 1440;

	/**
	 * Words of the insert by language of the episode; all others get the English ones.
	 */
	private const LABELS = array(
		'de' => 'Eilmeldung',
		'en' => 'Breaking news',
		'es' => 'Última hora',
		'fr' => 'Flash info',
		'it' => 'Ultim’ora',
		'nl' => 'Laatste nieuws',
		'pl' => 'Pilne',
		'pt' => 'Última hora',
		'sv' => 'Senaste nytt',
	);

	/**
	 * Settings of a show.
	 *
	 * @param int $show Show.
	 * @return array{on:bool,minutes:int,since:int} `since`: when it was switched on; older approvals keep the old behaviour.
	 */
	public static function get( int $show ): array {
		$meta = $show > 0 ? get_post_meta( $show, self::META, true ) : array();
		$meta = is_array( $meta ) ? $meta : array();
		return array(
			'on'      => ! empty( $meta['on'] ),
			'minutes' => min( self::LONGEST, max( 1, (int) ( $meta['minutes'] ?? self::MINUTES ) ) ),
			'since'   => (int) ( $meta['since'] ?? 0 ),
		);
	}

	/**
	 * Stores the settings of a show.
	 *
	 * @param int  $show    Show.
	 * @param bool $on      Whether it stays ready.
	 * @param int  $minutes Deadline, 1 to LONGEST.
	 */
	public static function save( int $show, bool $on, int $minutes ): void {
		$old = self::get( $show );
		update_post_meta(
			$show,
			self::META,
			array(
				'on'      => $on,
				'minutes' => $minutes,
				'since'   => $on && $old['on'] ? $old['since'] : ( $on ? time() : 0 ),
			)
		);
	}

	/**
	 * Whether a show has a format for breaking news.
	 *
	 * @param array<string,mixed> $show Result of Template::get().
	 */
	public static function is_kind( array $show ): bool {
		return 'breaking' === ( Formats::load()[ $show['format'] ?? '' ]['kind'] ?? '' );
	}

	/**
	 * Whether a show is a breaking news show that stays ready.
	 *
	 * @param array<string,mixed> $show Result of Template::get().
	 */
	public static function applies( array $show ): bool {
		return self::get( (int) ( $show['id'] ?? 0 ) )['on'] && self::is_kind( $show );
	}

	/**
	 * All shows applies() is true for, also deactivated ones.
	 *
	 * @return int[]
	 */
	public static function shows(): array {
		$ids = get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only shows, of which there are few.
			)
		);
		return array_values( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => self::applies( Template::get( $id ) ) ) );
	}

	/**
	 * Words of the insert and the opener.
	 *
	 * @param string $language Language of the episode.
	 */
	public static function label( string $language ): string {
		return self::LABELS[ Language::of( $language ) ] ?? self::LABELS['en'];
	}
}
