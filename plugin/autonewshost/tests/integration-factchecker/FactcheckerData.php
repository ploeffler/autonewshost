<?php
/**
 * Data as Cross-Source Fact Check 2.2.2 leaves it in the database.
 *
 * @package Autonewshost
 */

use Autonewshost\Migration\Names;
use Autonewshost\Newsdesk\Data\Schema;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- fixed table names.

/**
 * Sources, events with checks, terms, posts, settings and connections with invented content.
 */
final class FactcheckerData {

	public const KEY   = 'sk-ant-api03-test-only';
	public const TOKEN = 'connector-token-test-only';

	/**
	 * Ids by name.
	 *
	 * @var array<string,int>
	 */
	public array $ids = array();

	/**
	 * Creates everything.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 */
	public function __construct( WP_UnitTest_Factory $factory ) {
		self::tables();
		foreach ( array_keys( Names::TAXONOMIES ) as $taxonomy ) {
			register_taxonomy( $taxonomy, 'fc_folder' === $taxonomy ? 'fc_source' : 'post', array( 'hierarchical' => 'fc_folder' === $taxonomy ) );
		}
		$this->terms( $factory );
		$this->sources( $factory );
		$this->posts( $factory );
		foreach ( array_keys( Names::TAXONOMIES ) as $taxonomy ) {
			unregister_taxonomy( $taxonomy );
		}
		$this->rows();
		$this->options();
	}

	/**
	 * Empty tables. They have the columns of the tables here, which were copied from there.
	 */
	private static function tables(): void {
		global $wpdb;
		self::drop();
		Schema::install();
		foreach ( array_keys( Names::TABLES ) as $name ) {
			$wpdb->query( "CREATE TABLE {$wpdb->prefix}fc_{$name} LIKE " . Schema::table( $name ) );
		}
		Schema::drop();
		update_option( Names::DB_VERSION, '13' );
	}

	/**
	 * Removes the tables of both plugins.
	 */
	public static function drop(): void {
		global $wpdb;
		foreach ( array_keys( Names::TABLES ) as $name ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fc_{$name}" );
		}
		Schema::drop();
	}

	/**
	 * Adds a row.
	 *
	 * @param string              $table Table without prefix.
	 * @param array<string,mixed> $row   Values.
	 */
	public static function add( string $table, array $row ): void {
		global $wpdb;
		if ( false === $wpdb->insert( $wpdb->prefix . 'fc_' . $table, $row ) ) {
			throw new RuntimeException( esc_html( $wpdb->last_error ) );
		}
	}

	private function terms( WP_UnitTest_Factory $factory ): void {
		$term = static function ( string $taxonomy, string $name, array $args = array() ) use ( $factory ): int {
			return $factory->term->create( array_merge( compact( 'taxonomy', 'name' ), $args ) );
		};
		// The child has the smaller id, so the order of creation does not help.
		$this->ids['region'] = $term( 'fc_folder', 'Region' );
		$this->ids['news']   = $term( 'fc_folder', 'News' );
		wp_update_term( $this->ids['region'], 'fc_folder', array( 'parent' => $this->ids['news'] ) );
		$this->ids['focus']   = $term( 'fc_focus', 'Bridge "Talheim"', array( 'description' => 'All about the <strong>bridge</strong>.' ) );
		$this->ids['closed']  = $term( 'fc_focus', 'Old topic' );
		$this->ids['archive'] = $term( 'fc_source', 'One' );
		$this->ids['rating']  = $term( 'fc_rating', 'Confirmed', array( 'slug' => 'confirmed' ) );
		$this->ids['place']   = $term( 'fc_region', 'Talheim' );
		add_term_meta( $this->ids['region'], 'fc_folder_rules', "-Sport\n-Quiz" );
		add_term_meta( $this->ids['focus'], 'fc_rules', 'bridge talheim' );
		add_term_meta( $this->ids['focus'], 'fc_status', 'running' );
	}

	private function sources( WP_UnitTest_Factory $factory ): void {
		global $wpdb;
		foreach (
			array(
				'one'   => array( 'One', 'https://one.example.org/feed', 'publish' ),
				'two'   => array( 'Two & Co \ Ltd', 'https://two.example.net/feed?token=abc', 'publish' ),
				'twin'  => array( 'One again', 'http://www.one.example.org/feed/', 'publish' ),
				'trash' => array( 'Gone', 'https://gone.example.org/feed', 'trash' ),
			) as $name => [ $title, $url, $status ]
		) {
			$id = $factory->post->create(
				array(
					'post_type'   => 'fc_source',
					'post_title'  => $name,
					'post_status' => $status,
				)
			);
			$wpdb->update( $wpdb->posts, array( 'post_title' => $title ), array( 'ID' => $id ) );
			clean_post_cache( $id );
			add_post_meta( $id, 'fc_feed_url', $url );
			add_post_meta( $id, 'fc_active', '1' );
			add_post_meta( $id, 'fc_filter_rules', wp_slash( "-Werbung \\ \"quoted\"\n100%" ) );
			$this->ids[ $name ] = $id;
		}
		wp_set_object_terms( $this->ids['one'], array( $this->ids['region'], $this->ids['news'] ), 'fc_folder' );
	}

	private function posts( WP_UnitTest_Factory $factory ): void {
		$post = $factory->post->create( array( 'post_title' => 'Harbour bridge closed' ) );
		add_post_meta( $post, '_fc_event_id', '7' );
		add_post_meta( $post, '_fc_lead_source', (string) $this->ids['two'] );
		add_post_meta(
			$post,
			'_fc_related',
			array(
				1,
				2,
				'x' => '100%',
			)
		);
		add_post_meta( $post, 'fc_display_limit', '3' );
		add_post_meta( $post, 'other_plugin', 'x' );
		wp_set_object_terms( $post, $this->ids['focus'], 'fc_focus' );
		wp_set_object_terms( $post, $this->ids['archive'], 'fc_source' );
		wp_set_object_terms( $post, $this->ids['rating'], 'fc_rating' );
		wp_set_object_terms( $post, $this->ids['place'], 'fc_region' );
		$this->ids['post'] = $post;
	}

	private function rows(): void {
		foreach ( array( 21 => 'one', 22 => 'two', 23 => 'twin' ) as $id => $source ) { // phpcs:ignore WordPress.Arrays
			self::add(
				'articles',
				array(
					'id'           => $id,
					'uid'          => 'article-' . $id,
					'source_id'    => $this->ids[ $source ],
					'publisher'    => ucfirst( $source ),
					'title'        => 'Bridge closed',
					'url'          => "https://{$source}.example.org/{$id}",
					'published_at' => 1700000000,
					'event_id'     => 7,
				)
			);
		}
		self::add(
			'events',
			array(
				'id'              => 7,
				'headline'        => 'Harbour bridge closed',
				'title'           => 'Harbour bridge closed',
				'first_at'        => 1700000000,
				'last_at'         => 1700000100,
				'article_count'   => 3,
				'publisher_count' => 2,
				'status'          => 'published',
				'post_id'         => $this->ids['post'],
				'updated_at'      => 1700000100,
				'rating'          => 'confirmed',
				'check_id'        => 5,
				'checked_at'      => 1700000100,
			)
		);
		self::add(
			'checks',
			array(
				'id'       => 5,
				'event_id' => 7,
				'status'   => 'ok',
				'rating'   => 'confirmed',
			)
		);
		self::add(
			'claims',
			array(
				'id'       => 9,
				'check_id' => 5,
				'event_id' => 7,
				'claim'    => 'The bridge is closed.',
				'rating'   => 'confirmed',
			)
		);
		self::add(
			'evidence',
			array(
				'id'         => 11,
				'claim_id'   => 9,
				'article_id' => 21,
				'stance'     => 'supports',
				'quote'      => 'closed',
			)
		);
		self::add( 'pairs', array( 'pair_key' => '21-22', 'same' => 1 ) ); // phpcs:ignore WordPress.Arrays
		self::add( 'claim_reviews', array( 'claim_key' => 'abc', 'event_id' => 7, 'verdict' => 'ok' ) ); // phpcs:ignore WordPress.Arrays
		self::add( 'claim_log', array( 'id' => 3, 'event_id' => 7, 'action' => 'verdict' ) ); // phpcs:ignore WordPress.Arrays
		foreach ( array( 'one', 'two', 'twin' ) as $source ) {
			self::add( 'stats', array( 'day' => '2026-12-01', 'source_id' => $this->ids[ $source ], 'ressort' => 'local', 'articles' => 1 ) ); // phpcs:ignore WordPress.Arrays
			self::add( 'stat_report', array( 'period' => 30, 'ressort' => 'local', 'source_id' => $this->ids[ $source ] ) ); // phpcs:ignore WordPress.Arrays
		}
		self::add( 'stat_pairs', array( 'day' => '2026-12-01', 'source_id' => $this->ids['two'], 'from_id' => $this->ids['one'], 'n' => 2 ) ); // phpcs:ignore WordPress.Arrays
		self::add( 'stat_claims', array( 'id' => 1, 'day' => '2026-12-01', 'source_id' => $this->ids['twin'], 'event_id' => 7 ) ); // phpcs:ignore WordPress.Arrays
		self::add( 'stat_clusters', array( 'id' => 1, 'day' => '2026-12-01', 'source_id' => $this->ids['one'], 'event_id' => 7, 'article_id' => 21 ) ); // phpcs:ignore WordPress.Arrays
	}

	private function options(): void {
		update_option( 'factchecker_interval_minutes', 20 );
		update_option( 'factchecker_pair_judge', '' );
		update_option( 'factchecker_cron_key', 'cron-key-test-only' );
		update_option( 'factchecker_yep_key', 'clear-text-test-only' );
		update_option( 'factchecker_run_lock', time() );
		update_option( 'factchecker_repair', array( 'big' => 1 ), false );
		update_option(
			'factchecker_connections',
			array(
				array(
					'id'          => 'anthropic-1',
					'driver'      => 'anthropic',
					'label'       => 'Check',
					'enabled'     => true,
					'purposes'    => array( 'check' ),
					'settings'    => array(
						'api_key'    => self::KEY,
						'model'      => 'test-model',
						'connectors' => 'custom-1',
					),
					'limit_calls' => 50,
					'order'       => 1,
				),
				array(
					'id'       => 'mirror-1',
					'driver'   => 'mirror',
					'label'    => 'Display',
					'settings' => array( 'base_url' => 'https://display.example.org' ),
					'order'    => 2,
				),
			)
		);
		update_option( 'factchecker_connections_migrated', array( 'anthropic', 'yep', '_sealed' ) );
		update_option(
			'factchecker_connectors',
			array(
				array(
					'id'      => 'custom-1',
					'service' => 'custom',
					'label'   => 'Archive search',
					'enabled' => true,
					'url'     => 'https://mcp.example.org',
					'token'   => self::TOKEN,
				),
			)
		);
		update_option(
			'factchecker_oauth',
			array(
				'custom-1' => array(
					'server'    => array( 'authorization_endpoint' => 'https://mcp.example.org/authorize' ),
					'client_id' => 'client-test-only',
				),
			)
		);
		update_option( 'widget_factchecker_rating', array( 2 => array( 'title' => 'Rating' ), '_multiwidget' => 1 ) ); // phpcs:ignore WordPress.Arrays
		update_option( 'theme_mods_blocksy', array( 'factchecker_post_layout' => 'factchecker', 'other' => 1 ) ); // phpcs:ignore WordPress.Arrays
	}
}
