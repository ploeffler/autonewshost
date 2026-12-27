<?php
/**
 * Archive by year, month and day.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Feed;

use Autonewshost\Episode\Blocks;
use Autonewshost\Episode\PostType;
use Autonewshost\Episode\Record;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode `[anh_archive]`, optionally `show="ID"`. The page it is on shows all years and
 * months; `anh_y`, `anh_m` and `anh_d` in the address narrow it down. No JavaScript needed.
 */
final class Archive {

	public const SHORTCODE = 'anh_archive';

	/**
	 * The shortcode.
	 *
	 * @param array<string,mixed>|string $atts Attribute show.
	 */
	public static function render( $atts = array() ): string {
		$show  = (int) ( is_array( $atts ) ? ( $atts['show'] ?? 0 ) : 0 );
		$year  = self::arg( 'anh_y' );
		$month = $year ? self::arg( 'anh_m' ) : 0;
		$day   = $month ? self::arg( 'anh_d' ) : 0;
		$base  = (string) get_permalink();
		// An address with an impossible date shows what is around it.
		$month = $month > 12 ? 0 : $month;
		$day   = $month && $day <= 31 ? $day : 0;

		wp_enqueue_style( Blocks::STYLE );
		$html = '<div class="anh-archive">' . self::feeds( $show ) . self::breadcrumb( $base, $year, $month, $day );
		if ( $month ) {
			$html .= self::episodes( $base, $show, $year, $month, $day );
		} else {
			$html .= self::months( $base, $show, $year );
		}
		return $html . '</div>';
	}

	/**
	 * Links to the feeds of the show, or of all shows with the channel "feed".
	 *
	 * @param int $show Show, 0 for all.
	 */
	private static function feeds( int $show ): string {
		$ids   = $show ? array( $show ) : get_posts(
			array(
				'post_type'   => \Autonewshost\Show\PostType::NAME,
				'post_status' => 'publish',
				'numberposts' => 50,
				'fields'      => 'ids',
			)
		);
		$items = '';
		foreach ( $ids as $id ) {
			$data = Rss::show( (int) $id );
			if ( $data ) {
				$items .= '<li>' . esc_html( $data['title'] ) . ': <a href="' . esc_url( Rss::url( (int) $id, Rss::PODCAST ) ) . '">' . esc_html__( 'Podcast feed', 'autonewshost' )
					. '</a> <a href="' . esc_url( Rss::url( (int) $id, Rss::VIDEO ) ) . '">' . esc_html__( 'Video feed', 'autonewshost' ) . '</a></li>';
			}
		}
		return '' === $items ? '' : '<ul class="anh-feeds">' . $items . '</ul>';
	}

	/**
	 * Where the visitor is.
	 *
	 * @param string $base  Address of the archive page.
	 * @param int    $year  Year, 0 for none.
	 * @param int    $month Month, 0 for none.
	 * @param int    $day   Day, 0 for none.
	 */
	private static function breadcrumb( string $base, int $year, int $month, int $day ): string {
		if ( ! $year ) {
			return '';
		}
		$links = array( self::link( $base, array(), __( 'All years', 'autonewshost' ) ), self::link( $base, array( $year ), (string) $year ) );
		if ( $month ) {
			$links[] = self::link( $base, array( $year, $month ), self::month_name( $month ) );
		}
		if ( $day ) {
			$links[] = self::link( $base, array( $year, $month, $day ), (string) $day );
		}
		return '<nav class="anh-breadcrumb" aria-label="' . esc_attr__( 'Archive', 'autonewshost' ) . '">' . implode( ' › ', $links ) . '</nav>';
	}

	/**
	 * Years with their months.
	 *
	 * @param string $base Address of the archive page.
	 * @param int    $show Show, 0 for all.
	 * @param int    $year Only this year, 0 for all.
	 */
	private static function months( string $base, int $show, int $year ): string {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', Retention::since() );
		$join  = $show ? $wpdb->prepare( "INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_anh_show_id' AND m.meta_value = %d", $show ) : '';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the join is prepared above.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT YEAR(p.post_date) AS y, MONTH(p.post_date) AS m FROM {$wpdb->posts} p {$join}
				WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_password = '' AND p.post_date_gmt >= %s
				ORDER BY y DESC, m DESC",
				PostType::NAME,
				Retention::days() ? $since : '1000-01-01 00:00:00'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$years = array();
		foreach ( $rows as $row ) {
			if ( ! $year || $year === (int) $row->y ) {
				$years[ (int) $row->y ][] = (int) $row->m;
			}
		}
		if ( ! $years ) {
			return self::none();
		}
		$html = '';
		foreach ( $years as $y => $months ) {
			$html .= '<h2>' . self::link( $base, array( $y ), (string) $y ) . '</h2><ul>';
			foreach ( $months as $m ) {
				$html .= '<li>' . self::link( $base, array( $y, $m ), self::month_name( $m ) ) . '</li>';
			}
			$html .= '</ul>';
		}
		return $html;
	}

	/**
	 * Episodes of a month or a day, grouped by day.
	 *
	 * @param string $base  Address of the archive page.
	 * @param int    $show  Show, 0 for all.
	 * @param int    $year  Year.
	 * @param int    $month Month.
	 * @param int    $day   Day, 0 for the whole month.
	 */
	private static function episodes( string $base, int $show, int $year, int $month, int $day ): string {
		$date  = array(
			'year'  => $year,
			'month' => $month,
		);
		$query = array(
			'post_type'   => PostType::NAME,
			'post_status' => 'publish',
			'numberposts' => -1,
			'date_query'  => array( $day ? $date + array( 'day' => $day ) : $date ),
		);
		if ( $show ) {
			$query['meta_key']   = '_anh_show_id'; // phpcs:ignore WordPress.DB.SlowDBQuery
			$query['meta_value'] = $show; // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$days = array();
		foreach ( get_posts( $query ) as $post ) {
			if ( ! Listing::allows( $post ) ) {
				continue;
			}
			$days[ (int) get_post_time( 'j', false, $post ) ][] = '<li><a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>'
				. ' <span class="anh-disclosure">' . esc_html( Record::disclosure( Record::get( $post->ID ) )['short'] ) . '</span></li>';
		}
		if ( ! $days ) {
			return self::none();
		}
		$html = '';
		foreach ( $days as $number => $items ) {
			$time  = (int) gmmktime( 12, 0, 0, $month, $number, $year );
			$html .= '<h2>' . self::link( $base, array( $year, $month, $number ), (string) wp_date( (string) get_option( 'date_format' ), $time ) ) . '</h2>'
				. '<ul class="anh-episodes">' . implode( '', $items ) . '</ul>';
		}
		return $html;
	}

	/**
	 * A link into the archive.
	 *
	 * @param string $base  Address of the archive page.
	 * @param int[]  $parts Year, month, day, as far as given.
	 * @param string $text  Link text.
	 */
	private static function link( string $base, array $parts, string $text ): string {
		$args = array();
		foreach ( array( 'anh_y', 'anh_m', 'anh_d' ) as $i => $name ) {
			$args[ $name ] = $parts[ $i ] ?? false;
		}
		return '<a href="' . esc_url( add_query_arg( $args, $base ) ) . '">' . esc_html( $text ) . '</a>';
	}

	/**
	 * Name of a month in the language of the site.
	 *
	 * @param int $month 1 to 12.
	 */
	private static function month_name( int $month ): string {
		return (string) wp_date( 'F', (int) gmmktime( 12, 0, 0, $month, 15, 2000 ) );
	}

	/**
	 * A number from the address.
	 *
	 * @param string $name Query argument.
	 */
	private static function arg( string $name ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public navigation, only a number is read.
		return isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ? absint( wp_unslash( $_GET[ $name ] ) ) : 0;
	}

	/**
	 * Nothing to show.
	 */
	private static function none(): string {
		return '<p class="anh-episodes-empty">' . esc_html__( 'No episodes found.', 'autonewshost' ) . '</p>';
	}
}
