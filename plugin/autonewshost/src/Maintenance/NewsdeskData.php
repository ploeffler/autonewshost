<?php
/**
 * The newsdesk in the export file: sources, focus topics and settings.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Maintenance;

use Autonewshost\Newsdesk\Admin\SettingsPage;
use Autonewshost\Newsdesk\Focus\Focus;
use Autonewshost\Newsdesk\Module;
use Autonewshost\Newsdesk\Sources\Exporter;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsdesk\Sources\Folders;

defined( 'ABSPATH' ) || exit;

/**
 * Only the settings named here are written. Connections, connectors, sign-ins and the key of the
 * external cron are left out, and so are access data in feed addresses. Choices that point to
 * something of this website (categories, author, standard image) mean nothing elsewhere and are
 * left out too. Works only while the newsdesk runs. Callers check the rights.
 */
final class NewsdeskData {

	public const SETTINGS = array(
		'anh_nd_breaking',
		'anh_nd_breaking_banner',
		'anh_nd_card_styles',
		'anh_nd_category_depth',
		'anh_nd_check_daily_limit',
		'anh_nd_check_min_publishers',
		'anh_nd_check_per_run',
		'anh_nd_claimreview',
		'anh_nd_cross_language',
		'anh_nd_display_dedupe',
		'anh_nd_display_limits',
		'anh_nd_display_style',
		'anh_nd_events_images',
		'anh_nd_fetch_batch',
		'anh_nd_filter_rules',
		'anh_nd_focus_description',
		'anh_nd_focus_menu_max',
		'anh_nd_focus_proposals',
		'anh_nd_fulltext_per_run',
		'anh_nd_fulltext_priority_per_run',
		'anh_nd_group_window_hours',
		'anh_nd_image_builtin',
		'anh_nd_image_cc_by_sa',
		'anh_nd_image_mode',
		'anh_nd_image_stages',
		'anh_nd_indep_agency',
		'anh_nd_indep_debug',
		'anh_nd_indep_facts',
		'anh_nd_indep_lead',
		'anh_nd_indep_shingle',
		'anh_nd_interval_minutes',
		'anh_nd_keyword_aliases',
		'anh_nd_length_by_language',
		'anh_nd_length_level',
		'anh_nd_new_sections_per_day',
		'anh_nd_pair_judge',
		'anh_nd_pair_max',
		'anh_nd_publish_basis',
		'anh_nd_publish_min_publishers',
		'anh_nd_publish_mode',
		'anh_nd_related',
		'anh_nd_ressorts',
		'anh_nd_retention_days',
		'anh_nd_run_log_limit',
		'anh_nd_section_backfill',
		'anh_nd_section_blocklist',
		'anh_nd_target_language',
		'anh_nd_title_max',
		'anh_nd_trigger_on_visit',
	);

	/**
	 * Fields of a focus topic => how they are cleaned.
	 */
	private const TOPIC = array(
		'image_url'          => 'url',
		'from'               => 'date',
		'to'                 => 'date',
		'status'             => 'status',
		'rules'              => 'text',
		'auto'               => 'flag',
		'focus_text_auto_on' => 'flag',
		'focus_text_manual'  => 'flag',
	);

	/**
	 * Part of the file, empty while the newsdesk is off.
	 *
	 * @return array<string,mixed>
	 */
	public static function data(): array {
		if ( ! Module::running() ) {
			return array();
		}
		$sources = array();
		foreach ( Exporter::collect() as $entry ) {
			$owner = Feeds::owner( $entry['feed_url'] );
			if ( $owner ) {
				$entry['title'] = (string) get_post_field( 'post_title', $owner['source_id'], 'raw' );
			}
			$clean                 = Exporter::without_credentials( array( $entry ) )[0];
			$clean['newsroom']     = $owner['newsroom_id'] ?? 0;
			$clean['needs_access'] = $clean['feed_url'] !== $entry['feed_url'];
			$sources[]             = $clean;
		}
		$folders = array();
		foreach ( self::terms( Folders::TAXONOMY ) as $term ) {
			$rules = (string) get_term_meta( $term->term_id, Folders::RULES, true );
			if ( '' !== $rules ) {
				$folders[] = array(
					'path'  => self::path( $term ),
					'rules' => $rules,
				);
			}
		}
		$topics = array();
		foreach ( self::terms( Focus::TAXONOMY ) as $term ) {
			$topic = array(
				'name'        => $term->name,
				'slug'        => $term->slug,
				'description' => $term->description,
			);
			foreach ( array_keys( self::TOPIC ) as $field ) {
				if ( metadata_exists( 'term', $term->term_id, 'anh_nd_' . $field ) ) {
					$topic[ $field ] = (string) get_term_meta( $term->term_id, 'anh_nd_' . $field, true );
				}
			}
			$topics[] = $topic;
		}
		$settings = array();
		foreach ( self::SETTINGS as $name ) {
			$value = get_option( $name, null );
			if ( null !== $value ) {
				$settings[ $name ] = $value;
			}
		}
		return array(
			'sources'  => $sources,
			'folders'  => $folders,
			'topics'   => $topics,
			'settings' => $settings,
		);
	}

	/**
	 * Adds and updates, never removes.
	 *
	 * @param mixed          $data  Part of the file.
	 * @param array<int,int> $rooms Newsroom in the file => newsroom here.
	 * @return array{sources:int,topics:int,settings:int}|null Null while the newsdesk is off.
	 */
	public static function import( $data, array $rooms ): ?array {
		if ( ! Module::running() ) {
			return null;
		}
		$data  = is_array( $data ) ? $data : array();
		$count = array(
			'sources'  => 0,
			'topics'   => 0,
			'settings' => 0,
		);
		$list  = static fn( string $key ): array => array_filter( (array) ( $data[ $key ] ?? array() ), 'is_array' );
		$known = array();
		foreach ( Exporter::collect() as $entry ) {
			$known[ Exporter::clean_url( $entry['feed_url'] ) ] = true;
		}
		foreach ( $list( 'sources' ) as $raw ) {
			$entry = self::source( $raw );
			if ( ! $entry ) {
				continue;
			}
			if ( ! empty( $raw['needs_access'] ) ) {
				if ( isset( $known[ $entry['feed_url'] ] ) ) {
					continue; // The source here still has its access data.
				}
				$entry['settings']['active'] = false;
			}
			$room              = $rooms[ (int) ( $raw['newsroom'] ?? 0 ) ] ?? Feeds::default_newsroom();
			$count['sources'] += 'skipped' === Exporter::apply( $entry, $room, true ) ? 0 : 1;
		}
		foreach ( $list( 'folders' ) as $folder ) {
			foreach ( self::terms( Folders::TAXONOMY ) as $term ) {
				if ( is_string( $folder['path'] ?? null ) && is_string( $folder['rules'] ?? null ) && self::path( $term ) === $folder['path'] ) {
					update_term_meta( $term->term_id, Folders::RULES, wp_slash( sanitize_textarea_field( $folder['rules'] ) ) );
				}
			}
		}
		foreach ( $list( 'topics' ) as $topic ) {
			$count['topics'] += self::topic( $topic ) ? 1 : 0;
		}
		// Registers the checks of the settings, which update_option() then applies.
		if ( ! has_filter( 'sanitize_option_anh_nd_ressorts' ) ) {
			SettingsPage::settings();
		}
		foreach ( array_intersect_key( (array) ( $data['settings'] ?? array() ), array_flip( self::SETTINGS ) ) as $name => $value ) {
			update_option( $name, $value );
			++$count['settings'];
		}
		return $count;
	}

	/**
	 * A valid source of the file.
	 *
	 * @param array<string,mixed> $raw Entry.
	 * @return array<string,mixed>|null
	 */
	private static function source( array $raw ): ?array {
		foreach ( array( 'feed_url', 'title' ) as $key ) {
			if ( ! is_scalar( $raw[ $key ] ?? '' ) ) {
				return null;
			}
		}
		$raw['settings'] = array_filter( (array) ( $raw['settings'] ?? array() ), 'is_scalar' );
		$raw['folders']  = array_filter( (array) ( $raw['folders'] ?? array() ), 'is_string' );
		$entry           = Exporter::normalize( $raw );
		if ( $entry ) {
			$entry['title'] = sanitize_text_field( $entry['title'] );
		}
		return $entry;
	}

	/**
	 * Creates or updates a focus topic, recognised by its address part.
	 *
	 * @param array<string,mixed> $topic Entry of the file.
	 */
	private static function topic( array $topic ): bool {
		$text = static fn( string $key ): string => is_scalar( $topic[ $key ] ?? null ) ? (string) $topic[ $key ] : '';
		$slug = sanitize_title( $text( 'slug' ) );
		$name = sanitize_text_field( $text( 'name' ) );
		if ( '' === $slug || '' === $name ) {
			return false;
		}
		$fields = array(
			'name'        => wp_slash( $name ),
			'slug'        => $slug,
			'description' => wp_slash( wp_kses_post( $text( 'description' ) ) ),
		);
		$term   = get_term_by( 'slug', $slug, Focus::TAXONOMY );
		$saved  = $term ? wp_update_term( $term->term_id, Focus::TAXONOMY, $fields ) : wp_insert_term( $fields['name'], Focus::TAXONOMY, $fields );
		if ( is_wp_error( $saved ) ) {
			return false;
		}
		foreach ( self::TOPIC as $field => $kind ) {
			if ( ! isset( $topic[ $field ] ) ) {
				continue;
			}
			$value = $text( $field );
			switch ( $kind ) {
				case 'url':
					$value = esc_url_raw( $value );
					break;
				case 'date':
					$value = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
					break;
				case 'status':
					$value = 'closed' === $value ? 'closed' : 'running';
					break;
				case 'flag':
					$value = '1' === $value ? '1' : '0';
					break;
				default:
					$value = sanitize_textarea_field( $value );
			}
			update_term_meta( (int) $saved['term_id'], 'anh_nd_' . $field, wp_slash( $value ) );
		}
		return true;
	}

	/**
	 * All terms of a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return \WP_Term[]
	 */
	private static function terms( string $taxonomy ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);
		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * Folder with its parents as in Exporter::collect().
	 *
	 * @param \WP_Term $term Folder.
	 */
	private static function path( \WP_Term $term ): string {
		$names = array( $term->name );
		foreach ( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) as $id ) {
			$above = get_term( $id, $term->taxonomy );
			if ( $above instanceof \WP_Term ) {
				array_unshift( $names, $above->name );
			}
		}
		return implode( ' > ', $names );
	}
}
