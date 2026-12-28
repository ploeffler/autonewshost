<?php
/**
 * Post type for news sources (feeds and pages). There is no limit on how many
 * sources can be added.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Sources;

use Autonewshost\Newsdesk\Fetch\Cap;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the anh_source post type.
 */
final class SourcePostType {

	public const NAME = 'anh_source';

	/**
	 * Registers the post type and its meta fields.
	 */
	public static function register(): void {
		register_post_type(
			self::NAME,
			array(
				'labels'       => array(
					'name'          => __( 'Sources', 'autonewshost' ),
					'singular_name' => __( 'Source', 'autonewshost' ),
					'add_new_item'  => __( 'New source', 'autonewshost' ),
					'edit_item'     => __( 'Edit source', 'autonewshost' ),
					'all_items'     => __( 'Sources', 'autonewshost' ),
					'search_items'  => __( 'Search sources', 'autonewshost' ),
					'not_found'     => __( 'No sources found.', 'autonewshost' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_rest' => true,
				'menu_icon'    => 'dashicons-rss',
				'show_in_menu' => \Autonewshost\Admin\Menu::SLUG,
				// The REST controller of WordPress exposes registered meta fields only when the post type supports custom fields.
				'supports'     => array( 'title', 'custom-fields' ),
			)
		);

		foreach ( self::fields() as $key => $spec ) {
			register_post_meta(
				self::NAME,
				$key,
				array(
					'type'          => $spec[0],
					'single'        => true,
					'default'       => $spec[1],
					'show_in_rest'  => true,
					'auth_callback' => str_starts_with( $key, 'anh_nd_reliability' )
						? static fn(): bool => current_user_can( 'manage_options' )
						: static fn(): bool => current_user_can( 'edit_posts' ),
				)
			);
		}
	}

	/**
	 * Meta fields with type and default. Besides feed data, every source has
	 * verifiable attributes (owner, financing, genre, country, press council)
	 * instead of a left/right label.
	 *
	 * @return array<string,array{0:string,1:mixed}>
	 */
	public static function fields(): array {
		return array(
			'anh_nd_feed_url'         => array( 'string', '' ),
			'anh_nd_site_url'         => array( 'string', '' ),
			'anh_nd_language'         => array( 'string', 'de' ),
			'anh_nd_source_type'      => array( 'string', 'rss' ),
			'anh_nd_fetch_interval'   => array( 'integer', 15 ),
			'anh_nd_display_limit'    => array( 'string', '' ),
			'anh_nd_fulltext'         => array( 'boolean', false ),
			'anh_nd_active'           => array( 'boolean', true ),
			'anh_nd_breaking_feed'    => array( 'boolean', false ),
			'anh_nd_cap_severity'     => array( 'string', 'severe' ),
			'anh_nd_owner'            => array( 'string', '' ),
			'anh_nd_financing'        => array( 'string', '' ),
			'anh_nd_genre'            => array( 'string', '' ),
			'anh_nd_country'          => array( 'string', '' ),
			'anh_nd_press_council'    => array( 'string', '' ),
			'anh_nd_filter_rules'     => array( 'string', '' ),
			'anh_nd_page_rules'       => array( 'string', '' ),
			'anh_nd_search_query'     => array( 'string', '' ),
			'anh_nd_section'          => array( 'string', '' ),
			'anh_nd_role'             => array( 'string', 'news' ),
			'anh_nd_license_note'     => array( 'string', '' ),
			'anh_nd_reliability'      => array( 'string', 'normal' ),
			'anh_nd_reliability_note' => array( 'string', '' ),
			'anh_nd_last_fetch'       => array( 'integer', 0 ),
			'anh_nd_last_error'       => array( 'string', '' ),
			'anh_nd_fail_count'       => array( 'integer', 0 ),
			'anh_nd_last_count'       => array( 'integer', 0 ),
			'anh_nd_last_new'         => array( 'integer', 0 ),
		);
	}

	/**
	 * Whether a source is classified as secured (official primary source).
	 *
	 * @param int $source_id Source post id.
	 */
	public static function is_secured( int $source_id ): bool {
		return 'secured' === get_post_meta( $source_id, 'anh_nd_reliability', true );
	}

	/**
	 * Whether a source is an alert feed (civil protection, weather, CERT and
	 * product warnings). Alert feeds are collected but kept out of grouping,
	 * breaking news and the cross-source check.
	 *
	 * @param int $source_id Source post id.
	 */
	public static function is_alert( int $source_id ): bool {
		return 'alert' === get_post_meta( $source_id, 'anh_nd_role', true );
	}

	/**
	 * Choices for the role of a source.
	 *
	 * @return array<string,string>
	 */
	public static function role_options(): array {
		return array(
			'news'  => __( 'news source (grouped and checked)', 'autonewshost' ),
			'alert' => __( 'alert feed (warnings and alarms, collected but not checked as news)', 'autonewshost' ),
		);
	}

	/**
	 * Choices for the CAP severity that counts as breaking news for a source.
	 *
	 * @return array<string,string>
	 */
	public static function cap_severity_options(): array {
		return Cap::level_options();
	}

	/**
	 * Choices for reliability. Only administrators may set "secured".
	 *
	 * @return array<string,string>
	 */
	public static function reliability_options(): array {
		return array(
			'normal'  => __( 'normal', 'autonewshost' ),
			'secured' => __( 'secured (official or primary source)', 'autonewshost' ),
		);
	}

	/**
	 * Choices for financing.
	 *
	 * @return array<string,string>
	 */
	public static function financing_options(): array {
		return array(
			''           => __( 'unknown', 'autonewshost' ),
			'private'    => __( 'commercial', 'autonewshost' ),
			'public'     => __( 'public service (licence fee)', 'autonewshost' ),
			'state'      => __( 'state-run', 'autonewshost' ),
			'nonprofit'  => __( 'non-profit/foundation', 'autonewshost' ),
			'membership' => __( 'members/subscriptions/donations', 'autonewshost' ),
			'party'      => __( 'party or association', 'autonewshost' ),
		);
	}

	/**
	 * Choices for genre.
	 *
	 * @return array<string,string>
	 */
	public static function genre_options(): array {
		return array(
			''          => __( 'unknown', 'autonewshost' ),
			'agency'    => __( 'news agency', 'autonewshost' ),
			'broadcast' => __( 'broadcaster', 'autonewshost' ),
			'quality'   => __( 'daily/weekly newspaper', 'autonewshost' ),
			'tabloid'   => __( 'tabloid', 'autonewshost' ),
			'regional'  => __( 'regional outlet', 'autonewshost' ),
			'online'    => __( 'online-only outlet', 'autonewshost' ),
			'trade'     => __( 'trade publication', 'autonewshost' ),
			'official'  => __( 'authority/institution', 'autonewshost' ),
			'blog'      => __( 'blog/newsletter', 'autonewshost' ),
		);
	}

	/**
	 * Choices for press council membership.
	 *
	 * @return array<string,string>
	 */
	public static function press_council_options(): array {
		return array(
			''    => __( 'unknown', 'autonewshost' ),
			'yes' => __( 'member of a press council', 'autonewshost' ),
			'no'  => __( 'no press council', 'autonewshost' ),
		);
	}
}
