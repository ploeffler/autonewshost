<?php
/**
 * CSV export of the statistics.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * One line per episode. Column names are fixed and not translated, numbers use a point.
 */
final class Csv {

	/**
	 * The file as text, with a byte order mark so that spreadsheets read UTF-8.
	 *
	 * @param array<int,array<string,mixed>> $rows  Result of Report::episodes().
	 * @param array<int,string>              $shows Show id => title.
	 */
	public static function build( array $rows, array $shows ): string {
		$currencies = array();
		foreach ( $rows as $row ) {
			$currencies += $row['costs'];
		}
		$currencies = array_keys( $currencies );
		sort( $currencies );

		$head = array( 'episode_id', 'show_id', 'show', 'due_utc', 'status', 'published', 'views' );
		foreach ( $currencies as $currency ) {
			$head[] = 'cost_' . strtolower( $currency );
		}
		$lines = array( self::line( array_merge( $head, array( 'calls_without_price', 'posts_sent', 'posts_failed', 'jobs_failed' ) ) ) );

		foreach ( $rows as $row ) {
			$fields = array(
				$row['id'],
				$row['show_id'],
				$shows[ $row['show_id'] ] ?? '',
				gmdate( 'Y-m-d H:i', $row['time'] ),
				$row['status'],
				$row['published'] ? 1 : 0,
				$row['views'] ?? '',
			);
			foreach ( $currencies as $currency ) {
				$fields[] = number_format( ( $row['costs'][ $currency ] ?? 0 ) / 1000000, 6, '.', '' );
			}
			$lines[] = self::line( array_merge( $fields, array( $row['unpriced'], $row['posts'], $row['failed_posts'], $row['failed_jobs'] ) ) );
		}
		return "\xEF\xBB\xBF" . implode( '', $lines );
	}

	/**
	 * One line. Text that a spreadsheet would run as a formula is made harmless.
	 *
	 * @param array<int,int|string> $fields Values.
	 */
	private static function line( array $fields ): string {
		$cells = array();
		foreach ( $fields as $field ) {
			$text = (string) $field;
			if ( '' !== $text && str_contains( "=+-@\t\r", $text[0] ) ) {
				$text = "'" . $text;
			}
			$cells[] = preg_match( '/[",\r\n]/', $text ) ? '"' . str_replace( '"', '""', $text ) . '"' : $text;
		}
		return implode( ',', $cells ) . "\r\n";
	}
}
