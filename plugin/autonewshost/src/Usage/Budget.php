<?php
/**
 * Cost limits of a show, per day and per month.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Usage;

use Autonewshost\Approval\Check;
use Autonewshost\Approval\Policy;
use Autonewshost\Data\Usage;

defined( 'ABSPATH' ) || exit;

/**
 * The daily limit is part of the release settings (Approval\Policy) and always set; 0 pauses
 * the show. The monthly limit lives in the post meta `_anh_budget` and is optional.
 * "Today" and "this month" follow the site time zone. Only US dollars are counted, the
 * currency Cross-Source Fact Check reports.
 *
 * Callers of save() check capability and nonce.
 */
final class Budget {

	public const META = '_anh_budget';

	/**
	 * Monthly limit of a show in US dollars; null if there is none.
	 *
	 * @param int $show_id Show.
	 */
	public static function monthly( int $show_id ): ?float {
		$meta  = $show_id > 0 ? get_post_meta( $show_id, self::META, true ) : array();
		$value = is_array( $meta ) ? ( $meta['max_month_usd'] ?? null ) : null;
		return is_numeric( $value ) ? max( 0.0, (float) $value ) : null;
	}

	/**
	 * Stores both limits of a show.
	 *
	 * @param int    $show_id Show.
	 * @param string $daily   Amount in US dollars.
	 * @param string $monthly Amount in US dollars, empty for no monthly limit.
	 * @return bool False, and nothing is stored, if an amount is not a number of 0 or more.
	 */
	public static function save( int $show_id, string $daily, string $monthly ): bool {
		$day   = self::amount( $daily );
		$month = '' === trim( $monthly ) ? null : self::amount( $monthly );
		if ( null === $day || ( null === $month && '' !== trim( $monthly ) ) ) {
			return false;
		}
		Policy::save_show( $show_id, array( 'max_cost_usd' => (string) $day ) + Policy::show( $show_id ) );
		update_post_meta( $show_id, self::META, array( 'max_month_usd' => $month ) );
		return true;
	}

	/**
	 * Whether paid work may start for a show. Without a limit above 0 nothing starts.
	 *
	 * @param int      $show_id Show.
	 * @param int|null $now     Unix time.
	 * @return Check Rule "cost", with the amounts as detail.
	 */
	public static function check( int $show_id, ?int $now = null ): Check {
		$daily = (float) Policy::show( $show_id )['max_cost_usd'];
		$spent = self::spent( $show_id, self::day_start( $now ) );
		$ok    = self::below( $spent, $daily );
		$text  = sprintf( '%.2f / %.2f USD', $spent / 1000000, $daily );

		$monthly = self::monthly( $show_id );
		if ( null !== $monthly ) {
			$spent = self::spent( $show_id, self::month_start( $now ) );
			$ok    = $ok && self::below( $spent, $monthly );
			$text .= sprintf( ', %.2f / %.2f USD', $spent / 1000000, $monthly );
		}
		return new Check( 'cost', $ok, true, $text );
	}

	/**
	 * Costs of a show since a time, in millionths of a US dollar.
	 *
	 * @param int $show_id Show.
	 * @param int $since   Unix time.
	 */
	public static function spent( int $show_id, int $since ): int {
		return (int) ( Usage::totals( $since, $show_id )['USD']['cost_micro'] ?? 0 );
	}

	/**
	 * Midnight of today.
	 *
	 * @param int|null $now Unix time.
	 */
	public static function day_start( ?int $now = null ): int {
		return self::local( $now )->setTime( 0, 0 )->getTimestamp();
	}

	/**
	 * Midnight of the first day of this month.
	 *
	 * @param int|null $now Unix time.
	 */
	public static function month_start( ?int $now = null ): int {
		return self::local( $now )->modify( 'first day of this month' )->setTime( 0, 0 )->getTimestamp();
	}

	/**
	 * The time in the site time zone.
	 *
	 * @param int|null $now Unix time.
	 */
	public static function local( ?int $now = null ): \DateTimeImmutable {
		return ( new \DateTimeImmutable( '@' . ( $now ?? time() ) ) )->setTimezone( wp_timezone() );
	}

	/**
	 * Whether costs are still below a limit. A limit of 0 is never open.
	 *
	 * @param int   $spent Millionths of a dollar.
	 * @param float $limit Dollars.
	 */
	private static function below( int $spent, float $limit ): bool {
		return $spent < (int) round( $limit * 1000000 );
	}

	/**
	 * A typed amount, "2,50" included; null if it is none.
	 *
	 * @param string $text Input.
	 */
	private static function amount( string $text ): ?float {
		$text = str_replace( ',', '.', trim( $text ) );
		if ( ! is_numeric( $text ) || (float) $text < 0 || ! is_finite( (float) $text ) ) {
			return null;
		}
		return (float) $text;
	}
}
