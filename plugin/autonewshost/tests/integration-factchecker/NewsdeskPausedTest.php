<?php
/**
 * Integration test: with Cross-Source Fact Check active, the newsdesk stays off (W8-A).
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Display\SourceArchive;
use Autonewshost\Newsdesk\Module;
use Autonewshost\Newsdesk\Run\Runner;
use Autonewshost\Source\Bridge;

/**
 * Autonewshost behaves like 1.0.0: no tables, no runs, no shortcodes.
 */
class NewsdeskPausedTest extends WP_UnitTestCase {

	/**
	 * Tables of the newsdesk. Activation must not create any.
	 *
	 * @return string[]
	 */
	private static function tables(): array {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'anh_nd_' ) . '%' ) );
	}

	/**
	 * Planned runs of the newsdesk.
	 *
	 * @return string[]
	 */
	private static function planned(): array {
		$hooks = array();
		foreach ( (array) _get_cron_array() as $events ) {
			$hooks = array_merge( $hooks, array_keys( (array) $events ) );
		}
		return array_values( preg_grep( '/^anh_nd_/', $hooks ) );
	}

	public function test_shows_run_and_the_newsdesk_does_not(): void {
		$this->assertTrue( Module::blocked() );
		$this->assertNotFalse( has_action( 'factchecker_event_published', array( Bridge::class, 'on_public' ) ) );
		$this->assertTrue( post_type_exists( 'anh_show' ) );
		$this->assertFalse( post_type_exists( 'anh_source' ) );
		$this->assertSame( 0, did_action( 'anh_nd_loaded' ) );
		foreach ( array( 'anh_folder', 'anh_source_tag', 'anh_focus', 'anh_rating', 'anh_region' ) as $taxonomy ) {
			$this->assertFalse( taxonomy_exists( $taxonomy ), $taxonomy );
		}
	}

	public function test_no_hook_shortcode_block_or_route_is_taken(): void {
		global $wp_filter, $shortcode_tags;
		$this->assertSame( array(), preg_grep( '/^anh_nd_/', array_keys( $wp_filter ) ) );
		$this->assertSame( array(), preg_grep( '/^factchecker_/', array_keys( $shortcode_tags ) ) );
		$this->assertSame( array(), preg_grep( '#^factchecker/#', array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) ) );
		$this->assertSame( array(), preg_grep( '#^/autonewshost/v1/newsdesk#', array_keys( rest_get_server()->get_routes() ) ) );
	}

	public function test_a_run_reaches_no_stage(): void {
		foreach ( Runner::STAGES as $stage ) {
			$this->assertFalse( has_action( 'anh_nd_stage_' . $stage ), $stage );
		}
		$this->assertSame( array(), self::planned() );
	}

	public function test_activation_creates_no_tables(): void {
		// Real tables instead of the temporary ones of the test suite, which SHOW TABLES does not list.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		Module::activate();
		Module::register();
		$this->assertSame( array(), self::tables() );
	}

	public function test_planned_runs_end_when_factchecker_takes_over(): void {
		update_option( SourceArchive::BASE_OPTION, 'source' );
		wp_schedule_event( time() + 60, 'hourly', 'anh_nd_run' );
		wp_schedule_event( time() + 60, 'hourly', 'factchecker_run' );
		$this->assertSame( array( 'anh_nd_run' ), self::planned() );
		Module::register();
		$this->assertSame( array(), self::planned() );
		$this->assertNotFalse( wp_next_scheduled( 'factchecker_run' ) );
	}
}
