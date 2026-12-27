<?php
/**
 * Screen of the statistics.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Approval\Status;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Stats\Report;
use Autonewshost\Usage\Budget;

defined( 'ABSPATH' ) || exit;

/**
 * Totals per show and the newest episodes.
 */
final class StatsPages {

	public const SLUG           = 'anh-stats';
	public const DEFAULT_PERIOD = '30d';

	/**
	 * Episodes listed on the screen; the CSV file has all of them.
	 */
	private const LISTED = 100;

	/**
	 * Translated periods: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function periods(): array {
		return array(
			'30d'   => __( 'Last 30 days', 'autonewshost' ),
			'month' => __( 'This month', 'autonewshost' ),
			'365d'  => __( 'Last 12 months', 'autonewshost' ),
		);
	}

	/**
	 * Start of a period.
	 *
	 * @param string   $period Key of periods().
	 * @param int|null $now    Unix time.
	 */
	public static function since( string $period, ?int $now = null ): int {
		if ( '365d' === $period ) {
			return Budget::day_start( ( $now ?? time() ) - 364 * DAY_IN_SECONDS );
		}
		return CostsPages::since( $period, $now );
	}

	/**
	 * Prints the screen.
	 */
	public static function render(): void {
		$actor = Actor::current();
		if ( ! $actor || ! Matrix::allowed( $actor, Capabilities::VIEW_COSTS, null ) ) {
			return;
		}
		$periods = self::periods();
		$period  = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects what is shown.
		$period  = isset( $periods[ $period ] ) ? $period : self::DEFAULT_PERIOD;

		list( $shows, $ids ) = StatsModule::scope( $actor );
		$rows                = Report::episodes( self::since( $period ), $ids );

		NewsroomForm::start( __( 'Statistics', 'autonewshost' ) );
		echo '<p>';
		foreach ( $periods as $key => $label ) {
			echo $key === $period
				? '<strong>' . esc_html( $label ) . '</strong> '
				: '<a href="' . esc_url(
					add_query_arg(
						array(
							'page'   => self::SLUG,
							'period' => $key,
						),
						admin_url( 'admin.php' )
					)
				) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="period" value="%s">', esc_attr( StatsModule::EXPORT ), esc_attr( $period ) );
		wp_nonce_field( StatsModule::EXPORT );
		echo '<button type="submit" class="button">' . esc_html__( 'Download as CSV', 'autonewshost' ) . '</button></form>';
		echo '<p class="description">' . esc_html__( 'Counts the episodes that were due in the period. Failed jobs and costs are only kept as long as the cleanup settings allow. Costs without an episode are on the page "Costs and operations".', 'autonewshost' ) . '</p>';
		if ( count( $rows ) >= Report::LIMIT ) {
			/* translators: %d: number of episodes. */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'Only the newest %d episodes are counted.', 'autonewshost' ), Report::LIMIT ) ) . '</p></div>';
		}

		self::by_show( $shows, Report::by_show( $rows ) );
		self::episodes( $shows, array_slice( $rows, 0, self::LISTED ) );
		NewsroomForm::end();
	}

	/**
	 * Totals per show.
	 *
	 * @param array<int,string>              $shows Titles.
	 * @param array<int,array<string,mixed>> $sums  Report::by_show().
	 */
	private static function by_show( array $shows, array $sums ): void {
		echo '<h2>' . esc_html__( 'By show', 'autonewshost' ) . '</h2>';
		self::table(
			array(
				__( 'Show', 'autonewshost' ),
				__( 'Episodes', 'autonewshost' ),
				__( 'Published', 'autonewshost' ),
				__( 'Views', 'autonewshost' ),
				__( 'Costs', 'autonewshost' ),
				__( 'Average per episode', 'autonewshost' ),
				__( 'Posts sent', 'autonewshost' ),
				__( 'Posts failed', 'autonewshost' ),
				__( 'Jobs failed', 'autonewshost' ),
			)
		);
		foreach ( $sums as $id => $sum ) {
			self::row(
				array(
					self::title( $shows, $id ),
					$sum['episodes'],
					$sum['published'],
					$sum['views'] ?? __( 'not available', 'autonewshost' ),
					self::money( $sum['costs'], $sum['unpriced'] ),
					self::money( $sum['average'], 0 ),
					$sum['posts'],
					$sum['failed_posts'],
					$sum['failed_jobs'],
				)
			);
		}
		self::table_end( count( $sums ), 9 );
	}

	/**
	 * The newest episodes.
	 *
	 * @param array<int,string>              $shows Titles.
	 * @param array<int,array<string,mixed>> $rows  Report::episodes().
	 */
	private static function episodes( array $shows, array $rows ): void {
		echo '<h2>' . esc_html__( 'Newest episodes', 'autonewshost' ) . '</h2>';
		self::table(
			array(
				__( 'Episode', 'autonewshost' ),
				__( 'State', 'autonewshost' ),
				__( 'Views', 'autonewshost' ),
				__( 'Costs', 'autonewshost' ),
				__( 'Posts sent', 'autonewshost' ),
				__( 'Posts failed', 'autonewshost' ),
				__( 'Jobs failed', 'autonewshost' ),
			)
		);
		$states = Status::labels();
		foreach ( $rows as $row ) {
			self::row(
				array(
					'#' . $row['id'] . ' · ' . self::title( $shows, $row['show_id'] ) . ' · ' . wp_date( 'Y-m-d H:i', $row['time'] ),
					$row['published'] ? __( 'Published', 'autonewshost' ) : ( $states[ $row['status'] ] ?? $row['status'] ),
					$row['views'] ?? __( 'not available', 'autonewshost' ),
					self::money( $row['costs'], $row['unpriced'] ),
					$row['posts'],
					$row['failed_posts'],
					$row['failed_jobs'],
				)
			);
		}
		self::table_end( count( $rows ), 7 );
	}

	/**
	 * Name of a show.
	 *
	 * @param array<int,string> $shows Titles.
	 * @param int               $id    Show.
	 */
	private static function title( array $shows, int $id ): string {
		return $shows[ $id ] ?? __( 'Deleted show', 'autonewshost' ) . ' #' . $id;
	}

	/**
	 * Amounts of all currencies, and how many calls have no known price.
	 *
	 * @param array<string,int> $costs    Millionths by currency.
	 * @param int               $unpriced Calls without a price.
	 */
	private static function money( array $costs, int $unpriced ): string {
		$parts = array();
		foreach ( $costs as $currency => $micro ) {
			$parts[] = number_format_i18n( $micro / 1000000, 2 ) . ' ' . $currency;
		}
		if ( $unpriced ) {
			/* translators: %d: number of calls. */
			$parts[] = sprintf( __( '%d calls without known costs', 'autonewshost' ), $unpriced );
		}
		return $parts ? implode( ', ', $parts ) : '–';
	}

	/**
	 * Opens a table.
	 *
	 * @param string[] $headings Column headings.
	 */
	private static function table( array $headings ): void {
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( $headings as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
	}

	/**
	 * One row of a table.
	 *
	 * @param array<int,int|string> $cells Values.
	 */
	private static function row( array $cells ): void {
		echo '<tr>';
		foreach ( $cells as $cell ) {
			echo '<td>' . esc_html( (string) $cell ) . '</td>';
		}
		echo '</tr>';
	}

	/**
	 * Closes a table, with a note if it has no rows.
	 *
	 * @param int $rows    Number of rows.
	 * @param int $columns Number of columns.
	 */
	private static function table_end( int $rows, int $columns ): void {
		if ( ! $rows ) {
			echo '<tr><td colspan="' . (int) $columns . '">' . esc_html__( 'No episodes in this period.', 'autonewshost' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
