<?php
/**
 * Wires the statistics into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Stats\Csv;
use Autonewshost\Stats\Report;

defined( 'ABSPATH' ) || exit;

/**
 * Menu entry and CSV download. The statistics show costs, so they need the right to see
 * costs and are limited to the same shows as the cost overview.
 */
final class StatsModule {

	/**
	 * Download action of admin-post.php.
	 */
	public const EXPORT = 'anh_stats_csv';

	/**
	 * Hooks everything. Only logged-in requests are handled.
	 */
	public static function register(): void {
		add_filter( 'anh_admin_pages', array( self::class, 'pages' ) );
		add_action( 'admin_post_' . self::EXPORT, array( self::class, 'download' ) );
	}

	/**
	 * Adds "Statistics" to the menu.
	 *
	 * @param array<string,array<string,mixed>> $pages Pages of other components.
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages( array $pages ): array {
		$pages[ StatsPages::SLUG ] = array(
			'title'      => __( 'Statistics', 'autonewshost' ),
			'capability' => Capabilities::VIEW_COSTS,
			'callback'   => array( StatsPages::class, 'render' ),
		);
		return $pages;
	}

	/**
	 * Shows and show ids the actor gets numbers of; null ids mean everything. Records of
	 * deleted shows belong to no newsroom, only administrators see those.
	 *
	 * @param Actor $actor Who looks.
	 * @return array{0:array<int,string>,1:int[]|null} Titles by show id, and ids.
	 */
	public static function scope( Actor $actor ): array {
		$shows = CostsPages::shows( $actor );
		$all   = ! $actor->is_virtual() && user_can( $actor->user_id, 'manage_options' );
		return array(
			array_map( static fn( array $show ): string => (string) $show['title'], $shows ),
			$all ? null : array_keys( $shows ),
		);
	}

	/**
	 * The CSV file of a period.
	 *
	 * @param Actor  $actor  Who asks.
	 * @param string $period Key of StatsPages::periods().
	 * @return string|\WP_Error
	 */
	public static function export( Actor $actor, string $period ) {
		if ( ! Matrix::allowed( $actor, Capabilities::VIEW_COSTS, null ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
		}
		list( $shows, $ids ) = self::scope( $actor );
		return Csv::build( Report::episodes( StatsPages::since( $period ), $ids ), $shows );
	}

	/**
	 * Checks nonce and rights and sends the file.
	 */
	public static function download(): void {
		check_admin_referer( self::EXPORT );
		$actor  = Actor::current();
		$period = isset( $_POST['period'] ) ? sanitize_key( wp_unslash( $_POST['period'] ) ) : '';
		$period = isset( StatsPages::periods()[ $period ] ) ? $period : StatsPages::DEFAULT_PERIOD;
		$csv    = $actor ? self::export( $actor, $period ) : null;
		if ( ! is_string( $csv ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="autonewshost-statistics-' . $period . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a file download, not HTML; Csv neutralises formulas.
		exit;
	}
}
