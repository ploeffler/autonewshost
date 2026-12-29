<?php
/**
 * Integration test: takeover of the data of Cross-Source Fact Check (W9-A).
 *
 * @package Autonewshost
 */

use Autonewshost\Migration\Copy;
use Autonewshost\Migration\Names;
use Autonewshost\Migration\Renamed;
use Autonewshost\Migration\Takeover;
use Autonewshost\Migration\TakeoverPage;
use Autonewshost\Newsdesk\Api\Events;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connectors\Repository as Connectors;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Module;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Source\FactcheckerApi;

require_once __DIR__ . '/FactcheckerData.php';

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- fixed table names.

/**
 * Same numbers before and after, nothing twice, nothing lost when the other plugin is deleted.
 */
class TakeoverTest extends WP_UnitTestCase {

	/**
	 * Data of the other plugin.
	 *
	 * @var FactcheckerData
	 */
	private FactcheckerData $data;

	public function set_up(): void {
		parent::set_up();
		Newsrooms::save_newsroom(
			array(
				'key'  => Seeder::DEFAULT_KEY,
				'name' => 'General',
			)
		);
		delete_option( Takeover::OPTION );
		delete_option( Takeover::REPORT );
		$this->data = new FactcheckerData( self::factory() );
	}

	public function tear_down(): void {
		FactcheckerData::drop();
		foreach ( Names::TAXONOMIES as $taxonomy ) {
			if ( taxonomy_exists( $taxonomy ) ) {
				unregister_taxonomy( $taxonomy );
			}
		}
		parent::tear_down();
	}

	/**
	 * Everything in the database that belongs to one of the plugins.
	 *
	 * @param bool $ours Data of the newsdesk instead of the originals.
	 * @return array<string,mixed>
	 */
	private function snapshot( bool $ours ): array {
		global $wpdb;
		$all        = array();
		$taxonomies = "'" . implode( "','", $ours ? Names::TAXONOMIES : array_keys( Names::TAXONOMIES ) ) . "'";
		foreach ( array_keys( Names::TABLES ) as $name ) {
			$table = $ours ? Schema::table( $name ) : $wpdb->prefix . 'fc_' . $name;
			if ( Copy::columns( $table ) ) {
				$all[ $name ] = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY 1, 2, 3", ARRAY_A );
			}
		}
		$all['posts']     = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_status, post_name FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID", $ours ? 'anh_source' : 'fc_source' ), ARRAY_A );
		$all['fields']    = $wpdb->get_results( "SELECT * FROM {$wpdb->postmeta} WHERE " . Copy::keys( 'meta_key', $ours ) . ' ORDER BY meta_id', ARRAY_A );
		$all['terms']     = $wpdb->get_results( "SELECT * FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id WHERE x.taxonomy IN ({$taxonomies}) ORDER BY t.term_id", ARRAY_A );
		$all['termmeta']  = $wpdb->get_results( "SELECT * FROM {$wpdb->termmeta} WHERE " . Copy::keys( 'meta_key', $ours ) . ' ORDER BY meta_id', ARRAY_A );
		$all['relations'] = $wpdb->get_results( "SELECT r.* FROM {$wpdb->term_relationships} r INNER JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id WHERE x.taxonomy IN ({$taxonomies}) ORDER BY 1, 2", ARRAY_A );
		$all['options']   = $wpdb->get_results( 'SELECT option_name, option_value, autoload FROM ' . $wpdb->options . " WHERE option_name LIKE '" . ( $ours ? '%anh\_nd\_%' : '%factchecker\_%' ) . "' AND option_name NOT LIKE '%takeover%' ORDER BY option_name", ARRAY_A );
		if ( $ours && Copy::columns( Schema::table( 'feeds' ) ) ) {
			$all['feeds'] = $wpdb->get_results( 'SELECT * FROM ' . Schema::table( 'feeds' ) . ' ORDER BY 1', ARRAY_A );
		}
		return $all;
	}

	/**
	 * Id of a copied source.
	 *
	 * @param string $name Name in the test data.
	 */
	private function source( string $name ): int {
		return Copy::source_map()[ $this->data->ids[ $name ] ] ?? 0;
	}

	/**
	 * Runs the takeover to its end.
	 */
	private function take_over(): void {
		$state = Takeover::run( 60 );
		$this->assertSame( '', $state['error'] );
		$this->assertSame( Takeover::DONE, $state['status'], (string) wp_json_encode( array_filter( Takeover::survey(), static fn( $row ) => $row['missing'] > 0 ) ) );
	}

	public function test_dry_run_counts_and_writes_nothing(): void {
		$ours   = $this->snapshot( true );
		$survey = Takeover::survey();
		$this->assertSame( 3, $survey['sources']['total'], 'Without the one in the trash.' );
		$this->assertSame( 2, $survey['fc_folder']['total'] );
		$this->assertSame( 3, $survey['articles']['total'] );
		$this->assertSame( 1, $survey['fields']['total'] );
		$this->assertSame( 4, $survey['terms']['total'] );
		$this->assertSame( 2, $survey['connections']['total'] );
		$this->assertSame( 1, $survey['theme']['total'] );
		foreach ( $survey as $kind => $row ) {
			$this->assertGreaterThan( 0, $row['total'], $kind );
			$this->assertSame( $row['total'], $row['missing'], $kind );
		}
		$this->assertSame( $ours, $this->snapshot( true ) );
		$this->assertFalse( get_option( Schema::OPTION ) );
	}

	public function test_a_post_with_one_field_missing_counts_as_missing(): void {
		global $wpdb;
		$this->take_over();
		$this->assertSame( 0, Takeover::survey()['fields']['missing'] );
		$row = $wpdb->get_row( "SELECT m.meta_id, m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = 'post' AND m.meta_key LIKE '\\_anh\\_nd\\_%' LIMIT 1" );
		$wpdb->delete( $wpdb->postmeta, array( 'meta_id' => $row->meta_id ) );
		add_post_meta( (int) $row->post_id, '_anh_nd_only_here', '1' );
		$survey = Takeover::survey();
		$this->assertSame( 1, $survey['fields']['missing'] );
		$this->assertSame( 1, $survey['fields']['total'] );
	}

	public function test_same_numbers_after_the_takeover_and_the_originals_are_unchanged(): void {
		global $wp_filter;
		$before = Takeover::survey();
		$theirs = $this->snapshot( false );
		$this->take_over();
		$after = Takeover::survey();
		$this->assertSame( array_column( $before, 'total' ), array_column( $after, 'total' ) );
		$this->assertSame( 0, array_sum( array_column( $after, 'missing' ) ) );
		$this->assertSame( $theirs, $this->snapshot( false ) );
		$this->assertSame( array(), preg_grep( '/^anh_nd_/', array_keys( $wp_filter ) ), 'No hook is left behind.' );
		$this->assertSame( array(), preg_grep( '/^anh_nd_/', array_keys( array_merge( ...array_values( array_map( 'array_filter', _get_cron_array() ) ) ) ) ) );

		$ours = $this->snapshot( true );
		foreach ( array_keys( Names::TABLES ) as $table ) {
			$this->assertSame( count( $theirs[ $table ] ), count( $ours[ $table ] ), $table );
		}
		$this->assertSame( array( '7' ), array_column( $ours['events'], 'id' ) );
	}

	public function test_sources_go_to_the_default_newsroom_and_duplicates_are_named(): void {
		$this->take_over();
		$one = $this->source( 'one' );
		$two = $this->source( 'two' );
		$this->assertNotSame( $this->data->ids['one'], $one );
		$this->assertSame( $one, $this->source( 'twin' ) );
		$this->assertSame( 0, $this->source( 'trash' ) );
		$this->assertSame( Feeds::default_newsroom(), Feeds::newsroom_of( $one ) );
		$this->assertSame( $two, Feeds::owner( 'https://two.example.net/feed?token=abc' )['source_id'] );
		$this->assertSame( 'Two & Co \ Ltd', get_post_field( 'post_title', $two, 'raw' ) );
		$this->assertSame( "-Werbung \\ \"quoted\"\n100%", get_post_meta( $two, 'anh_nd_filter_rules', true ) );
		$this->assertSame( array( '1' ), get_post_meta( $two, 'anh_nd_active', false ) );

		$duplicates = array_values( Takeover::report()['duplicates'] );
		$this->assertSame( array( 'One again' ), array_column( $duplicates, 'title' ) );
		$this->assertSame( array( 'One' ), array_column( $duplicates, 'kept' ) );

		// Reports of the duplicate count for the source that has the address.
		$articles = array_column( $this->snapshot( true )['articles'], 'source_id', 'id' );
		$this->assertSame( array( 21 => (string) $one, 22 => (string) $two, 23 => (string) $one ), $articles ); // phpcs:ignore WordPress.Arrays
		$pairs = $this->snapshot( true )['stat_pairs'];
		$this->assertSame( array( (string) $two, (string) $one ), array( $pairs[0]['source_id'], $pairs[0]['from_id'] ) );
	}

	public function test_terms_posts_settings_and_connections(): void {
		$this->take_over();
		$ids = $this->data->ids;
		foreach ( Names::TAXONOMIES as $taxonomy ) {
			register_taxonomy( $taxonomy, 'anh_folder' === $taxonomy ? 'anh_source' : 'post', array( 'hierarchical' => 'anh_folder' === $taxonomy ) );
		}
		$focus = get_the_terms( $ids['post'], 'anh_focus' );
		$this->assertSame( array( 'Bridge "Talheim"' ), wp_list_pluck( $focus, 'name' ) );
		$this->assertSame( 'All about the <strong>bridge</strong>.', $focus[0]->description );
		$this->assertSame( 1, $focus[0]->count );
		$this->assertSame( 'bridge talheim', get_term_meta( $focus[0]->term_id, 'anh_nd_rules', true ) );
		foreach ( array( 'anh_source_tag', 'anh_rating', 'anh_region' ) as $taxonomy ) {
			$this->assertCount( 1, get_the_terms( $ids['post'], $taxonomy ), $taxonomy );
		}
		$region = get_term_by( 'slug', 'region', 'anh_folder' );
		$this->assertSame( 'News', get_term( $region->parent, 'anh_folder' )->name );
		$this->assertSame( "-Sport\n-Quiz", get_term_meta( $region->term_id, 'anh_nd_folder_rules', true ) );
		$this->assertCount( 2, wp_get_object_terms( $this->source( 'one' ), 'anh_folder' ) );

		$this->assertSame( '7', get_post_meta( $ids['post'], '_anh_nd_event_id', true ) );
		$this->assertSame( (string) $this->source( 'two' ), get_post_meta( $ids['post'], '_anh_nd_lead_source', true ) );
		$this->assertSame( array( 1, 2, 'x' => '100%' ), get_post_meta( $ids['post'], '_anh_nd_related', true ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( '3', get_post_meta( $ids['post'], 'anh_nd_display_limit', true ) );

		$this->assertSame( '20', (string) get_option( 'anh_nd_interval_minutes' ) );
		$this->assertSame( '', get_option( 'anh_nd_pair_judge' ) );
		$this->assertSame( 'cron-key-test-only', get_option( 'anh_nd_cron_key' ) );
		$this->assertFalse( get_option( 'anh_nd_run_lock' ) );
		$this->assertFalse( get_option( 'anh_nd_yep_key' ), 'Old keys in clear text are not copied.' );
		$this->assertArrayNotHasKey( 'anh_nd_repair', wp_load_alloptions( true ) );
		$this->assertSame( 'factchecker', get_option( 'theme_mods_blocksy' )['anh_nd_post_layout'] );
		$this->assertSame( 'factchecker', get_option( 'theme_mods_blocksy' )['factchecker_post_layout'] );

		$connection = Connections::get( 'anthropic-1' );
		$this->assertSame( FactcheckerData::KEY, $connection->get( 'api_key' ) );
		$this->assertSame( 'custom-1', $connection->get( 'connectors' ) );
		$this->assertSame( 50, $connection->limit_calls );
		$this->assertSame( FactcheckerData::TOKEN, Connectors::get( 'custom-1' )->token );
		$this->assertSame( 'test-model', get_option( 'anh_nd_connections' )[0]['settings']['model'], 'Only secrets are encrypted.' );
		$stored = (string) wp_json_encode( array( $this->snapshot( true )['options'], get_option( Takeover::REPORT ) ) );
		foreach ( array( FactcheckerData::KEY, FactcheckerData::TOKEN, 'clear-text-test-only' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $stored );
		}
		$this->assertSame( array( 'anthropic', 'yep' ), get_option( 'anh_nd_connections_migrated' ) );
	}

	public function test_second_run_changes_nothing(): void {
		$this->take_over();
		$first = $this->snapshot( true );
		$this->take_over();
		$this->assertSame( $first, $this->snapshot( true ) );
	}

	public function test_can_be_interrupted_after_every_part(): void {
		$parts = 0;
		do {
			$state = Takeover::run( 0 );
			$this->assertSame( '', $state['error'] );
			$this->assertLessThan( 100, ++$parts );
		} while ( Takeover::RUNNING === $state['status'] );
		$this->assertGreaterThan( count( Copy::steps() ) - 1, $parts );
		$this->assertSame( Takeover::DONE, $state['status'] );
		$first = $this->snapshot( true );
		$this->take_over();
		$this->assertSame( $first, $this->snapshot( true ) );
	}

	public function test_a_second_run_follows_what_the_other_plugin_did_meanwhile(): void {
		global $wpdb;
		$this->take_over();
		$this->assertFalse( Takeover::outdated() );
		$ids = $this->data->ids;
		$wpdb->update( $wpdb->prefix . 'fc_events', array( 'status' => 'updated', 'updated_at' => 1700009999 ), array( 'id' => 7 ) ); // phpcs:ignore WordPress.Arrays
		$wpdb->delete( $wpdb->prefix . 'fc_claims', array( 'id' => 9 ) );
		FactcheckerData::add( 'claims', array( 'id' => 10, 'check_id' => 6, 'event_id' => 7, 'claim' => 'It opens soon.' ) ); // phpcs:ignore WordPress.Arrays
		update_post_meta( $ids['post'], '_fc_lead_source', (string) $ids['one'] );
		delete_post_meta( $ids['post'], 'fc_display_limit' );
		update_option( 'factchecker_interval_minutes', 30 );
		update_option( 'factchecker_pair_judge', '1' );
		update_option( 'anh_nd_pair_judge', 'own' );
		$this->assertTrue( Takeover::outdated() );
		$this->take_over();
		$ours = $this->snapshot( true );
		$this->assertSame( array( 'updated' ), array_column( $ours['events'], 'status' ) );
		$this->assertSame( array( '10' ), array_column( $ours['claims'], 'id' ) );
		$this->assertSame( array( (string) $this->source( 'one' ) ), get_post_meta( $ids['post'], '_anh_nd_lead_source', false ) );
		$this->assertSame( '', get_post_meta( $ids['post'], 'anh_nd_display_limit', true ) );
		$this->assertSame( '30', (string) get_option( 'anh_nd_interval_minutes' ) );
		$this->assertSame( 'own', get_option( 'anh_nd_pair_judge' ), 'What was set here stays.' );
	}

	public function test_nothing_is_missing_after_the_other_plugin_was_deleted(): void {
		$this->take_over();
		$before = $this->snapshot( true );
		$mods   = get_option( 'theme_mods_blocksy' );
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'cross-source-fact-check/cross-source-fact-check.php' );
		}
		require __DIR__ . '/fixtures/factchecker-uninstall.php';
		wp_cache_flush();
		$this->assertFalse( get_option( Names::DB_VERSION ) );
		$this->assertSame( array(), Copy::columns( Copy::their_table( 'events' ) ) );
		$this->assertSame( $before, $this->snapshot( true ) );
		$this->assertSame( $mods, get_option( 'theme_mods_blocksy' ) );
		$this->assertSame( FactcheckerData::KEY, Connections::get( 'anthropic-1' )->get( 'api_key' ) );
		$this->assertFalse( Takeover::waiting() );
	}

	public function test_an_episode_of_1_0_still_finds_its_events_and_sources(): void {
		$this->take_over();
		$api   = new FactcheckerApi( array( Events::class, 'query' ), array( Events::class, 'one' ) );
		$refs  = $api->sources( 7 );
		$claim = $api->claims( 7 );
		$this->assertSame( array( 21, 22, 23 ), array_map( static fn( $ref ): int => $ref->id, $refs ) );
		$this->assertSame( 'The bridge is closed.', $claim[0]->text );
		$this->assertSame( 21, $claim[0]->evidence[0]['source_id'] );
		$this->assertSame( $this->data->ids['post'], $api->post_for( 7 ) );
	}

	public function test_menus_and_sidebars_find_the_new_names(): void {
		$this->take_over();
		$menu = wp_create_nav_menu( 'Main' );
		register_taxonomy( 'anh_focus', 'post', array( 'public' => true ) );
		$item = self::factory()->post->create( array( 'post_type' => 'nav_menu_item', 'post_title' => '' ) ); // phpcs:ignore WordPress.Arrays
		foreach ( array( 'type' => 'taxonomy', 'object' => 'fc_focus', 'object_id' => (string) $this->data->ids['focus'], 'menu_item_parent' => '0', 'classes' => array( '' ), 'target' => '', 'xfn' => '', 'url' => '' ) as $key => $value ) { // phpcs:ignore WordPress.Arrays
			update_post_meta( $item, '_menu_item_' . $key, $value );
		}
		wp_set_object_terms( $item, $menu, 'nav_menu' );
		$this->assertCount( 0, array_filter( wp_get_nav_menu_items( $menu ), static fn( $i ) => empty( $i->_invalid ) ) );

		Renamed::register();
		$items = wp_get_nav_menu_items( $menu );
		$this->assertCount( 1, $items );
		$this->assertSame( 'anh_focus', $items[0]->object );
		$this->assertStringContainsString( 'Talheim', $items[0]->title );
		$this->assertStringContainsString( 'anh_focus', $items[0]->url );
		$this->assertFalse( $items[0]->_invalid );

		$sidebars = array(
			'sidebar-1'     => array( 'factchecker_rating-2', 'search-1' ),
			'array_version' => 3,
		);
		$this->assertSame( array( 'anh_nd_rating-2', 'search-1' ), Renamed::sidebars( $sidebars )['sidebar-1'] );
		$this->assertSame( 3, Renamed::sidebars( $sidebars )['array_version'] );
		$this->assertSame( 'Rating', get_option( 'widget_anh_nd_rating' )[2]['title'] );
	}

	public function test_the_newsdesk_waits_until_the_data_is_here(): void {
		global $wpdb;
		$this->assertTrue( Takeover::waiting() );
		$this->assertFalse( Module::running() );
		Takeover::offer();
		$this->assertSame( Schema::VERSION, get_option( Schema::OPTION ), 'Everything that reads the tables finds them.' );
		$this->assertTrue( Takeover::waiting() );
		$this->take_over();
		$this->assertFalse( Takeover::waiting() );

		// The other plugin worked on before it was deactivated.
		$wpdb->update( $wpdb->prefix . 'fc_events', array( 'updated_at' => 1700009999 ), array( 'id' => 7 ) );
		$this->assertTrue( Takeover::waiting() );
		Takeover::offer();
		$this->assertSame( Takeover::INCOMPLETE, Takeover::state()['status'] );
		$this->take_over();
		$this->assertFalse( Takeover::waiting() );
	}

	public function test_after_the_first_start_nothing_is_copied(): void {
		$this->take_over();
		Takeover::started();
		$this->assertSame( 'live', Takeover::obstacle() );
		$this->assertStringContainsString( 'has already started', $this->page() );
		$before = $this->snapshot( true );
		update_option( 'factchecker_interval_minutes', 99 );
		Takeover::run( 60 );
		$this->assertSame( $before, $this->snapshot( true ) );
	}

	public function test_own_events_and_old_versions_stop_the_takeover(): void {
		global $wpdb;
		update_option( Names::DB_VERSION, '12' );
		$this->assertSame( 'update', Takeover::obstacle() );
		update_option( Names::DB_VERSION, '13' );
		$this->assertSame( '', Takeover::obstacle() );
		Schema::install();
		$this->assertFalse( Takeover::waiting(), 'The newsdesk was in use before.' );
		$this->assertSame( '', Takeover::obstacle() );
		$wpdb->insert( Schema::table( 'events' ), array( 'headline' => 'Own' ) );
		$this->assertSame( 'own', Takeover::obstacle() );
		Takeover::run( 60 );
		$this->assertSame( '', Takeover::state()['status'] );
		update_option( Names::DB_VERSION, false );
		delete_option( Names::DB_VERSION );
		$this->assertSame( 'nothing', Takeover::obstacle() );
		$this->assertFalse( Takeover::waiting() );
	}

	public function test_what_exists_here_stays(): void {
		Schema::install();
		$own = self::factory()->post->create( array( 'post_type' => 'anh_source', 'post_title' => 'Mine' ) ); // phpcs:ignore WordPress.Arrays
		Feeds::save( $own, Feeds::default_newsroom(), 'https://one.example.org/feed' );
		register_taxonomy( 'anh_focus', 'post' );
		$term = self::factory()->term->create( array( 'taxonomy' => 'anh_focus', 'name' => 'Mine', 'slug' => 'old-topic' ) ); // phpcs:ignore WordPress.Arrays
		$this->take_over();
		$this->assertSame( $own, $this->source( 'one' ) );
		$this->assertSame( 'Mine', get_post_field( 'post_title', $own ) );
		$this->assertSame( array( 'One', 'One again' ), array_column( Takeover::report()['duplicates'], 'title' ) );
		$this->assertSame( 'Mine', get_term( $term )->name );
		$this->assertSame( $term, Copy::term_map( 'anh_focus' )[ $this->data->ids['closed'] ]['id'] );
		$first = $this->snapshot( true );
		$this->take_over();
		$this->assertSame( $first, $this->snapshot( true ) );
	}

	public function test_a_failure_is_shown_and_the_run_goes_on_later(): void {
		foreach ( get_posts( array( 'post_type' => 'anh_newsroom', 'numberposts' => -1 ) ) as $post ) { // phpcs:ignore WordPress.Arrays
			wp_delete_post( $post->ID, true );
		}
		update_option( Seeder::DONE_OPTION, '1' );
		$state = Takeover::run( 60 );
		$this->assertSame( Takeover::FAILED, $state['status'] );
		$this->assertNotSame( '', $state['error'] );
		$this->assertTrue( Takeover::waiting() );
		$this->assertStringContainsString( 'There is no newsroom', $this->page() );
		Newsrooms::save_newsroom( array( 'key' => Seeder::DEFAULT_KEY, 'name' => 'General' ) ); // phpcs:ignore WordPress.Arrays
		$this->take_over();
	}

	/**
	 * Prints the part of the page.
	 */
	private function page(): string {
		ob_start();
		TakeoverPage::render();
		return (string) ob_get_clean();
	}

	public function test_the_page_says_when_the_other_plugin_may_go(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$may = 'You can now deactivate Cross-Source Fact Check';
		$this->assertStringNotContainsString( $may, $this->page() );
		$this->assertStringContainsString( 'Take over now', $this->page() );
		$this->take_over();
		$html = $this->page();
		$this->assertStringContainsString( $may, $html );
		foreach ( array( 'One again', 'autonewshost/v1/newsdesk/run', 'Display instances', 'Archive search' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
		foreach ( array( FactcheckerData::KEY, FactcheckerData::TOKEN, 'cron-key-test-only', 'client-test-only' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $html );
		}
		FactcheckerData::add( 'articles', array( 'id' => 30, 'uid' => 'article-30', 'source_id' => $this->data->ids['one'] ) ); // phpcs:ignore WordPress.Arrays
		$this->assertStringNotContainsString( $may, $this->page() );
	}

	public function test_only_administrators_see_the_notice_and_can_start(): void {
		$notice = static function (): string {
			ob_start();
			TakeoverPage::notice();
			return (string) ob_get_clean();
		};
		set_current_screen( 'plugins' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', $notice() );
		$_REQUEST['_wpnonce'] = wp_create_nonce( TakeoverPage::ACTION );
		try {
			TakeoverPage::submit();
			$this->fail( 'An editor must not start the takeover.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( '', Takeover::state()['status'] );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringContainsString( 'tab=maintenance&#038;section=migration', $notice() );
		$_REQUEST['_wpnonce'] = 'wrong';
		$this->expectException( WPDieException::class );
		TakeoverPage::submit();
	}
}
