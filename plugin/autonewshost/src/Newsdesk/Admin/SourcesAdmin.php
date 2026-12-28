<?php
/**
 * Source management: edit box with feed data and source attributes, status
 * columns in the list, and import of OPML files or URL lists with feed discovery.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Admin;

use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Fetch\FullText;
use Autonewshost\Newsdesk\Fetch\Tier;
use Autonewshost\Newsdesk\Fetch\Url;
use Autonewshost\Newsdesk\Publish\Images;
use Autonewshost\Newsdesk\Sources\Assignment;
use Autonewshost\Newsdesk\Sources\Catalog;
use Autonewshost\Newsdesk\Sources\Discovery;
use Autonewshost\Newsdesk\Sources\Exporter;
use Autonewshost\Newsdesk\Sources\FailCount;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsdesk\Sources\Folders;
use Autonewshost\Newsdesk\Sources\SourcePostType;
use Autonewshost\Newsroom\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens for anh_source.
 */
final class SourcesAdmin {

	public const IMPORT_SLUG = 'anh-nd-import';
	private const NOTICE     = 'anh_nd_import_notice';

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes_' . SourcePostType::NAME, array( self::class, 'meta_box' ) );
		add_action( 'save_post_' . SourcePostType::NAME, array( self::class, 'save' ), 10, 2 );
		add_filter( 'manage_' . SourcePostType::NAME . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . SourcePostType::NAME . '_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_action( 'admin_menu', array( self::class, 'menu' ), 15 );
		add_action( 'admin_post_anh_nd_import', array( self::class, 'action_import' ) );
		add_action( 'admin_post_anh_nd_import_catalog', array( self::class, 'action_import_catalog' ) );
		add_action( 'admin_post_anh_nd_export', array( self::class, 'action_export' ) );
		add_action( 'manage_posts_extra_tablenav', array( self::class, 'export_link' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_filter( 'parent_file', array( self::class, 'parent_file' ) );
		add_action( 'restrict_manage_posts', array( self::class, 'folder_filter' ) );
		add_action( 'restrict_manage_posts', array( self::class, 'attribute_filters' ), 11 );
		add_filter( 'views_edit-' . SourcePostType::NAME, array( self::class, 'views' ) );
		add_action( 'pre_get_posts', array( self::class, 'filter_query' ) );
		add_filter( 'posts_search', array( self::class, 'search_feed_url' ), 10, 2 );
		add_filter( 'manage_edit-' . SourcePostType::NAME . '_sortable_columns', array( self::class, 'sortable' ) );
		add_filter( 'bulk_actions-edit-' . SourcePostType::NAME, array( self::class, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-' . SourcePostType::NAME, array( self::class, 'handle_bulk' ), 10, 3 );
		add_action( Folders::TAXONOMY . '_add_form_fields', array( self::class, 'folder_add_fields' ) );
		add_action( Folders::TAXONOMY . '_edit_form_fields', array( self::class, 'folder_edit_fields' ) );
		add_action( 'created_' . Folders::TAXONOMY, array( self::class, 'folder_save' ) );
		add_action( 'edited_' . Folders::TAXONOMY, array( self::class, 'folder_save' ) );
	}

	/**
	 * Explains the filter rule syntax.
	 */
	public static function rules_help(): void {
		echo '<p class="description">' . esc_html__( 'One rule per line: "keyword: text", "section: name", "language: de" or "age: 7d" (h, d, w). A leading minus excludes: "-keyword: horoscope". Several include rules of the same kind are alternatives, different kinds must all match; any exclude rule drops the item. Items without section, language or date are not dropped by rules about them. Lines starting with # are comments. Rules apply when feeds are fetched.', 'autonewshost' ) . '</p>';
	}

	/**
	 * Keeps the Autonewshost menu open on the folders screen.
	 *
	 * @param string $parent_file Parent file.
	 */
	public static function parent_file( string $parent_file ): string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && Folders::TAXONOMY === $screen->taxonomy ? EventsPage::PARENT : $parent_file;
	}

	/**
	 * Folder dropdown above the source list.
	 *
	 * @param string $post_type Post type of the list.
	 */
	public static function folder_filter( string $post_type ): void {
		if ( SourcePostType::NAME !== $post_type ) {
			return;
		}
		wp_dropdown_categories(
			array(
				'taxonomy'        => Folders::TAXONOMY,
				'name'            => Folders::TAXONOMY,
				'value_field'     => 'slug',
				'show_option_all' => __( 'All folders', 'autonewshost' ),
				'hide_empty'      => false,
				'hierarchical'    => true,
				'selected'        => isset( $_GET[ Folders::TAXONOMY ] ) ? sanitize_title( wp_unslash( $_GET[ Folders::TAXONOMY ] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter.
			)
		);
	}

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
	 * Adds the status views with counts ("All | Active (290) | With errors (7)").
	 *
	 * @param array<string,string> $views Views.
	 * @return array<string,string>
	 */
	public static function views( array $views ): array {
		$current = isset( $_GET['anh_nd_view'] ) ? sanitize_key( wp_unslash( $_GET['anh_nd_view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		foreach ( self::view_labels() as $key => $label ) {
			$query                     = new \WP_Query(
				array(
					'post_type'              => SourcePostType::NAME,
					'post_status'            => 'any',
					'fields'                 => 'ids',
					'posts_per_page'         => 1,
					'update_post_term_cache' => false,
					'update_post_meta_cache' => false,
					'meta_query'             => self::view_meta_query( $key, time() ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- counts for the list views.
				)
			);
			$views[ 'anh_nd_' . $key ] = '<a href="' . esc_url( add_query_arg( 'anh_nd_view', $key, admin_url( 'edit.php?post_type=' . SourcePostType::NAME ) ) ) . '"' . ( $current === $key ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . (int) $query->found_posts . ')</span></a>';
		}
		return $views;
	}

	/**
	 * Language and country filters above the list.
	 *
	 * @param string $post_type Post type of the list.
	 */
	public static function attribute_filters( string $post_type ): void {
		if ( SourcePostType::NAME !== $post_type ) {
			return;
		}
		global $wpdb;
		foreach ( array(
			'anh_nd_language' => __( 'All languages', 'autonewshost' ),
			'anh_nd_country'  => __( 'All countries', 'autonewshost' ),
		) as $key => $all ) {
			$values = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' ORDER BY meta_value LIMIT 200", $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- distinct values for a filter.
			if ( ! $values ) {
				continue;
			}
			$chosen = isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter.
			echo '<select name="' . esc_attr( $key ) . '" aria-label="' . esc_attr( $all ) . '"><option value="">' . esc_html( $all ) . '</option>';
			foreach ( $values as $value ) {
				echo '<option value="' . esc_attr( $value ) . '"' . selected( $chosen, $value, false ) . '>' . esc_html( $value ) . '</option>';
			}
			echo '</select>';
		}
	}

	/**
	 * Applies view, language, country and sorting to the source list.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function filter_query( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || SourcePostType::NAME !== $query->get( 'post_type' ) ) {
			return;
		}
		$meta = (array) $query->get( 'meta_query' );
		$view = isset( $_GET['anh_nd_view'] ) ? sanitize_key( wp_unslash( $_GET['anh_nd_view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter.
		if ( isset( self::view_labels()[ $view ] ) ) {
			$meta[] = self::view_meta_query( $view, time() );
		}
		foreach ( array( 'anh_nd_language', 'anh_nd_country' ) as $key ) {
			$value = isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter.
			if ( '' !== $value ) {
				$meta[] = array(
					'key'   => $key,
					'value' => $value,
				);
			}
		}
		if ( $meta ) {
			$query->set( 'meta_query', $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin list filter.
		}
		$sorts = array(
			'anh_nd_status'  => array( 'anh_nd_last_fetch', 'meta_value_num' ),
			'anh_nd_country' => array( 'anh_nd_country', 'meta_value' ),
		);
		$order = (string) $query->get( 'orderby' );
		if ( isset( $sorts[ $order ] ) ) {
			$query->set( 'meta_key', $sorts[ $order ][0] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin list sorting.
			$query->set( 'orderby', $sorts[ $order ][1] );
		}
	}

	/**
	 * Also finds sources by the address of their feed.
	 *
	 * @param string    $search Search clause.
	 * @param \WP_Query $query  Query.
	 */
	public static function search_feed_url( string $search, \WP_Query $query ): string {
		global $wpdb;
		if ( '' === $search || ! is_admin() || ! $query->is_main_query() || SourcePostType::NAME !== $query->get( 'post_type' ) || '' === (string) $query->get( 's' ) ) {
			return $search;
		}
		$like = '%' . $wpdb->esc_like( (string) $query->get( 's' ) ) . '%';
		$sub  = $wpdb->prepare( "{$wpdb->posts}.ID IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('anh_nd_feed_url','anh_nd_site_url') AND meta_value LIKE %s)", $like ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names only.
		return preg_replace( '/^\s*AND\s*\(/', ' AND ( ' . $sub . ' OR ', $search, 1 );
	}

	/**
	 * Sortable columns.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public static function sortable( array $columns ): array {
		$columns['anh_nd_status'] = 'anh_nd_status';
		$columns['anh_nd_attrs']  = 'anh_nd_country';
		return $columns;
	}

	/**
	 * Bulk actions for the source list.
	 *
	 * @param array<string,string> $actions Actions.
	 * @return array<string,string>
	 */
	public static function bulk_actions( array $actions ): array {
		return $actions + array(
			'anh_nd_activate'     => __( 'Activate', 'autonewshost' ),
			'anh_nd_deactivate'   => __( 'Deactivate', 'autonewshost' ),
			'anh_nd_fulltext_on'  => __( 'Load article text: on', 'autonewshost' ),
			'anh_nd_fulltext_off' => __( 'Load article text: off', 'autonewshost' ),
			'anh_nd_interval_15'  => __( 'Fetch every 15 minutes', 'autonewshost' ),
			'anh_nd_interval_30'  => __( 'Fetch every 30 minutes', 'autonewshost' ),
			'anh_nd_interval_60'  => __( 'Fetch every hour', 'autonewshost' ),
			'anh_nd_interval_360' => __( 'Fetch every 6 hours', 'autonewshost' ),
			'anh_nd_clear_errors' => __( 'Reset fetch errors', 'autonewshost' ),
		);
	}

	/**
	 * Applies a bulk action to the selected sources.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param int[]  $ids      Selected ids.
	 */
	public static function handle_bulk( string $redirect, string $action, array $ids ): string {
		$settings = array(
			'anh_nd_activate'     => array( 'active' => true ),
			'anh_nd_deactivate'   => array( 'active' => false ),
			'anh_nd_fulltext_on'  => array( 'fulltext' => true ),
			'anh_nd_fulltext_off' => array( 'fulltext' => false ),
			'anh_nd_interval_15'  => array( 'interval' => 15 ),
			'anh_nd_interval_30'  => array( 'interval' => 30 ),
			'anh_nd_interval_60'  => array( 'interval' => 60 ),
			'anh_nd_interval_360' => array( 'interval' => 360 ),
			'anh_nd_clear_errors' => array( 'clear_errors' => true ),
		)[ $action ] ?? null;
		if ( null === $settings || ! current_user_can( 'manage_options' ) ) {
			return $redirect;
		}
		Folders::apply( array_map( 'intval', $ids ), $settings );
		return add_query_arg( 'anh_nd_bulk', count( $ids ), $redirect );
	}

	/**
	 * Fields when adding a folder.
	 */
	public static function folder_add_fields(): void {
		echo '<div class="form-field"><label for="anh_nd_folder_rules">' . esc_html__( 'Filter rules', 'autonewshost' ) . '</label><textarea id="anh_nd_folder_rules" name="anh_nd_folder_rules" rows="4"></textarea>';
		self::rules_help();
		echo '</div>';
		self::folder_apply_fields( false );
	}

	/**
	 * Fields when editing a folder.
	 *
	 * @param \WP_Term $term Folder.
	 */
	public static function folder_edit_fields( \WP_Term $term ): void {
		echo '<tr class="form-field"><th><label for="anh_nd_folder_rules">' . esc_html__( 'Filter rules', 'autonewshost' ) . '</label></th><td><textarea id="anh_nd_folder_rules" name="anh_nd_folder_rules" rows="4" class="large-text code">' . esc_textarea( (string) get_term_meta( $term->term_id, Folders::RULES, true ) ) . '</textarea>';
		self::rules_help();
		echo '</td></tr>';
		self::folder_apply_fields( true );
	}

	/**
	 * Shared settings that are applied to every source in the folder when saved.
	 *
	 * @param bool $table Render as table rows.
	 */
	private static function folder_apply_fields( bool $table ): void {
		$choices = array(
			''  => __( '– leave unchanged –', 'autonewshost' ),
			'1' => __( 'on', 'autonewshost' ),
			'0' => __( 'off', 'autonewshost' ),
		);
		$fields  = array(
			'anh_nd_folder_active'   => __( 'Active', 'autonewshost' ),
			'anh_nd_folder_fulltext' => __( 'Load article text', 'autonewshost' ),
		);
		wp_nonce_field( 'anh_nd_folder', 'anh_nd_folder_nonce' );
		foreach ( $fields as $name => $label ) {
			echo $table ? '<tr class="form-field"><th><label for="' . esc_attr( $name ) . '">' : '<div class="form-field"><label for="' . esc_attr( $name ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
			echo esc_html( $label ) . ( $table ? '</label></th><td>' : '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
			self::select( $name, $choices, '' );
			echo $table ? '</td></tr>' : '</div>';
		}
		echo $table ? '<tr class="form-field"><th><label for="anh_nd_folder_interval">' : '<div class="form-field"><label for="anh_nd_folder_interval">'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
		echo esc_html__( 'Fetch interval (minutes)', 'autonewshost' ) . ( $table ? '</label></th><td>' : '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
		echo '<input type="number" min="1" max="1440" id="anh_nd_folder_interval" name="anh_nd_folder_interval" value="">';
		echo '<p class="description">' . esc_html__( 'Values you choose here are set on all sources in this folder and its subfolders when you save. Empty or unchanged leaves them as they are.', 'autonewshost' ) . '</p>';
		echo $table ? '</td></tr>' : '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
	}

	/**
	 * Saves folder rules and applies shared settings.
	 *
	 * @param int $term_id Folder id.
	 */
	public static function folder_save( int $term_id ): void {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['anh_nd_folder_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['anh_nd_folder_nonce'] ) ), 'anh_nd_folder' ) ) {
			return;
		}
		$value    = static fn( string $key ): string => isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		update_term_meta( $term_id, Folders::RULES, $value( 'anh_nd_folder_rules' ) );
		$settings = array();
		foreach ( array(
			'active'   => 'anh_nd_folder_active',
			'fulltext' => 'anh_nd_folder_fulltext',
		) as $key => $field ) {
			if ( in_array( $value( $field ), array( '0', '1' ), true ) ) {
				$settings[ $key ] = '1' === $value( $field );
			}
		}
		if ( (int) $value( 'anh_nd_folder_interval' ) > 0 ) {
			$settings['interval'] = (int) $value( 'anh_nd_folder_interval' );
		}
		if ( $settings ) {
			Folders::apply( Folders::source_ids( $term_id ), $settings );
		}
	}

	/**
	 * Shows a pending message after saving a source.
	 */
	public static function notice(): void {
		if ( isset( $_GET['anh_nd_bulk'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			/* translators: %d: number of sources */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d source updated.', '%d sources updated.', (int) $_GET['anh_nd_bulk'], 'autonewshost' ), (int) $_GET['anh_nd_bulk'] ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$key     = 'anh_nd_source_notice_' . get_current_user_id();
		$message = get_transient( $key );
		if ( $message ) {
			delete_transient( $key );
			echo '<div class="notice notice-warning"><p>' . esc_html( $message ) . '</p></div>';
		}
	}

	/**
	 * Adds the import page.
	 */
	public static function menu(): void {
		add_submenu_page( EventsPage::PARENT, __( 'Folders', 'autonewshost' ), __( 'Folders', 'autonewshost' ), 'manage_options', 'edit-tags.php?taxonomy=' . Folders::TAXONOMY . '&post_type=' . SourcePostType::NAME );
		add_submenu_page( EventsPage::PARENT, __( 'Import and export sources', 'autonewshost' ), __( 'Import / export', 'autonewshost' ), 'manage_options', self::IMPORT_SLUG, array( self::class, 'render_import' ) );
	}

	/**
	 * Adds the edit box.
	 */
	public static function meta_box(): void {
		add_meta_box( 'anh-nd-source', __( 'Feed and source details', 'autonewshost' ), array( self::class, 'render_box' ), SourcePostType::NAME, 'normal', 'high' );
	}

	/**
	 * Choices for the image rights of a source. The keys are the values
	 * Images::rights() reads; unknown is the default.
	 *
	 * @return array<string,string>
	 */
	public static function image_rights_options(): array {
		return array(
			'unknown'  => __( 'unknown', 'autonewshost' ),
			'approved' => __( 'approved', 'autonewshost' ),
			'blocked'  => __( 'blocked', 'autonewshost' ),
		);
	}

	/**
	 * Renders a select element.
	 *
	 * @param string               $name    Field name.
	 * @param array<string,string> $options Choices.
	 * @param string               $value   Current value.
	 */
	private static function select( string $name, array $options, string $value ): void {
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $name ) . '">';
		foreach ( $options as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $value, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Renders the edit box.
	 *
	 * @param \WP_Post $post Source.
	 */
	public static function render_box( \WP_Post $post ): void {
		wp_nonce_field( 'anh_nd_source_' . $post->ID, 'anh_nd_source_nonce' );
		$m    = static fn( string $key ) => get_post_meta( $post->ID, $key, true );
		$text = array(
			'anh_nd_feed_url' => array( __( 'Feed URL or address', 'autonewshost' ), 'url' ),
			'anh_nd_site_url' => array( __( 'Website', 'autonewshost' ), 'url' ),
			'anh_nd_owner'    => array( __( 'Owner/publisher', 'autonewshost' ), 'text' ),
			'anh_nd_country'  => array( __( 'Country (ISO code, e.g. AT)', 'autonewshost' ), 'text' ),
			'anh_nd_language' => array( __( 'Language (e.g. de)', 'autonewshost' ), 'text' ),
		);
		echo '<table class="form-table" role="presentation">';
		SourceNewsrooms::box_row( $post );
		WebSourcesAdmin::box_rows( $post );
		foreach ( $text as $key => [ $label, $type ] ) {
			echo '<tr><th><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input class="regular-text" type="' . esc_attr( $type ) . '" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $m( $key ) ) . '"></td></tr>';
		}
		echo '<tr><th><label for="anh_nd_financing">' . esc_html__( 'Funding', 'autonewshost' ) . '</label></th><td>';
		self::select( 'anh_nd_financing', SourcePostType::financing_options(), (string) $m( 'anh_nd_financing' ) );
		echo '</td></tr><tr><th><label for="anh_nd_genre">' . esc_html__( 'Type', 'autonewshost' ) . '</label></th><td>';
		self::select( 'anh_nd_genre', SourcePostType::genre_options(), (string) $m( 'anh_nd_genre' ) );
		echo '</td></tr><tr><th><label for="anh_nd_role">' . esc_html__( 'Role', 'autonewshost' ) . '</label></th><td>';
		self::select( 'anh_nd_role', SourcePostType::role_options(), (string) ( $m( 'anh_nd_role' ) ?: 'news' ) );
		echo '<p class="description">' . esc_html__( 'Alert feeds are collected but not grouped, not counted as breaking news and not checked.', 'autonewshost' ) . '</p>';
		echo '</td></tr><tr><th><label for="anh_nd_cap_severity">' . esc_html__( 'CAP alert level for breaking news', 'autonewshost' ) . '</label></th><td>';
		self::select( 'anh_nd_cap_severity', SourcePostType::cap_severity_options(), (string) ( $m( 'anh_nd_cap_severity' ) ?: 'severe' ) );
		echo '<p class="description">' . esc_html__( 'Applies to sources of type CAP. Alerts at this level count as breaking news; Moderate and Minor never do.', 'autonewshost' ) . '</p>';
		echo '</td></tr><tr><th><label for="anh_nd_license_note">' . esc_html__( 'Terms of use', 'autonewshost' ) . '</label></th><td><input class="large-text" type="text" id="anh_nd_license_note" name="anh_nd_license_note" value="' . esc_attr( (string) $m( 'anh_nd_license_note' ) ) . '">';
		if ( Catalog::owner_non_commercial( (string) $m( 'anh_nd_owner' ) ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( Catalog::license_notice() ) . '</p></div>';
		}
		echo '</td></tr><tr><th><label for="anh_nd_press_council">' . esc_html__( 'Press council', 'autonewshost' ) . '</label></th><td>';
		self::select( 'anh_nd_press_council', SourcePostType::press_council_options(), (string) $m( 'anh_nd_press_council' ) );
		echo '</td></tr><tr><th><label for="anh_nd_fetch_interval">' . esc_html__( 'Fetch interval (minutes)', 'autonewshost' ) . '</label></th><td><input type="number" min="1" max="1440" id="anh_nd_fetch_interval" name="anh_nd_fetch_interval" value="' . esc_attr( (string) ( (int) $m( 'anh_nd_fetch_interval' ) ?: 15 ) ) . '"></td></tr>';
		echo '<tr><th><label for="anh_nd_display_limit">' . esc_html__( 'Front page limit', 'autonewshost' ) . '</label></th><td><input type="number" min="0" max="100" id="anh_nd_display_limit" name="anh_nd_display_limit" value="' . esc_attr( (string) $m( 'anh_nd_display_limit' ) ) . '" placeholder="' . esc_attr__( 'default', 'autonewshost' ) . '"><p class="description">' . esc_html__( 'At most this many recent posts of this source on the front page. Empty uses the setting of the Posts tab, 0 means no limit.', 'autonewshost' ) . '</p></td></tr>';
		$paths = array( '' => __( '– automatic –', 'autonewshost' ) );
		foreach ( \Autonewshost\Newsdesk\Publish\Categories::paths( \Autonewshost\Newsdesk\Publish\Categories::tree_with_fallback() ) as $path ) {
			$paths[ $path ] = str_repeat( '– ', substr_count( $path, '>' ) ) . ( substr_count( $path, '>' ) ? trim( substr( $path, (int) strrpos( $path, '>' ) + 1 ) ) : $path );
		}
		echo '<tr><th><label for="anh_nd_section">' . esc_html__( 'Fixed section', 'autonewshost' ) . '</label></th><td>';
		self::select( 'anh_nd_section', $paths, (string) $m( 'anh_nd_section' ) );
		echo '<p class="description">' . esc_html__( 'Posts from events in which this source reports go to this section. "Automatic" lets the feed categories, the address and the AI decide.', 'autonewshost' ) . '</p></td></tr>';
		echo '<tr><th><label for="' . esc_attr( Images::RIGHTS_META ) . '">' . esc_html__( 'Image rights', 'autonewshost' ) . '</label></th><td>';
		self::select( Images::RIGHTS_META, self::image_rights_options(), Images::rights( $post->ID ) );
		echo '<p class="description">' . esc_html__( 'Only sources with approved image rights supply the featured image; unknown and blocked sources supply none. This replaces the old "no images" switch.', 'autonewshost' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Options', 'autonewshost' ) . '</th><td><label><input type="checkbox" name="anh_nd_active" value="1"' . checked( (bool) $m( 'anh_nd_active' ), true, false ) . '> ' . esc_html__( 'active', 'autonewshost' ) . '</label><br><label><input type="checkbox" name="anh_nd_fulltext" value="1"' . checked( (bool) $m( 'anh_nd_fulltext' ), true, false ) . '> ' . esc_html__( 'Load the article text from the linked page when the feed only has teasers', 'autonewshost' ) . '</label><br><label><input type="checkbox" name="anh_nd_breaking_feed" value="1"' . checked( (bool) $m( 'anh_nd_breaking_feed' ), true, false ) . '> ' . esc_html__( 'Breaking feed: every new report from it counts as breaking news', 'autonewshost' ) . '</label></td></tr>';
		echo '<tr><th><label for="anh_nd_filter_rules">' . esc_html__( 'Filter rules', 'autonewshost' ) . '</label></th><td><textarea class="large-text code" rows="3" id="anh_nd_filter_rules" name="anh_nd_filter_rules">' . esc_textarea( (string) $m( 'anh_nd_filter_rules' ) ) . '</textarea>';
		self::rules_help();
		echo '</td></tr></table>';
		self::render_reliability( $post->ID );
		echo '<p class="description">' . esc_html__( 'Owner, funding, type, country and press council are verifiable facts about the source. Autonewshost uses them to show how broadly an event is covered and does not assign sources to a political camp.', 'autonewshost' ) . '</p>';
		self::render_status( $post->ID );
		$hint  = self::fulltext_hint( $post->ID );
		$tiers = self::tier_hint( $post->ID );
		if ( '' !== $hint || '' !== $tiers ) {
			echo '<p>' . esc_html( trim( $hint . ' ' . $tiers ) ) . '</p>';
		}
	}

	/**
	 * Share of full texts, teasers and metadata among the latest articles.
	 *
	 * @param int $id Source id.
	 */
	public static function tier_hint( int $id ): string {
		$counts = Tier::counts( Store::recent_texts( $id ) );
		if ( ! array_sum( $counts ) ) {
			return '';
		}
		/* translators: 1: articles with full text, 2: only teaser, 3: only metadata */
		return sprintf( __( 'Latest articles: %1$d full text, %2$d teaser only, %3$d metadata only.', 'autonewshost' ), $counts[ Tier::FULL ], $counts[ Tier::TEASER ], $counts[ Tier::META ] );
	}

	/**
	 * Whether loading article text works for a source, from past downloads.
	 *
	 * @param int $id Source id.
	 */
	public static function fulltext_hint( int $id ): string {
		if ( ! get_post_meta( $id, 'anh_nd_fulltext', true ) ) {
			return '';
		}
		$stats   = (array) get_post_meta( $id, 'anh_nd_fulltext_stats', true );
		$verdict = FullText::verdict( $stats );
		$labels  = FullText::status_labels();
		$reason  = '' !== $verdict['reason'] ? ' (' . ( $labels[ $verdict['reason'] ] ?? $verdict['reason'] ) . ')' : '';
		$ok      = (int) ( $stats['ok'] ?? 0 );
		$total   = $ok + (int) ( $stats['fail'] ?? 0 );
		switch ( $verdict['verdict'] ) {
			case 'works':
				/* translators: 1: successful downloads, 2: all downloads */
				return sprintf( __( 'Article text: works (%1$d of %2$d pages).', 'autonewshost' ), $ok, $total );
			case 'partial':
				/* translators: 1: successful downloads, 2: all downloads, 3: main reason */
				return sprintf( __( 'Article text: only partly (%1$d of %2$d pages)%3$s.', 'autonewshost' ), $ok, $total, $reason );
			case 'fails':
				/* translators: 1: successful downloads, 2: all downloads, 3: main reason */
				return sprintf( __( 'Article text: does not work (%1$d of %2$d pages)%3$s. The feed text is used instead.', 'autonewshost' ), $ok, $total, $reason );
			default:
				return __( 'Article text: not enough pages tried yet.', 'autonewshost' );
		}
	}

	/**
	 * Reliability section: only administrators can change it.
	 *
	 * @param int $id Source id.
	 */
	private static function render_reliability( int $id ): void {
		$can     = current_user_can( 'manage_options' );
		$value   = (string) get_post_meta( $id, 'anh_nd_reliability', true ) ?: 'normal';
		$note    = (string) get_post_meta( $id, 'anh_nd_reliability_note', true );
		$disable = $can ? '' : ' disabled';
		echo '<h3>' . esc_html__( 'Reliability', 'autonewshost' ) . '</h3><table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Classification', 'autonewshost' ) . '</th><td>';
		foreach ( SourcePostType::reliability_options() as $key => $label ) {
			echo '<label><input type="radio" name="anh_nd_reliability" value="' . esc_attr( $key ) . '"' . checked( $value, $key, false ) . esc_attr( $disable ) . '> ' . esc_html( $label ) . '</label><br>';
		}
		echo '<p class="description">' . esc_html__( 'Secured sources are official primary sources such as police, authorities, courts or statistics offices. What a secured source confirms counts as proven in the check; if other media contradict it, this is marked.', 'autonewshost' ) . '</p>';
		echo '</td></tr><tr><th><label for="anh_nd_reliability_note">' . esc_html_x( 'Reason', 'newsdesk', 'autonewshost' ) . '</label></th><td><input class="large-text" type="text" id="anh_nd_reliability_note" name="anh_nd_reliability_note" value="' . esc_attr( $note ) . '" placeholder="' . esc_attr__( 'e.g. state police, official press releases', 'autonewshost' ) . '"' . esc_attr( $disable ) . '>';
		if ( ! $can ) {
			echo '<p class="description">' . esc_html__( 'Only administrators can change the classification.', 'autonewshost' ) . '</p>';
		}
		$log = (array) get_post_meta( $id, 'anh_nd_reliability_log', true );
		if ( array_filter( $log ) ) {
			echo '<details><summary>' . esc_html__( 'Changes', 'autonewshost' ) . '</summary><ul>';
			foreach ( array_reverse( array_filter( $log ) ) as $entry ) {
				$user   = get_userdata( (int) ( $entry['user'] ?? 0 ) );
				$labels = SourcePostType::reliability_options();
				echo '<li>' . esc_html( wp_date( 'j.n.Y H:i', (int) ( $entry['at'] ?? 0 ) ) . ' · ' . ( $user ? $user->display_name : '?' ) . ' · ' . strtok( $labels[ $entry['from'] ?? '' ] ?? '?', ' ' ) . ' → ' . strtok( $labels[ $entry['to'] ?? '' ] ?? '?', ' ' ) . ( empty( $entry['note'] ) ? '' : ' · ' . $entry['note'] ) ) . '</li>';
			}
			echo '</ul></details>';
		}
		echo '</td></tr></table>';
	}

	/**
	 * Stores a reliability change (administrators only, "secured" needs a reason) and logs it.
	 *
	 * @param int    $post_id Source id.
	 * @param string $to      New value.
	 * @param string $note    Reason.
	 * @return bool False when "secured" lacked a reason.
	 */
	/**
	 * Whether the current user may manage a source. Default: administrators only.
	 *
	 * @param int $source_id Source post id.
	 */
	public static function can_manage_source( int $source_id ): bool {
		/**
		 * Filters whether the current user may manage a source.
		 *
		 * @param bool $allowed   Default: manage_options.
		 * @param int  $source_id Source post id.
		 */
		return (bool) apply_filters( 'anh_nd_manage_source', current_user_can( 'manage_options' ), $source_id );
	}

	public static function set_reliability( int $post_id, string $to, string $note ): bool {
		if ( ! current_user_can( 'manage_options' ) || ! isset( SourcePostType::reliability_options()[ $to ] ) ) {
			return true;
		}
		if ( 'secured' === $to && '' === trim( $note ) ) {
			return false;
		}
		$from     = (string) get_post_meta( $post_id, 'anh_nd_reliability', true ) ?: 'normal';
		$old_note = (string) get_post_meta( $post_id, 'anh_nd_reliability_note', true );
		if ( $from === $to && $old_note === $note ) {
			return true;
		}
		update_post_meta( $post_id, 'anh_nd_reliability', $to );
		update_post_meta( $post_id, 'anh_nd_reliability_note', $note );
		$log   = array_filter( (array) get_post_meta( $post_id, 'anh_nd_reliability_log', true ) );
		$log[] = array(
			'at'   => time(),
			'user' => get_current_user_id(),
			'from' => $from,
			'to'   => $to,
			'note' => $note,
		);
		update_post_meta( $post_id, 'anh_nd_reliability_log', array_slice( $log, -50 ) );
		return true;
	}

	/**
	 * Fetch status line.
	 *
	 * @param int $id Source id.
	 */
	private static function render_status( int $id ): void {
		$last = (int) get_post_meta( $id, 'anh_nd_last_fetch', true );
		if ( ! $last ) {
			echo '<p>' . esc_html__( 'Not fetched yet.', 'autonewshost' ) . '</p>';
			return;
		}
		$error = (string) get_post_meta( $id, 'anh_nd_last_error', true );
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: time, 2: items in feed, 3: new items */
				__( 'Last fetch %1$s: %2$d items, %3$d of them new.', 'autonewshost' ),
				wp_date( 'j.n.Y H:i', $last ),
				(int) get_post_meta( $id, 'anh_nd_last_count', true ),
				(int) get_post_meta( $id, 'anh_nd_last_new', true )
			)
		) . ( '' !== $error ? ' <strong>' . esc_html( FailCount::is_error( FailCount::of( $id ), $error ) ? __( 'Error:', 'autonewshost' ) : __( 'Fetch failed:', 'autonewshost' ) ) . '</strong> ' . esc_html( $error ) . ( FailCount::of( $id ) > 0 ? ' (' . esc_html( sprintf( /* translators: %d: failed fetches in a row */ _n( '%d failure in a row', '%d failures in a row', FailCount::of( $id ), 'autonewshost' ), FailCount::of( $id ) ) ) . ')' : '' ) : '' ) . '</p>';
	}

	/**
	 * Saves the edit box.
	 *
	 * @param int      $post_id Source id.
	 * @param \WP_Post $post    Source.
	 */
	public static function save( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['anh_nd_source_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['anh_nd_source_nonce'] ) ), 'anh_nd_source_' . $post_id ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$value = static fn( string $key ): string => isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		update_post_meta( $post_id, 'anh_nd_site_url', esc_url_raw( $value( 'anh_nd_site_url' ) ) );
		WebSourcesAdmin::save( $post_id, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$address = WebSourcesAdmin::address( $value( 'anh_nd_source_type' ), $value( 'anh_nd_search_query' ), $value( 'anh_nd_feed_url' ) );
		$saved   = SourceNewsrooms::save( $post_id, absint( $value( SourceNewsrooms::FIELD ) ), $address );
		if ( is_wp_error( $saved ) ) {
			set_transient( 'anh_nd_source_notice_' . get_current_user_id(), $saved->get_error_message(), MINUTE_IN_SECONDS );
			if ( 'publish' === $post->post_status && ! Feeds::newsroom_of( $post_id ) ) {
				// A new source without newsroom or with a taken address does not go live.
				remove_action( 'save_post_' . SourcePostType::NAME, array( self::class, 'save' ) );
				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => 'draft',
					)
				);
				add_action( 'save_post_' . SourcePostType::NAME, array( self::class, 'save' ), 10, 2 );
			}
		}
		update_post_meta( $post_id, 'anh_nd_owner', $value( 'anh_nd_owner' ) );
		update_post_meta( $post_id, 'anh_nd_filter_rules', isset( $_POST['anh_nd_filter_rules'] ) ? sanitize_textarea_field( wp_unslash( $_POST['anh_nd_filter_rules'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		update_post_meta( $post_id, 'anh_nd_country', strtoupper( substr( preg_replace( '/[^a-z]/i', '', $value( 'anh_nd_country' ) ), 0, 2 ) ) );
		update_post_meta( $post_id, 'anh_nd_language', strtolower( substr( preg_replace( '/[^a-z-]/i', '', $value( 'anh_nd_language' ) ), 0, 10 ) ) );
		update_post_meta( $post_id, 'anh_nd_license_note', mb_substr( $value( 'anh_nd_license_note' ), 0, 500 ) );
		$choices = array(
			'anh_nd_role'          => SourcePostType::role_options(),
			'anh_nd_cap_severity'  => SourcePostType::cap_severity_options(),
			'anh_nd_financing'     => SourcePostType::financing_options(),
			'anh_nd_genre'         => SourcePostType::genre_options(),
			'anh_nd_press_council' => SourcePostType::press_council_options(),
		);
		foreach ( $choices as $key => $options ) {
			$default = 'anh_nd_role' === $key ? 'news' : ( 'anh_nd_cap_severity' === $key ? 'severe' : '' );
			update_post_meta( $post_id, $key, isset( $options[ $value( $key ) ] ) ? $value( $key ) : $default );
		}
		$section = trim( preg_replace( '/\s*>\s*/u', ' > ', $value( 'anh_nd_section' ) ) );
		update_post_meta( $post_id, 'anh_nd_section', in_array( $section, \Autonewshost\Newsdesk\Publish\Categories::paths( \Autonewshost\Newsdesk\Publish\Categories::tree_with_fallback() ), true ) ? $section : '' );
		update_post_meta( $post_id, 'anh_nd_fetch_interval', min( 1440, max( 1, (int) $value( 'anh_nd_fetch_interval' ) ?: 15 ) ) );
		$limit = trim( (string) $value( 'anh_nd_display_limit' ) );
		update_post_meta( $post_id, 'anh_nd_display_limit', '' === $limit ? '' : (string) max( 0, min( 100, (int) $limit ) ) );
		\Autonewshost\Newsdesk\Display\Limits::flush();
		update_post_meta( $post_id, 'anh_nd_active', '1' === $value( 'anh_nd_active' ) );
		update_post_meta( $post_id, 'anh_nd_fulltext', '1' === $value( 'anh_nd_fulltext' ) );
		$rights = $value( Images::RIGHTS_META );
		$rights = isset( self::image_rights_options()[ $rights ] ) ? $rights : 'unknown';
		update_post_meta( $post_id, Images::RIGHTS_META, $rights );
		// Images::rights() still reads the old switch first, so it has to stay in step with the choice.
		update_post_meta( $post_id, 'anh_nd_no_image', 'blocked' === $rights );
		update_post_meta( $post_id, 'anh_nd_breaking_feed', '1' === $value( 'anh_nd_breaking_feed' ) );
		if ( isset( $_POST['anh_nd_reliability'] ) && ! self::set_reliability( $post_id, $value( 'anh_nd_reliability' ), $value( 'anh_nd_reliability_note' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
			set_transient( 'anh_nd_source_notice_' . get_current_user_id(), __( '"Secured" needs a reason. The classification was not changed.', 'autonewshost' ), MINUTE_IN_SECONDS );
		}
		if ( '' === $post->post_title && '' !== $value( 'anh_nd_feed_url' ) ) {
			remove_action( 'save_post_' . SourcePostType::NAME, array( self::class, 'save' ) );
			wp_update_post(
				array(
					'ID'         => $post_id,
					'post_title' => Url::host( $value( 'anh_nd_feed_url' ) ),
				)
			);
		}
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
	 * List columns.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public static function columns( array $columns ): array {
		$date = $columns['date'] ?? null;
		unset( $columns['date'] );
		$columns['anh_nd_feed']     = __( 'Feed', 'autonewshost' );
		$columns['anh_nd_status']   = __( 'Last fetch', 'autonewshost' );
		$columns['anh_nd_articles'] = __( 'Stored reports', 'autonewshost' );
		$columns['anh_nd_fulltext'] = __( 'Article text', 'autonewshost' );
		$columns['anh_nd_attrs']    = __( 'Details', 'autonewshost' );
		if ( $date ) {
			$columns['date'] = $date;
		}
		return $columns;
	}

	/**
	 * Renders one list cell.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Source id.
	 */
	public static function column( string $column, int $post_id ): void {
		static $counts = null;
		switch ( $column ) {
			case 'anh_nd_feed':
				$url = (string) get_post_meta( $post_id, 'anh_nd_feed_url', true );
				echo '' !== $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( Url::host( $url ) ) . '</a>' : '–';
				if ( ! get_post_meta( $post_id, 'anh_nd_active', true ) ) {
					echo ' <em>(' . esc_html__( 'inactive', 'autonewshost' ) . ')</em>';
				}
				break;
			case 'anh_nd_status':
				$last  = (int) get_post_meta( $post_id, 'anh_nd_last_fetch', true );
				$error = (string) get_post_meta( $post_id, 'anh_nd_last_error', true );
				$fails = FailCount::of( $post_id );
				$state = self::state( (bool) get_post_meta( $post_id, 'anh_nd_active', true ), $last, $error, time(), $fails );
				$dots  = array(
					'inactive' => __( 'inactive', 'autonewshost' ),
					'new'      => __( 'not fetched yet', 'autonewshost' ),
					'error'    => __( 'error', 'autonewshost' ),
					'warning'  => __( 'last fetch failed', 'autonewshost' ),
					'stale'    => __( 'not fetched for a long time', 'autonewshost' ),
					'ok'       => __( 'ok', 'autonewshost' ),
				);
				echo '<span class="fc-dot fc-dot-' . esc_attr( $state ) . '" title="' . esc_attr( $dots[ $state ] ) . '"></span><span class="screen-reader-text">' . esc_html( $dots[ $state ] ) . '</span>';
				if ( ! $last ) {
					echo '–';
				} elseif ( 'error' === $state ) {
					/* translators: %d: failed fetches in a row */
					echo '<span class="fc-source-error">' . esc_html( wp_date( 'j.n. H:i', $last ) . ' · ' . $error . ' · ' . sprintf( _n( '%d failure in a row', '%d failures in a row', $fails, 'autonewshost' ), $fails ) ) . '</span>';
				} elseif ( 'warning' === $state ) {
					echo esc_html( wp_date( 'j.n. H:i', $last ) . ' · ' . __( 'Fetch failed, trying again', 'autonewshost' ) );
				} else {
					echo esc_html( wp_date( 'j.n. H:i', $last ) . ' · ' . sprintf( /* translators: %d: new items */ __( '%d new', 'autonewshost' ), (int) get_post_meta( $post_id, 'anh_nd_last_new', true ) ) );
				}
				break;
			case 'anh_nd_fulltext':
				$hint = self::fulltext_hint( $post_id );
				echo '' !== $hint ? esc_html( (string) preg_replace( '/^[^:]+: /', '', $hint ) ) : esc_html__( 'off', 'autonewshost' );
				echo '<br><small>' . esc_html( self::tier_hint( $post_id ) ) . '</small>';
				break;
			case 'anh_nd_articles':
				$counts = $counts ?? Store::counts_by_source();
				echo (int) ( $counts[ $post_id ] ?? 0 );
				break;
			case 'anh_nd_attrs':
				$parts = array_filter(
					array(
						(string) get_post_meta( $post_id, 'anh_nd_country', true ),
						SourcePostType::genre_options()[ (string) get_post_meta( $post_id, 'anh_nd_genre', true ) ] ?? '',
						SourcePostType::financing_options()[ (string) get_post_meta( $post_id, 'anh_nd_financing', true ) ] ?? '',
					),
					static fn( string $p ): bool => '' !== $p && __( 'unknown', 'autonewshost' ) !== $p
				);
				if ( SourcePostType::is_secured( $post_id ) ) {
					echo '<span class="dashicons dashicons-shield" title="' . esc_attr( (string) get_post_meta( $post_id, 'anh_nd_reliability_note', true ) ) . '"></span> <strong>' . esc_html__( 'secured', 'autonewshost' ) . '</strong>' . ( $parts ? ' · ' : '' );
					echo esc_html( implode( ' · ', $parts ) );
					break;
				}
				echo esc_html( $parts ? implode( ' · ', $parts ) : '–' );
				break;
		}
	}

	/**
	 * Renders the import page.
	 */
	public static function render_import(): void {
		$notice = get_transient( self::NOTICE );
		delete_transient( self::NOTICE );
		echo '<div class="wrap fc-sources">';
		Branding::heading( __( 'Import and export sources', 'autonewshost' ) );
		Branding::nav( self::IMPORT_SLUG );
		if ( is_array( $notice ) ) {
			echo '<div class="notice notice-info"><p>' . esc_html( $notice['message'] ) . '</p>';
			if ( $notice['taken'] ) {
				echo '<details><summary>' . esc_html__( 'Skipped addresses and the newsroom that has them', 'autonewshost' ) . '</summary><ul>';
				foreach ( $notice['taken'] as $line ) {
					echo '<li>' . esc_html( $line ) . '</li>';
				}
				echo '</ul></details>';
			}
			echo '</div>';
		}
		self::render_catalog();
		echo '<h2>' . esc_html__( 'Import', 'autonewshost' ) . '</h2>';
		echo '<p>' . esc_html__( 'Paste feed addresses or normal web pages (one per line) or upload an OPML file from a feed reader or a Autonewshost export (OPML or JSON, with all settings). For web pages Autonewshost finds the announced feed itself. Feeds that already exist are skipped unless you choose to overwrite them. There is no limit.', 'autonewshost' ) . '</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'anh_nd_import' );
		echo '<input type="hidden" name="action" value="anh_nd_import">';
		SourceNewsrooms::field( 'anh_nd_import_newsroom' );
		echo '<p><label for="anh_nd_urls"><strong>' . esc_html__( 'Addresses', 'autonewshost' ) . '</strong></label><br><textarea id="anh_nd_urls" name="urls" rows="8" class="large-text code" placeholder="https://rss.orf.at/news.xml&#10;https://www.derstandard.at"></textarea></p>';
		echo '<p><label for="anh_nd_opml"><strong>' . esc_html__( 'OPML file', 'autonewshost' ) . '</strong></label><br><input type="file" id="anh_nd_opml" name="opml" accept=".opml,.xml,.json,text/xml,application/xml,application/json"></p>';
		echo '<p><label><input type="checkbox" name="overwrite" value="1"> ' . esc_html__( 'Overwrite existing sources with the settings from the file (only for Autonewshost exports)', 'autonewshost' ) . '</label></p>';
		echo '<p><label for="anh_nd_import_folder"><strong>' . esc_html__( 'Folder', 'autonewshost' ) . '</strong></label><br><input type="text" id="anh_nd_import_folder" name="folder" class="regular-text" placeholder="' . esc_attr__( 'optional, e.g. Austria', 'autonewshost' ) . '"><span class="description"> ' . esc_html__( 'Folders from an OPML file are created automatically.', 'autonewshost' ) . '</span></p>';
		echo '<p><label><input type="checkbox" name="fulltext" value="1"> ' . esc_html__( 'Load article text from linked pages', 'autonewshost' ) . '</label></p>';
		submit_button( __( 'Import', 'autonewshost' ) );
		echo '</form>';
		WebSourcesAdmin::render_form();
		SourceNewsrooms::render_move_form();
		self::render_export_form();
		echo '</div>';
	}

	/**
	 * Ready-made source lists on the import page.
	 */
	private static function render_catalog(): void {
		echo '<h2>' . esc_html__( 'Ready-made source lists', 'autonewshost' ) . '</h2>';
		echo '<p>' . esc_html__( 'Researched feeds of authorities and news agencies, with owner, funding, country and classification. Official sources are marked as secured. Sources you already have are not changed. You can delete or deactivate every source afterwards.', 'autonewshost' ) . '</p>';
		echo '<p>' . esc_html__( 'Alert feeds (civil protection, weather, CERT, product warnings) are collected, but they are not grouped, not counted as breaking news and not checked like news. They only keep the warnings available; they do not turn into posts.', 'autonewshost' ) . '</p>';
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Terms of use', 'autonewshost' ) . '</strong> ' . esc_html( Catalog::license_notice() ) . '</p></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'anh_nd_import_catalog' );
		echo '<input type="hidden" name="action" value="anh_nd_import_catalog">';
		SourceNewsrooms::field( 'anh_nd_catalog_newsroom' );
		foreach ( Catalog::labels() as $id => $text ) {
			$entries = Catalog::entries( $id );
			$alerts  = count( array_filter( $entries, static fn( array $e ): bool => 'alert' === ( $e['settings']['role'] ?? '' ) ) );
			$count   = sprintf(
				/* translators: %d: number of feeds */
				_n( '%d feed', '%d feeds', count( $entries ), 'autonewshost' ),
				count( $entries )
			);
			if ( $alerts ) {
				/* translators: %d: number of alert feeds */
				$count .= ', ' . sprintf( _n( '%d alert feed', '%d alert feeds', $alerts, 'autonewshost' ), $alerts );
			}
			echo '<p><label><input type="checkbox" name="lists[]" value="' . esc_attr( $id ) . '"> <strong>' . esc_html( $text['label'] ) . '</strong> (' . esc_html( $count ) . ')</label><br><span class="description">' . esc_html( $text['description'] ) . '</span></p>';
		}
		echo '<p><label for="anh_nd_catalog_regions"><strong>' . esc_html__( 'Countries and institutions', 'autonewshost' ) . '</strong></label><br><select multiple size="8" id="anh_nd_catalog_regions" name="regions[]">';
		foreach ( Catalog::regions( array_keys( Catalog::files() ) ) as $region => $number ) {
			echo '<option value="' . esc_attr( $region ) . '">' . esc_html( $region . ' (' . $number . ')' ) . '</option>';
		}
		echo '</select><br><span class="description">' . esc_html__( 'Nothing selected imports all. Hold Ctrl or Cmd to select several.', 'autonewshost' ) . '</span></p>';
		submit_button( __( 'Import selected lists', 'autonewshost' ) );
		echo '</form>';
	}

	/**
	 * Handles the form for the ready-made lists.
	 */
	public static function action_import_catalog(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html_x( 'You are not allowed to do this.', 'newsdesk', 'autonewshost' ), 403 );
		}
		check_admin_referer( 'anh_nd_import_catalog' );
		$ids      = isset( $_POST['lists'] ) ? array_values( array_intersect( array_map( 'sanitize_key', (array) wp_unslash( $_POST['lists'] ) ), array_keys( Catalog::files() ) ) ) : array();
		$regions  = isset( $_POST['regions'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['regions'] ) ) : array();
		$newsroom = Assignment::for_new( Actor::current(), isset( $_POST[ SourceNewsrooms::FIELD ] ) ? absint( $_POST[ SourceNewsrooms::FIELD ] ) : 0 );
		$taken    = array();
		if ( is_wp_error( $newsroom ) ) {
			$message = $newsroom->get_error_message();
		} elseif ( ! $ids ) {
			$message = __( 'Select at least one list.', 'autonewshost' );
		} else {
			$result  = Catalog::import( $ids, $regions, $newsroom );
			$taken   = $result['taken'];
			$message = sprintf(
				/* translators: 1: created, 2: skipped */
				__( '%1$d sources created, %2$d already existed.', 'autonewshost' ),
				$result['created'],
				$result['skipped']
			);
			if ( $result['alerts'] ) {
				/* translators: %d: number of alert feeds */
				$message .= ' ' . sprintf( __( '%d of them are alert feeds (collected, not checked as news).', 'autonewshost' ), $result['alerts'] );
			}
			if ( $result['inactive'] ) {
				/* translators: %d: number of inactive sources */
				$message .= ' ' . sprintf( __( '%d are inactive (outdated or unconfirmed feed).', 'autonewshost' ), $result['inactive'] );
			}
		}
		self::finish( $message, $taken );
	}

	/**
	 * Keeps the result of an import for the import page and goes there.
	 *
	 * @param string   $message Message.
	 * @param string[] $taken   Addresses that were skipped because a source has them.
	 */
	public static function finish( string $message, array $taken = array() ): void {
		set_transient(
			self::NOTICE,
			array(
				'message' => $message,
				'taken'   => array_map( array( SourceNewsrooms::class, 'taken' ), array_values( array_unique( $taken ) ) ),
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::IMPORT_SLUG ) );
		exit;
	}

	/**
	 * Export form on the import page.
	 */
	private static function render_export_form(): void {
		echo '<h2 id="export">' . esc_html__( 'Export', 'autonewshost' ) . '</h2><p>' . esc_html__( 'Downloads all sources with their settings, folders and classification, without keys, plugin options or fetch state. Import the file on another site to restore them unchanged.', 'autonewshost' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'anh_nd_export' );
		echo '<input type="hidden" name="action" value="anh_nd_export">';
		echo '<p><label><input type="radio" name="format" value="json" checked> ' . esc_html__( 'JSON (all settings)', 'autonewshost' ) . '</label><br><label><input type="radio" name="format" value="opml"> ' . esc_html__( 'OPML with folders (usable in any feed reader, settings in an extra namespace)', 'autonewshost' ) . '</label></p>';
		echo '<p><label for="anh_nd_export_folder">' . esc_html__( 'Folder', 'autonewshost' ) . '</label> ';
		wp_dropdown_categories(
			array(
				'taxonomy'        => Folders::TAXONOMY,
				'name'            => 'folder',
				'id'              => 'anh_nd_export_folder',
				'show_option_all' => __( 'All folders', 'autonewshost' ),
				'hide_empty'      => false,
				'hierarchical'    => true,
			)
		);
		echo '</p>';
		submit_button( __( 'Download export', 'autonewshost' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * Link above the source list to the export.
	 *
	 * @param string $which top or bottom.
	 */
	public static function export_link( string $which ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( 'top' === $which && $screen && SourcePostType::NAME === $screen->post_type && current_user_can( 'manage_options' ) ) {
			echo '<div class="alignleft actions"><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::IMPORT_SLUG . '#export' ) ) . '">' . esc_html__( 'Export sources', 'autonewshost' ) . '</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::IMPORT_SLUG ) ) . '">' . esc_html__( 'Import sources', 'autonewshost' ) . '</a></div>';
		}
	}

	/**
	 * Delivers the export as a download. Addresses with credentials are only
	 * included when the administrator confirmed it for this export.
	 */
	public static function action_export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html_x( 'You are not allowed to do this.', 'newsdesk', 'autonewshost' ), 403 );
		}
		check_admin_referer( 'anh_nd_export' );
		$format  = isset( $_POST['format'] ) && 'opml' === $_POST['format'] ? 'opml' : 'json';
		$folder  = isset( $_POST['folder'] ) ? absint( $_POST['folder'] ) : 0;
		$choice  = isset( $_POST['credentials'] ) ? sanitize_key( wp_unslash( $_POST['credentials'] ) ) : '';
		$sources = Exporter::collect( $folder );
		if ( 'keep' !== $choice && Exporter::any_sensitive( $sources ) ) {
			if ( 'remove' !== $choice ) {
				self::ask_credentials( $format, $folder );
			}
			$sources = Exporter::without_credentials( $sources );
		}
		$content = 'opml' === $format ? Exporter::to_opml( $sources, ANH_ND_VERSION, time() ) : Exporter::to_json( $sources, ANH_ND_VERSION, time() );
		nocache_headers();
		header( 'Content-Type: ' . ( 'opml' === $format ? 'text/x-opml' : 'application/json' ) . '; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="anh-nd-sources-' . gmdate( 'Y-m-d' ) . ( 'opml' === $format ? '.opml' : '.json' ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- file download, no HTML.
		exit;
	}

	/**
	 * Asks whether addresses with credentials may be exported (each time).
	 *
	 * @param string $format Format.
	 * @param int    $folder Folder id.
	 */
	private static function ask_credentials( string $format, int $folder ): void {
		$form = static function ( string $choice, string $label, string $class_name ) use ( $format, $folder ): string {
			return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:1em">'
				. wp_nonce_field( 'anh_nd_export', '_wpnonce', true, false )
				. '<input type="hidden" name="action" value="anh_nd_export"><input type="hidden" name="format" value="' . esc_attr( $format ) . '"><input type="hidden" name="folder" value="' . (int) $folder . '"><input type="hidden" name="credentials" value="' . esc_attr( $choice ) . '">'
				. '<button type="submit" class="button ' . esc_attr( $class_name ) . '">' . esc_html( $label ) . '</button></form>';
		};
		$body = '<h1>' . esc_html__( 'Addresses with credentials', 'autonewshost' ) . '</h1><p>' . esc_html__( 'Some feed addresses contain a user name, a password or an access token. In a shared file these would give others access to your accounts. Should they be exported anyway?', 'autonewshost' ) . '</p><p>'
				. $form( 'remove', __( 'Export without credentials (recommended)', 'autonewshost' ), 'button-primary' )
				. $form( 'keep', __( 'Include credentials', 'autonewshost' ), '' ) . '</p>';
		wp_die(
			$body, // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
			esc_html__( 'Export', 'autonewshost' ),
			array(
				'response'  => 200,
				'back_link' => true,
			)
		);
	}

	/**
	 * Handles the import form.
	 */
	public static function action_import(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html_x( 'You are not allowed to do this.', 'newsdesk', 'autonewshost' ), 403 );
		}
		check_admin_referer( 'anh_nd_import' );
		$newsroom = Assignment::for_new( Actor::current(), isset( $_POST[ SourceNewsrooms::FIELD ] ) ? absint( $_POST[ SourceNewsrooms::FIELD ] ) : 0 );
		if ( is_wp_error( $newsroom ) ) {
			self::finish( $newsroom->get_error_message() );
		}
		$candidates   = array();
		$file_entries = array();
		if ( ! empty( $_FILES['opml']['tmp_name'] ) && is_uploaded_file( $_FILES['opml']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- temp path from PHP.
			$xml          = (string) file_get_contents( $_FILES['opml']['tmp_name'], false, null, 0, 5000000 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local upload.
			$file_entries = Exporter::parse( $xml );
		}
		$text = isset( $_POST['urls'] ) ? sanitize_textarea_field( wp_unslash( $_POST['urls'] ) ) : '';
		foreach ( Discovery::urls( $text ) as $url ) {
			$candidates[] = array(
				'feed_url' => $url,
				'title'    => '',
				'site_url' => '',
				'checked'  => false,
				'folder'   => '',
			);
		}
		$default_folder = isset( $_POST['folder'] ) ? sanitize_text_field( wp_unslash( $_POST['folder'] ) ) : '';
		$fulltext       = ! empty( $_POST['fulltext'] );
		$added          = 0;
		$taken          = array();
		$updated        = 0;
		$failed         = array();
		$overwrite      = ! empty( $_POST['overwrite'] );
		foreach ( $file_entries as $entry ) {
			if ( '' !== $default_folder && ! $entry['folders'] ) {
				$entry['folders'] = array( $default_folder );
			}
			if ( $fulltext && ! isset( $entry['settings']['fulltext'] ) ) {
				$entry['settings']['fulltext'] = true;
			}
			$result = Exporter::apply( $entry, $newsroom, $overwrite );
			if ( 'created' === $result ) {
				++$added;
			} elseif ( 'updated' === $result ) {
				++$updated;
			} else {
				$taken[] = $entry['feed_url'];
			}
		}
		foreach ( $candidates as $candidate ) {
			$feeds = $candidate['checked'] ? array( $candidate ) : self::discover( $candidate['feed_url'] );
			if ( ! $feeds ) {
				$failed[] = $candidate['feed_url'];
				continue;
			}
			foreach ( $feeds as $feed ) {
				$created = self::create( $feed, $fulltext, $newsroom, '' !== $default_folder ? $default_folder : (string) ( $candidate['folder'] ?? '' ) );
				if ( is_wp_error( $created ) ) {
					$taken[] = $feed['feed_url'];
				} else {
					++$added;
				}
			}
		}
		$message = sprintf(
			/* translators: 1: added, 2: skipped */
			__( '%1$d sources created, %2$d already existed.', 'autonewshost' ),
			$added,
			count( $taken )
		);
		if ( $updated ) {
			/* translators: %d: number of sources */
			$message .= ' ' . sprintf( __( '%d existing sources updated.', 'autonewshost' ), $updated );
		}
		if ( $failed ) {
			/* translators: %s: hosts */
			$message .= ' ' . sprintf( __( 'No feed found at: %s.', 'autonewshost' ), implode( ', ', array_unique( $failed ) ) ) . ' ' . __( 'For a page without a feed use "Source without a feed" below.', 'autonewshost' );
		}
		self::finish( $message, $taken );
	}

	/**
	 * The URL itself if it is a feed, else the feeds the page announces.
	 *
	 * @param string $url URL.
	 * @return array<int,array{feed_url:string,title:string,site_url:string}>
	 */
	private static function discover( string $url ): array {
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 10,
				'limit_response_size' => 1000000,
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}
		$body = (string) wp_remote_retrieve_body( $response );
		if ( Discovery::is_feed( $body ) ) {
			$title = preg_match( '/<title[^>]*>(?:<!\[CDATA\[)?(.*?)(?:\]\]>)?<\/title>/is', $body, $m ) ? trim( html_entity_decode( wp_strip_all_tags( $m[1] ) ) ) : '';
			return array(
				array(
					'feed_url' => $url,
					'title'    => $title,
					'site_url' => '',
				),
			);
		}
		$page_title = preg_match( '/<title[^>]*>(.*?)<\/title>/is', $body, $m ) ? trim( html_entity_decode( wp_strip_all_tags( $m[1] ) ) ) : '';
		if ( ! Discovery::feed_links( $body, $url ) ) {
			$probed = WebSourcesAdmin::probe( $url );
			if ( $probed ) {
				$probed[0]['title'] = '' !== $page_title ? $page_title : $probed[0]['title'];
				return $probed;
			}
		}
		return array_map(
			static fn( array $feed ): array => array(
				'feed_url' => $feed['feed_url'],
				'title'    => trim( $page_title . ( '' !== $feed['title'] && $feed['title'] !== $page_title ? ' – ' . $feed['title'] : '' ) ),
				'site_url' => $url,
			),
			Discovery::feed_links( $body, $url )
		);
	}

	/**
	 * Creates one source, or nothing when another source has the address.
	 *
	 * @param array{feed_url:string,title:string,site_url:string,type?:string} $feed     Feed.
	 * @param bool                                                            $fulltext Load article texts.
	 * @param int                                                             $newsroom Newsroom id.
	 * @param string                                                          $folder   Folder name, empty for none.
	 * @return int|\WP_Error Source id.
	 */
	public static function create( array $feed, bool $fulltext, int $newsroom, string $folder = '' ) {
		$id = wp_insert_post(
			array(
				'post_type'   => SourcePostType::NAME,
				'post_status' => 'publish',
				'post_title'  => '' !== $feed['title'] ? mb_substr( $feed['title'], 0, 190 ) : Url::host( $feed['feed_url'] ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$saved = Feeds::save( $id, $newsroom, $feed['feed_url'] );
		if ( is_wp_error( $saved ) ) {
			wp_delete_post( $id, true );
			return $saved;
		}
		update_post_meta( $id, 'anh_nd_source_type', \Autonewshost\Newsdesk\Fetch\WebSource::type( $feed['type'] ?? 'rss' ) );
		update_post_meta( $id, 'anh_nd_site_url', esc_url_raw( $feed['site_url'] ) );
		update_post_meta( $id, 'anh_nd_active', true );
		update_post_meta( $id, 'anh_nd_fulltext', $fulltext );
		update_post_meta( $id, 'anh_nd_fetch_interval', 15 );
		$term = Folders::ensure( $folder );
		if ( $term ) {
			wp_set_object_terms( $id, array( $term ), Folders::TAXONOMY );
		}
		return (int) $id;
	}
}
