<?php
/**
 * Approval settings of shows and newsrooms.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Approval;

use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * The level of a show comes from its template. A newsroom can ask for a stricter level,
 * and both can set one of their own for breaking news; the stricter of the two counts.
 * Further settings live in the post meta `_anh_approval`.
 *
 * Callers check capability and nonce before saving.
 */
final class Policy {

	public const META = '_anh_approval';

	/**
	 * Levels from the least to the most strict.
	 */
	public const LEVELS = Template::APPROVALS;

	public const ON_FAILURE = array( 'draft', 'discard', 'retry' );

	/**
	 * Settings of a show that has none of its own.
	 *
	 * The two limits are deliberately set: without a limit nothing is made automatically.
	 */
	public const SHOW_DEFAULTS = array(
		'breaking_level' => '',
		'on_failure'     => 'draft',
		'second_review'  => false,
		'max_per_day'    => 24,
		'max_cost_usd'   => 5.0,
	);

	public const NEWSROOM_DEFAULTS = array(
		'level'          => '',
		'breaking_level' => '',
	);

	/**
	 * Settings of a show.
	 *
	 * @param int $show_id Show.
	 * @return array<string,mixed> Shape of SHOW_DEFAULTS.
	 */
	public static function show( int $show_id ): array {
		return self::read( $show_id, self::SHOW_DEFAULTS );
	}

	/**
	 * Settings of a newsroom.
	 *
	 * @param int $newsroom_id Newsroom.
	 * @return array<string,mixed> Shape of NEWSROOM_DEFAULTS.
	 */
	public static function newsroom( int $newsroom_id ): array {
		return self::read( $newsroom_id, self::NEWSROOM_DEFAULTS );
	}

	/**
	 * Stores the settings of a show; unknown values fall back to the defaults.
	 *
	 * @param int                 $show_id Show.
	 * @param array<string,mixed> $input   Fields as in SHOW_DEFAULTS.
	 */
	public static function save_show( int $show_id, array $input ): void {
		$level      = self::text( $input['breaking_level'] ?? '' );
		$on_failure = self::text( $input['on_failure'] ?? '' );
		$cost       = str_replace( ',', '.', self::text( $input['max_cost_usd'] ?? '' ) );
		update_post_meta(
			$show_id,
			self::META,
			array(
				'breaking_level' => in_array( $level, self::LEVELS, true ) ? $level : '',
				'on_failure'     => in_array( $on_failure, self::ON_FAILURE, true ) ? $on_failure : 'draft',
				'second_review'  => ! empty( $input['second_review'] ),
				'max_per_day'    => max( 0, (int) self::text( $input['max_per_day'] ?? self::SHOW_DEFAULTS['max_per_day'] ) ),
				'max_cost_usd'   => is_numeric( $cost ) ? max( 0.0, (float) $cost ) : self::SHOW_DEFAULTS['max_cost_usd'],
			)
		);
	}

	/**
	 * Stores the settings of a newsroom.
	 *
	 * @param int                 $newsroom_id Newsroom.
	 * @param array<string,mixed> $input       Fields as in NEWSROOM_DEFAULTS.
	 */
	public static function save_newsroom( int $newsroom_id, array $input ): void {
		$data = array();
		foreach ( array_keys( self::NEWSROOM_DEFAULTS ) as $key ) {
			$level        = self::text( $input[ $key ] ?? '' );
			$data[ $key ] = in_array( $level, self::LEVELS, true ) ? $level : '';
		}
		update_post_meta( $newsroom_id, self::META, $data );
	}

	/**
	 * The level that counts for one episode.
	 *
	 * @param array<string,mixed> $show     Result of Show\Template::get().
	 * @param bool                $breaking Whether it is a breaking news episode.
	 */
	public static function level( array $show, bool $breaking ): string {
		$own  = self::show( (int) ( $show['id'] ?? 0 ) );
		$room = self::newsroom( (int) ( $show['newsroom_id'] ?? 0 ) );
		$a    = (string) ( $show['approval'] ?? '' );
		$b    = (string) $room['level'];
		if ( $breaking ) {
			$a = (string) $own['breaking_level'] ? (string) $own['breaking_level'] : $a;
			$b = (string) $room['breaking_level'] ? (string) $room['breaking_level'] : $b;
		}
		// A commentary starts empty: its person has to write it before anybody approves.
		if ( 'analysis' === ( $show['format'] ?? '' ) && 'comment' === ( $show['commentary'] ?? '' ) ) {
			$a = 'human_required';
		}
		return self::strictest( $a, $b );
	}

	/**
	 * The stricter of two levels. An empty one does not count; an unknown one asks for a person.
	 *
	 * @param string $a Level.
	 * @param string $b Level or empty.
	 */
	public static function strictest( string $a, string $b ): string {
		$rank = static function ( string $level ): int {
			if ( '' === $level ) {
				return -1;
			}
			$found = array_search( $level, self::LEVELS, true );
			return false === $found ? count( self::LEVELS ) - 1 : (int) $found;
		};
		$best = max( $rank( $a ), $rank( $b ) );
		return self::LEVELS[ $best < 0 ? count( self::LEVELS ) - 1 : $best ];
	}

	/**
	 * Whether a level lets virtual staff approve.
	 *
	 * @param string $level Level.
	 */
	public static function is_automatic( string $level ): bool {
		return 'auto' === $level || 'auto_rules' === $level;
	}

	/**
	 * Stored values over the defaults.
	 *
	 * @param int                 $id       Post id.
	 * @param array<string,mixed> $defaults Defaults.
	 * @return array<string,mixed>
	 */
	private static function read( int $id, array $defaults ): array {
		$meta = $id > 0 ? get_post_meta( $id, self::META, true ) : array();
		return array_merge( $defaults, is_array( $meta ) ? array_intersect_key( $meta, $defaults ) : array() );
	}

	/**
	 * A scalar as string, anything else as empty string.
	 *
	 * @param mixed $value Value.
	 */
	private static function text( mixed $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
