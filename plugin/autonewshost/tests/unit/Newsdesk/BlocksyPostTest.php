<?php
/**
 * Tests for P19-17 (#416 part C): the Customizer choice "Autonewshost Post"
 * next to "Blog Posts" and the output of the Autonewshost layout on single
 * posts through "blocksy:single:canvas:custom-output".
 */

namespace {
	require_once __DIR__ . '/Support/BlocksyPostStubs.php';
}

namespace Autonewshost\Newsdesk\Tests {

	use Autonewshost\Newsdesk\Frontend\BlocksyPost;
	use Autonewshost\Newsdesk\Frontend\TileRadio;
	use PHPUnit\Framework\TestCase;

	final class BlocksyPostTest extends TestCase {

		protected function setUp(): void {
			anh_nd_test_reset();
			$GLOBALS['anh_nd_theme_mods']       = array();
			$GLOBALS['anh_nd_singular_type']    = 'post';
			$GLOBALS['anh_nd_test_title']       = 'Ein Beitrag';
			$GLOBALS['anh_nd_the_content']      = '<p>Bericht</p>';
			$GLOBALS['anh_nd_the_author']       = 'Redaktion';
			$GLOBALS['anh_nd_test_thumbnail']   = false;
			$GLOBALS['anh_nd_home_feed_thumb']  = false;
			$GLOBALS['anh_nd_home_feed_styles'] = array();
			$GLOBALS['anh_nd_test_excerpt']   = '';
		}

		protected function tearDown(): void {
			unset(
				$GLOBALS['anh_nd_theme_mods'],
				$GLOBALS['anh_nd_singular_type'],
				$GLOBALS['anh_nd_test_title'],
				$GLOBALS['anh_nd_the_content'],
				$GLOBALS['anh_nd_the_author'],
				$GLOBALS['anh_nd_test_thumbnail'],
				$GLOBALS['anh_nd_home_feed_thumb'],
				$GLOBALS['anh_nd_home_feed_styles'],
				$GLOBALS['anh_nd_test_excerpt']
			);
			anh_nd_test_reset();
		}

		/**
		 * Stores the choice as the Customizer would.
		 */
		private function select( string $layout ): void {
			$GLOBALS['anh_nd_theme_mods'][ BlocksyPost::LAYOUT ] = $layout;
		}

		private static function plugin_dir(): string {
			return dirname( __DIR__, 3 );
		}

		public function test_hook_names_match_blocksy(): void {
			$this->assertSame( 'blocksy:single:canvas:custom-output', BlocksyPost::FILTER );
			$this->assertSame( 'blocksy:single:content:custom-output', BlocksyPost::CONTENT_FILTER );
		}

		public function test_register_wires_customizer_and_single_filter(): void {
			BlocksyPost::register();

			$this->assertArrayHasKey( 'customize_register', $GLOBALS['anh_nd_test_filters'] );
			$this->assertArrayHasKey( 'customize_controls_enqueue_scripts', $GLOBALS['anh_nd_test_filters'] );
			$this->assertArrayHasKey( BlocksyPost::FILTER, $GLOBALS['anh_nd_test_filters'] );
			$this->assertContains( array( BlocksyPost::class, 'output' ), $GLOBALS['anh_nd_test_filters'][ BlocksyPost::FILTER ] );
		}

		public function test_plugin_boot_registers_the_blocksy_post_class(): void {
			$plugin = (string) file_get_contents( self::plugin_dir() . '/src/Newsdesk/Plugin.php' );
			$this->assertStringContainsString( 'Frontend\BlocksyPost::register();', $plugin );
		}

		public function test_blocksy_post_remains_the_default(): void {
			$this->assertSame( 'theme', BlocksyPost::layout() );
			$this->assertFalse( BlocksyPost::active() );
			$this->assertNull( BlocksyPost::output( null ) );
		}

		public function test_anh_nd_layout_replaces_the_single_post(): void {
			$this->select( 'factchecker' );

			$html = BlocksyPost::output( null );

			$this->assertIsString( $html );
			$this->assertStringContainsString( '<div class="fc-single ct-container">', $html );
			$this->assertStringContainsString( '<h1 class="fc-single-post__title">Ein Beitrag</h1>', $html );
			$this->assertStringContainsString( '<div class="entry-content fc-single-post__content"><p>Bericht</p></div>', $html );
		}

		public function test_meta_line_shows_date_and_author(): void {
			$this->select( 'factchecker' );

			$html = BlocksyPost::output( null );

			$this->assertStringContainsString( 'class="fc-single-post__meta"', $html );
			$this->assertStringContainsString( 'fc-single-post__author">Redaktion', $html );
			$this->assertStringContainsString( '<time datetime="2026-12-23T10:00:00+00:00">', $html );
		}

		public function test_meta_line_leaves_out_an_empty_author(): void {
			$this->select( 'factchecker' );
			$GLOBALS['anh_nd_the_author'] = '';

			$html = BlocksyPost::output( null );

			$this->assertIsString( $html );
			$this->assertStringNotContainsString( 'fc-single-post__author', $html );
		}

		public function test_header_puts_the_image_left_and_title_and_excerpt_right(): void {
			$this->select( 'factchecker' );
			$GLOBALS['anh_nd_test_thumbnail'] = true;
			$GLOBALS['anh_nd_test_excerpt']   = 'Kurzfassung';

			$html = BlocksyPost::output( null );

			$this->assertIsString( $html );
			$this->assertLessThan( strpos( $html, 'fc-single-post__text' ), strpos( $html, 'fc-single-post__media' ), 'the image comes first' );
			$this->assertStringContainsString( '<div class="fc-single-post__text">', $html );
			$this->assertStringContainsString( '<p class="fc-single-post__excerpt">Kurzfassung</p>', $html );
			$this->assertGreaterThan( strpos( $html, '</header>' ), strpos( $html, 'fc-single-post__content' ), 'the content stays below the header' );
		}

		public function test_featured_image_is_shown_when_the_post_has_one(): void {
			$this->select( 'factchecker' );
			$GLOBALS['anh_nd_test_thumbnail'] = true;

			$html = BlocksyPost::output( null );

			$this->assertStringContainsString( '<figure class="fc-single-post__media">', $html );
			$this->assertStringContainsString( '<img src="https://example.test/bild.jpg"', $html );
		}

		public function test_layout_leaves_other_singular_views_alone(): void {
			$this->select( 'factchecker' );
			$GLOBALS['anh_nd_singular_type'] = 'page';

			$this->assertNull( BlocksyPost::output( null ) );
		}

		public function test_output_of_another_filter_wins(): void {
			$this->select( 'factchecker' );

			$this->assertSame( '<p>content block</p>', BlocksyPost::output( '<p>content block</p>' ) );
		}

		public function test_empty_post_falls_back_to_the_theme(): void {
			$this->select( 'factchecker' );
			$GLOBALS['anh_nd_test_title']  = '';
			$GLOBALS['anh_nd_the_content'] = '';

			$this->assertNull( BlocksyPost::output( null ) );
		}

		public function test_sanitizer_keeps_known_values(): void {
			$this->assertSame( 'factchecker', BlocksyPost::sanitize_layout( 'factchecker' ) );
			$this->assertSame( 'theme', BlocksyPost::sanitize_layout( 'theme' ) );
			$this->assertSame( 'theme', BlocksyPost::sanitize_layout( 'blocksy' ) );
			$this->assertSame( 'theme', BlocksyPost::sanitize_layout( null ) );
		}

		public function test_customizer_adds_panel_section_setting_and_tile_control(): void {
			$manager = new \WP_Customize_Manager();
			BlocksyPost::customize( $manager );

			$this->assertArrayHasKey( BlocksyPost::PANEL, $manager->panels );
			$this->assertSame( 2, $manager->panels[ BlocksyPost::PANEL ]['priority'], 'same group as Blog Posts' );
			$this->assertArrayHasKey( BlocksyPost::SECTION, $manager->sections );
			$this->assertSame( BlocksyPost::PANEL, $manager->sections[ BlocksyPost::SECTION ]['panel'] );

			$this->assertSame( 'theme', $manager->settings[ BlocksyPost::LAYOUT ]['default'] );
			$this->assertSame( array( BlocksyPost::class, 'sanitize_layout' ), $manager->settings[ BlocksyPost::LAYOUT ]['sanitize_callback'] );
			$this->assertInstanceOf( TileRadio::class, $manager->controls[ BlocksyPost::LAYOUT ] );
		}

		public function test_choices_are_blocksy_and_anh_nd_with_preview_files(): void {
			$choices = BlocksyPost::choices();

			$this->assertSame( array( 'theme', 'factchecker' ), array_keys( $choices ) );
			$this->assertSame( 'Blocksy Post', $choices['theme']['title'] );
			$this->assertSame( 'Autonewshost Post', $choices['factchecker']['title'] );
			$this->assertStringEndsWith( 'assets/newsdesk/single-post-blocksy.svg', $choices['theme']['src'] );
			$this->assertStringEndsWith( 'assets/newsdesk/single-post-autonewshost.svg', $choices['factchecker']['src'] );
			$this->assertFileExists( self::plugin_dir() . '/assets/newsdesk/single-post-blocksy.svg' );
			$this->assertFileExists( self::plugin_dir() . '/assets/newsdesk/single-post-autonewshost.svg' );
		}

		public function test_tile_control_renders_the_selected_choice(): void {
			$manager = new \WP_Customize_Manager();
			$control = new TileRadio(
				$manager,
				BlocksyPost::LAYOUT,
				array(
					'label'   => 'Single Post',
					'value'   => 'factchecker',
					'choices' => BlocksyPost::choices(),
				)
			);

			ob_start();
			$control->render_content();
			$html = (string) ob_get_clean();

			$this->assertSame( 2, substr_count( $html, 'class="fc-tile"' ) );
			$this->assertMatchesRegularExpression( '/value="factchecker"[^>]*checked="checked"/', $html );
			$this->assertSame( 1, substr_count( $html, 'checked="checked"' ) );
			$this->assertStringContainsString( 'single-post-autonewshost.svg', $html );
		}

		public function test_tiles_share_the_control_name_so_the_customizer_links_them(): void {
			$manager = new \WP_Customize_Manager();
			$control = new TileRadio(
				$manager,
				BlocksyPost::LAYOUT,
				array(
					'label'   => 'Single Post',
					'value'   => 'theme',
					'choices' => BlocksyPost::choices(),
				)
			);

			ob_start();
			$control->render_content();
			$html = (string) ob_get_clean();

			$this->assertSame( 2, substr_count( $html, 'name="' . BlocksyPost::LAYOUT . '"' ) );
			$this->assertMatchesRegularExpression( '/<input[^>]*name="anh_nd_post_layout"[^>]*value="theme"/', $html );
			$this->assertMatchesRegularExpression( '/<input[^>]*name="anh_nd_post_layout"[^>]*value="factchecker"/', $html );
		}

		public function test_stylesheet_for_the_tiles_is_enqueued(): void {
			BlocksyPost::styles();

			$this->assertContains( BlocksyPost::STYLE, $GLOBALS['anh_nd_home_feed_styles'] );
			$this->assertFileExists( self::plugin_dir() . '/assets/newsdesk/customizer.css' );
		}

		public function test_hooks_are_checked_and_documented(): void {
			$source = (string) file_get_contents( self::plugin_dir() . '/src/Newsdesk/Frontend/BlocksyPost.php' );
			$this->assertStringContainsString( BlocksyPost::FILTER, $source );
			$this->assertStringContainsString( BlocksyPost::CONTENT_FILTER, $source );

			$doc = (string) file_get_contents( dirname( __DIR__, 5 ) . '/docs/newsdesk/blocksy-einzelseite.md' );
			$this->assertStringContainsString( BlocksyPost::FILTER, $doc );
			$this->assertStringContainsString( BlocksyPost::CONTENT_FILTER, $doc );
			$this->assertStringContainsString( '2.1.66', $doc );
			$this->assertStringContainsString( '2.1.47', $doc );
			$this->assertStringContainsString( "is_singular( 'post' )", $doc );
		}
	}
}
