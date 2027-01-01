<?php
/**
 * Which saying a show takes next.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

defined( 'ABSPATH' ) || exit;

/**
 * The choice among the sayings that may go on air: the one for the date, the one waiting longest,
 * or one of them that the day picks. Nothing comes twice within the time the show has set; a
 * saying for a fixed day may come again every year. Pure logic without WordPress.
 */
final class Pick {

	public const BY_DATE   = 'date';
	public const BY_ROW    = 'row';
	public const BY_RANDOM = 'random';

	/**
	 * The ways to choose.
	 */
	public const SELECTIONS = array( self::BY_DATE, self::BY_ROW, self::BY_RANDOM );

	/**
	 * The saying for now, null if none may go on air.
	 *
	 * @param Saying[]            $sayings     Sayings of one source.
	 * @param string              $selection   One of SELECTIONS.
	 * @param int                 $repeat_days Days a saying stays out of use after it ran.
	 * @param \DateTimeImmutable  $now         Time of the broadcast.
	 * @param string              $language    Language of the episode.
	 * @param string              $seed        Some fixed text, so a random choice is the same all day.
	 */
	public static function choose( array $sayings, string $selection, int $repeat_days, \DateTimeImmutable $now, string $language, string $seed = '' ): ?Saying {
		$open = array_values(
			array_filter(
				array_filter( $sayings, static fn( $saying ): bool => $saying instanceof Saying ),
				static fn( Saying $saying ): bool => $saying->usable( $language ) && self::free( $saying, $repeat_days, $now )
			)
		);
		if ( ! $open ) {
			return null;
		}
		$dated = array_values( array_filter( $open, static fn( Saying $saying ): bool => $now->format( 'm-d' ) === $saying->day ) );
		if ( self::BY_DATE === $selection && $dated ) {
			return self::oldest( $dated );
		}
		if ( self::BY_RANDOM === $selection ) {
			return self::shuffle( $open, $seed . '|' . $now->format( 'Y-m-d' ) );
		}
		return self::oldest( $open );
	}

	/**
	 * Whether the repeat rule allows the saying now: never used, long enough ago, or bound to
	 * today's date and not used today.
	 *
	 * @param Saying             $saying      Saying.
	 * @param int                $repeat_days Days it stays out of use.
	 * @param \DateTimeImmutable $now         Time.
	 */
	public static function free( Saying $saying, int $repeat_days, \DateTimeImmutable $now ): bool {
		if ( $saying->used_at <= 0 ) {
			return true;
		}
		$used = ( new \DateTimeImmutable( '@' . $saying->used_at ) )->setTimezone( $now->getTimezone() );
		// Not twice on one day, whatever the repeat rule says.
		if ( $used->format( 'Y-m-d' ) === $now->format( 'Y-m-d' ) ) {
			return false;
		}
		if ( '' !== $saying->day && $saying->day === $now->format( 'm-d' ) ) {
			return true;
		}
		return $saying->used_at <= $now->getTimestamp() - max( 1, $repeat_days ) * DAY_IN_SECONDS;
	}

	/**
	 * The saying waiting longest, the lowest id among equals.
	 *
	 * @param Saying[] $sayings Sayings.
	 */
	private static function oldest( array $sayings ): Saying {
		usort(
			$sayings,
			static function ( Saying $a, Saying $b ): int {
				if ( $a->used_at !== $b->used_at ) {
					return $a->used_at <=> $b->used_at;
				}
				return $a->id <=> $b->id;
			}
		);
		return $sayings[0];
	}

	/**
	 * The same one all day: the order comes from the date and the text, never from the clock.
	 *
	 * @param Saying[] $sayings Sayings.
	 * @param string   $seed    Fixed text.
	 */
	private static function shuffle( array $sayings, string $seed ): Saying {
		usort(
			$sayings,
			static fn( Saying $a, Saying $b ): int => strcmp( hash( 'sha256', $seed . $a->hash() ), hash( 'sha256', $seed . $b->hash() ) )
		);
		return $sayings[0];
	}
}
