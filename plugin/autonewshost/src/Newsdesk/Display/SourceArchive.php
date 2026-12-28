<?php
/**
 * Archive per source: taxonomy "anh_source_tag" with one term per source, set from
 * the lead source of a post. The archive has no limit; the front page limits
 * (see Limits) hide posts only on the posts page. The report links to it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Display;

defined( 'ABSPATH' ) || exit;

/**
 * Source taxonomy and links.
 */
final class SourceArchive {

	public const TAXONOMY = 'anh_source_tag';

	/** Address base the rewrite rules were last built for. */
	public const BASE_OPTION = 'anh_nd_source_base';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'init' ) );
		add_filter( 'the_content', array( self::class, 'on_content' ), 25 );
		add_filter( 'anh_nd_repair_tasks', array( self::class, 'add_task' ) );
		add_filter( 'anh_nd_repair_run_sourcearchive', static fn( $count, $apply ) => self::backfill( (bool) $apply ), 10, 2 );
	}

	/**
	 * Base of the address: "quelle" for German sites, else "source".
	 */
	public static function base(): string {
		return str_starts_with( (string) get_locale(), 'de' ) ? 'quelle' : 'source';
	}

	/**
	 * Registers the taxonomy.
	 */
	public static function init(): void {
		register_taxonomy(
			self::TAXONOMY,
			'post',
			array(
				'labels'            => array(
					'name'          => __( 'Sources', 'autonewshost' ),
					'singular_name' => __( 'Source', 'autonewshost' ),
				),
				'public'            => true,
				'query_var'         => 'fc_source', // Public address, unchanged since Cross-Source Fact Check.
				'hierarchical'      => false,
				'show_ui'           => false,
				'show_in_rest'      => false,
				'show_admin_column' => false,
				'rewrite'           => array(
					'slug'       => self::base(),
					'with_front' => false,
				),
			)
		);
		if ( get_option( self::BASE_OPTION ) !== self::base() ) {
			flush_rewrite_rules( false );
			update_option( self::BASE_OPTION, self::base() );
		}
	}

	/**
	 * Sets the source term of a post from its lead source.
	 *
	 * @param int $post_id   Post.
	 * @param int $source_id Source post (0 = none).
	 */
	public static function assign( int $post_id, int $source_id ): void {
		$name = $source_id > 0 ? trim( (string) get_the_title( $source_id ) ) : '';
		if ( '' === $name ) {
			wp_set_object_terms( $post_id, array(), self::TAXONOMY );
			return;
		}
		wp_set_object_terms( $post_id, array( $name ), self::TAXONOMY );
	}

	/**
	 * Link "More from …" at the end of the report.
	 *
	 * @param mixed $content Content.
	 * @return mixed
	 */
	public static function on_content( $content ) {
		if ( ! is_string( $content ) || ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$terms = get_the_terms( (int) get_the_ID(), self::TAXONOMY );
		if ( ! is_array( $terms ) || ! $terms ) {
			return $content;
		}
		$term = reset( $terms );
		$link = get_term_link( $term );
		if ( is_wp_error( $link ) ) {
			return $content;
		}
		/* translators: %s: name of the source */
		return $content . '<p class="fc-more-source"><a href="' . esc_url( $link ) . '">' . esc_html( sprintf( __( 'More from %s', 'autonewshost' ), $term->name ) ) . '</a></p>';
	}

	/**
	 * Repair task entry.
	 *
	 * @param array<string,array{label:string,text:string}> $tasks Tasks.
	 * @return array<string,array{label:string,text:string}>
	 */
	public static function add_task( array $tasks ): array {
		$tasks['sourcearchive'] = array(
			'label' => __( 'Sort posts into source archives', 'autonewshost' ),
			'text'  => __( 'Adds posts with a known lead source to the archive of that source, 300 posts per click; repeat until nothing is left.', 'autonewshost' ),
		);
		return $tasks;
	}

	/**
	 * Posts with a lead source but without a source term.
	 *
	 * @param int $limit Maximum number.
	 * @return int[]
	 */
	public static function missing( int $limit ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'              => 'post',
					'post_status'            => 'any',
					'posts_per_page'         => $limit,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- batch job.
						array(
							'key'     => '_anh_nd_lead_source',
							'value'   => 0,
							'type'    => 'NUMERIC',
							'compare' => '>',
						),
					),
					'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- batch job.
						array(
							'taxonomy' => self::TAXONOMY,
							'operator' => 'NOT EXISTS',
						),
					),
				)
			)
		);
	}

	/**
	 * Runs the backfill.
	 *
	 * @param bool $apply False only counts.
	 * @return int Posts in this batch.
	 */
	public static function backfill( bool $apply ): int {
		$ids = self::missing( 300 );
		if ( $apply ) {
			foreach ( $ids as $id ) {
				self::assign( $id, (int) get_post_meta( $id, '_anh_nd_lead_source', true ) );
			}
		}
		return count( $ids );
	}
}
