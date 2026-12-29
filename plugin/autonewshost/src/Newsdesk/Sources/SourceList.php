<?php
/**
 * What a list of sources needs: status, views and names of the types.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Sources;

use Autonewshost\Newsdesk\Fetch\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Used by the workspace.
 */
final class SourceList {

	/**
	 * Status of a source for the list: inactive, new, error, stale (active, but
	 * not fetched for more than a day) or ok.
	 *
	 * @param bool   $active Active.
	 * @param int    $last   Time of the last fetch, 0 = never.
	 * @param string $error  Last error.
	 * @param int    $now    Current time.
	 * @param int    $fails  Failed fetches in a row; an error counts from the threshold, fewer give "warning".
	 */
	public static function state( bool $active, int $last, string $error, int $now, int $fails = 0 ): string {
		if ( ! $active ) {
			return 'inactive';
		}
		if ( ! $last ) {
			return 'new';
		}
		if ( FailCount::is_error( $fails, $error ) ) {
			return 'error';
		}
		if ( '' !== $error && $fails > 0 ) {
			return 'warning';
		}
		return $now - $last > DAY_IN_SECONDS ? 'stale' : 'ok';
	}

	/**
	 * Views of the list: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function view_labels(): array {
		return array(
			'active'   => __( 'Active', 'autonewshost' ),
			'inactive' => __( 'Inactive', 'autonewshost' ),
			'error'    => __( 'With errors', 'autonewshost' ),
			'stale'    => __( 'Not fetched for a day', 'autonewshost' ),
		);
	}

	/**
	 * Meta query of a view; empty for unknown views.
	 *
	 * @param string $view Key from view_labels().
	 * @param int    $now  Current time.
	 * @return array<int|string,mixed>
	 */
	public static function view_meta_query( string $view, int $now ): array {
		// A source without the field counts as active (default of the field).
		$active = array(
			'relation' => 'OR',
			array(
				'key'     => 'anh_nd_active',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'   => 'anh_nd_active',
				'value' => '1',
			),
		);
		switch ( $view ) {
			case 'active':
				return array( $active );
			case 'inactive':
				return array(
					array(
						'key'     => 'anh_nd_active',
						'value'   => array( '', '0' ),
						'compare' => 'IN',
					),
				);
			case 'error':
				return array(
					$active,
					array(
						'key'     => 'anh_nd_last_error',
						'value'   => '',
						'compare' => '!=',
					),
					array(
						'key'     => FailCount::META,
						'value'   => FailCount::threshold(),
						'type'    => 'NUMERIC',
						'compare' => '>=',
					),
				);
			case 'stale':
				return array(
					$active,
					array(
						'relation' => 'OR',
						array(
							'key'     => 'anh_nd_last_fetch',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => 'anh_nd_last_fetch',
							'value'   => $now - DAY_IN_SECONDS,
							'type'    => 'NUMERIC',
							'compare' => '<',
						),
					),
				);
		}
		return array();
	}

	/**
	 * Domain of a source: host of the feed address, the website when there is no feed address.
	 *
	 * @param int $source_id Source id.
	 */
	public static function domain( int $source_id ): string {
		$url = (string) get_post_meta( $source_id, 'anh_nd_feed_url', true );
		if ( '' === $url ) {
			$url = (string) get_post_meta( $source_id, 'anh_nd_site_url', true );
		}
		return Url::host( $url );
	}

	/**
	 * Names of the source types.
	 *
	 * @return array<string,string>
	 */
	public static function type_labels(): array {
		return array(
			'rss'     => __( 'Feed (RSS or Atom)', 'autonewshost' ),
			'sitemap' => __( 'Sitemap or news sitemap', 'autonewshost' ),
			'page'    => __( 'Links from a web page (no feed)', 'autonewshost' ),
			'search'  => __( 'News search (connector, or Yep as replacement; needs a limit)', 'autonewshost' ),
			'cap'     => __( 'Alert (CAP document or feed with CAP links)', 'autonewshost' ),
		);
	}
}
