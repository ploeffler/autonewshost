<?php
/**
 * Style, colour scheme and layouts of the website.
 *
 * @package Autonewshost
 */

use Autonewshost\Design\Customizer;
use Autonewshost\Design\Layouts;
use Autonewshost\Design\Output;
use Autonewshost\Design\Palette;
use Autonewshost\Design\Settings;
use Autonewshost\Design\Workspace;
use Autonewshost\Design\WorkspaceLink;
use Autonewshost\Episode\Broadcasts;
use Autonewshost\Episode\PostType;
use Autonewshost\Newsdesk\Frontend\BlocksyPost;
use Autonewshost\Redaktion\Address;
use Autonewshost\Redaktion\Page;
use Autonewshost\Roles\Installer;
use Autonewshost\Style\Store;

/**
 * The theme of the tests is not Blocksy; blocksy() pretends it is.
 */
class DesignTest extends WP_Ajax_UnitTestCase {

	private const PALETTE = array(
		'color1' => array( 'color' => '#112233' ),
		'color4' => array( 'color' => '#192a3d' ),
		'color9' => array(
			'color' => 'rgba(0, 0, 0, 0.5)',
			'title' => 'Marke',
		),
	);

	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
		wp_dequeue_style( Output::ASSET );
		wp_deregister_style( Output::ASSET );
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
	}

	public function tear_down(): void {
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		unset( $GLOBALS['wp_customize'] );
		parent::tear_down();
	}

	private function blocksy(): void {
		add_filter( 'template', static fn(): string => 'blocksy' );
	}

	/**
	 * The styles printed for the current choices.
	 */
	private function css(): string {
		Output::enqueue();
		return wp_style_is( Output::ASSET ) ? implode( '', (array) wp_styles()->get_data( Output::ASSET, 'after' ) ) : '';
	}

	/**
	 * A Customizer with all settings, and the one Blocksy registers for its palette.
	 *
	 * @param array<string,mixed> $values Changes.
	 */
	private function customizer( array $values = array() ): WP_Customize_Manager {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$manager                 = new WP_Customize_Manager();
		$GLOBALS['wp_customize'] = $manager;
		$manager->add_setting( Palette::SETTING, array( 'default' => array() ) );
		do_action( 'customize_register', $manager );
		foreach ( $values as $id => $value ) {
			$manager->set_post_value( $id, $value );
			$manager->get_setting( $id )->save();
		}
		return $manager;
	}

	public function test_nothing_is_printed_until_somebody_chooses(): void {
		$this->assertTrue( (bool) has_action( 'wp_enqueue_scripts', array( Output::class, 'enqueue' ) ) );
		foreach ( array( 'other', 'blocksy' ) as $theme ) {
			if ( 'blocksy' === $theme ) {
				$this->blocksy();
			}
			$this->assertSame( '', $this->css() );
			$this->assertSame( array( 'home' ), Output::body_class( array( 'home' ) ) );
			$this->assertSame( array(), Output::variables() );
		}
		$this->assertFalse( get_option( Settings::OPTION ) );
	}

	public function test_scheme_and_style_can_be_chosen_apart(): void {
		Settings::apply( array( 'scheme' => 'red' ) );
		$this->assertMatchesRegularExpression( '/^:root\{(--anh-[a-z-]+:#[0-9a-f]{6};){11}\}$/D', $this->css() );
		$this->assertSame( array( Output::COLORS ), Output::body_class( array() ) );

		Settings::apply( array( 'style' => 'autonewshost' ) );
		$this->assertArrayHasKey( '--anh-radius', Output::variables() );
		$this->assertSame( array( Output::COLORS, Output::STYLE ), Output::body_class( array() ) );
	}

	public function test_wrong_values_in_the_database_reach_no_page(): void {
		update_option(
			Settings::OPTION,
			array(
				'style'  => 'autonewshost',
				'scheme' => 'custom',
				'base'   => '#000}</style><script>',
				'accent' => 'url(//x)',
			)
		);
		$css = $this->css();
		$this->assertStringContainsString( '--anh-base:#0b1b2c;', $css );
		$this->assertStringNotContainsString( '<', $css );
		$this->assertStringNotContainsString( 'url', $css );
	}

	public function test_apply_returns_the_former_choices(): void {
		$first = Settings::apply( array( 'scheme' => 'green' ) );
		$this->assertSame( Settings::DEFAULTS, $first );
		$green = Settings::get();
		$this->assertSame(
			$green,
			Settings::apply(
				array(
					'style'  => 'autonewshost',
					'scheme' => 'autonewshost',
				)
			)
		);
		Settings::apply( $green );
		$this->assertSame( $green, Settings::get() );
		Settings::apply( $first );
		$this->assertSame( array(), Output::variables() );
	}

	public function test_scheme_from_blocksy_reads_its_palette(): void {
		set_theme_mod( Palette::SETTING, self::PALETTE );
		Settings::apply( array( 'style' => 'autonewshost' ) );
		// Another theme: fixed colours.
		$this->assertSame( '#1fd0ea', Output::variables()['--anh-accent'] );

		$this->blocksy();
		$this->assertSame( '#112233', Output::variables()['--anh-accent'] );
		$this->assertNotContains( 'is-dark-theme', Output::body_class( array() ) );

		// A dark palette.
		set_theme_mod(
			Palette::SETTING,
			array(
				'color4' => array( 'color' => '#ffffff' ),
				'color8' => array( 'color' => '#1b242c' ),
			)
		);
		$this->assertSame( '#ffffff', Output::variables()['--anh-text'] );
		$this->assertContains( 'is-dark-theme', Output::body_class( array() ) );
	}

	public function test_colours_of_the_station_need_a_station_style(): void {
		$choices = fn(): array => $this->customizer()->get_control( Customizer::id( 'scheme' ) )->choices;
		$this->assertArrayNotHasKey( 'station', $choices() );
		Settings::apply( array( 'scheme' => 'station' ) );
		$this->assertSame( '#1fd0ea', Output::variables()['--anh-accent'] );

		$this->assertIsInt( Store::publish( array( 'colors' => array( '#eeeeee', '#cc2244', '#101820' ) ) ) );
		$this->assertArrayHasKey( 'station', $choices() );
		$this->assertSame( '#101820', Output::variables()['--anh-base'] );
		$this->assertSame( '#cc2244', Output::variables()['--anh-accent'] );
	}

	/**
	 * The page of the workspace for a user, 0 for visitors.
	 */
	private function workspace( int $user = 0 ): string {
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		wp_set_current_user( $user );
		ob_start();
		Page::render( wp_get_current_user() );
		return (string) ob_get_clean();
	}

	public function test_workspace_follows_only_when_chosen(): void {
		$chief      = self::factory()->user->create( array( 'role' => 'anh_editor_in_chief' ) );
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		Settings::apply(
			array(
				'style'  => 'autonewshost',
				'scheme' => 'red',
				'font'   => 'blocksy',
			)
		);
		foreach ( array( 0, $subscriber, $chief ) as $user ) {
			$html = $this->workspace( $user );
			$this->assertStringContainsString( '<body class="anh-r">', $html );
			$this->assertStringNotContainsString( '.anh-r{', $html );
		}
		$this->assertStringContainsString( '"website":false', $html );

		Settings::apply( array( 'newsroom' => true ) );
		foreach ( array( 0, $subscriber, $chief ) as $user ) {
			$html = $this->workspace( $user );
			$this->assertStringContainsString( '<body class="anh-r is-website-style">', $html );
			$this->assertStringContainsString( '--base:#3a0d12;', $html );
			// After the stylesheet with the usual values.
			$this->assertGreaterThan( strpos( $html, 'redaktion.css' ), strpos( $html, '.anh-r{--' ) );
		}
		$this->assertStringContainsString( '"website":true', $html );
	}

	public function test_workspace_without_blocksy_has_its_own_scheme(): void {
		Settings::apply( array( 'newsroom' => true ) );
		$this->assertSame( array(), Workspace::variables() );

		$this->blocksy();
		set_theme_mod( Palette::SETTING, self::PALETTE );
		$this->assertSame( '#192a3d', Workspace::variables()['--base'] );

		// Wrong values in the database.
		update_option(
			Settings::OPTION,
			array(
				'newsroom' => 1,
				'scheme'   => 'custom',
				'base'     => '#000}</style><script>',
				'accent'   => 'url(//x)',
				'font'     => '}</style>',
			)
		);
		$css = Workspace::css();
		$this->assertStringContainsString( '--base:#0b1b2c;', $css );
		$this->assertDoesNotMatchRegularExpression( '/[<}].|url|--font/', $css );
	}

	public function test_font_of_the_website_loads_nothing_from_other_servers(): void {
		Settings::apply(
			array(
				'newsroom' => true,
				'font'     => 'blocksy',
			)
		);
		$face  = static fn( string $src ): array => array(
			'fontFamily' => 'Hausschrift',
			'fontWeight' => '400',
			'fontStyle'  => 'normal',
			'src'        => array( $src ),
		);
		$theme = array(
			'version'  => 2,
			'settings' => array(
				'typography' => array(
					'fontFamilies' => array(
						array(
							'slug'       => 'haus',
							'name'       => 'Hausschrift',
							'fontFamily' => 'Hausschrift, serif',
							'fontFace'   => array( $face( home_url( '/haus.woff2' ) ), $face( 'https://fonts.fremd.test/haus.woff2' ) ),
						),
						array(
							'slug'       => 'other',
							'name'       => 'Andere',
							'fontFamily' => 'Andere',
							'fontFace'   => array( array( 'fontFamily' => 'Andere' ) + $face( home_url( '/andere.woff2' ) ) ),
						),
					),
				),
			),
			'styles'   => array( 'typography' => array( 'fontFamily' => 'var(--wp--preset--font-family--haus)' ) ),
		);
		add_filter( 'wp_theme_json_data_theme', static fn( $data ) => $data->update_with( $theme ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_cache_flush();
		$html = $this->workspace();
		remove_all_filters( 'wp_theme_json_data_theme' );
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_cache_flush();
		$this->assertStringContainsString( '--font:"Hausschrift", serif, system-ui', $html );
		$this->assertStringContainsString( '/haus.woff2', $html );
		$this->assertStringNotContainsString( 'andere.woff2', $html );
		$this->assertStringNotContainsString( 'fonts.fremd.test', $html );

		$this->blocksy();
		foreach ( array(
			'Source Sans 3'    => '"Source Sans 3", system-ui',
			'System Default'   => '',
			'ct_font_x'        => '',
			'x;}</style><b>'   => '',
			'url(//fremd.test' => '',
		) as $family => $wanted ) {
			set_theme_mod( 'rootTypography', array( 'family' => $family ) );
			$this->assertSame( $wanted, substr( Workspace::variables()['--font'] ?? '', 0, 26 ), $family );
			$this->assertStringNotContainsString( 'fremd.test', $this->workspace() );
		}
	}

	public function test_website_links_to_the_workspace_only_with_access(): void {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		// The test case for AJAX pretends to be in wp-admin.
		set_current_screen( 'front' );
		$links = static function ( string $role ): array {
			wp_set_current_user( $role ? self::factory()->user->create( array( 'role' => $role ) ) : 0 );
			$bar = new WP_Admin_Bar();
			WorkspaceLink::admin_bar( $bar );
			ob_start();
			WorkspaceLink::footer();
			return array( (bool) $bar->get_node( 'anh-newsroom' ), str_contains( (string) ob_get_clean(), esc_url( Address::url() ) ) );
		};
		add_filter( 'show_admin_bar', '__return_false', 99 );
		$this->assertSame( array( false, false ), $links( '' ) );
		$this->assertSame( array( false, false ), $links( 'subscriber' ) );
		$this->assertSame( array( true, true ), $links( 'anh_editor' ) );
		remove_filter( 'show_admin_bar', '__return_false', 99 );
		add_filter( 'show_admin_bar', '__return_true', 99 );
		$this->assertSame( array( true, false ), $links( 'administrator' ) );
	}

	public function test_customizer_stores_valid_choices(): void {
		$this->customizer(
			array(
				Customizer::id( 'scheme' ) => 'pink',
				Customizer::id( 'style' )  => 'autonewshost',
				Customizer::id( 'base' )   => '#ABCDEF',
			)
		);
		$settings = Settings::get();
		$this->assertSame( array( 'autonewshost', 'blocksy', '#abcdef' ), array( $settings['style'], $settings['scheme'], $settings['base'] ) );
	}

	public function test_customizer_offers_the_layouts_and_hides_what_has_no_effect(): void {
		$manager = $this->customizer();
		$this->assertSame( 'anh_shows', $manager->get_control( Customizer::id( 'episode' ) )->section );
		$this->assertNotNull( $manager->get_section( 'anh_shows' ) );
		$this->assertNotNull( $manager->get_setting( Customizer::id( 'newsroom' ) ) );
		$this->assertSame( 'checkbox', $manager->get_control( Customizer::id( 'newsroom' ) )->type );
		$font = $manager->get_control( Customizer::id( 'font' ) );
		$this->assertFalse( $font->active() );
		Settings::apply( array( 'newsroom' => true ) );
		$this->assertTrue( $font->active() );
		foreach ( array( 'style', 'episode', 'shows' ) as $key ) {
			foreach ( $manager->get_control( Customizer::id( $key ) )->choices as $choice ) {
				$this->assertFileExists( ANH_DIR . 'assets/newsdesk/' . basename( $choice['src'] ) );
			}
		}
		// The palette belongs to Blocksy.
		$this->assertNull( $manager->get_control( Customizer::backup_id() ) );
		$this->blocksy();
		$this->assertNotNull( $this->customizer()->get_control( Customizer::backup_id() ) );
	}

	public function test_palette_of_blocksy_comes_back_exactly(): void {
		$this->blocksy();
		set_theme_mod( Palette::SETTING, self::PALETTE );
		$backup = Customizer::backup_id();
		$new    = array( 'color1' => array( 'color' => '#bb2732' ) ) + self::PALETTE;

		$this->customizer(
			array(
				$backup          => self::PALETTE,
				Palette::SETTING => $new,
			)
		);
		$this->assertSame( $new, get_theme_mod( Palette::SETTING ) );
		$stored = get_option( Palette::BACKUP )[ get_stylesheet() ];
		$this->assertSame( self::PALETTE, $stored );

		$this->customizer(
			array(
				Palette::SETTING => $stored,
				$backup          => '',
			)
		);
		$this->assertSame( self::PALETTE, get_theme_mod( Palette::SETTING ) );
		$this->assertSame( '', get_option( Palette::BACKUP )[ get_stylesheet() ] );
	}

	/**
	 * @param array<string,string> $input POST fields.
	 * @return array<string,mixed>
	 */
	private function ask( array $input ): array {
		remove_action( 'admin_init', 'wp_admin_headers' );
		$this->_last_response = '';
		$_POST                = $input;
		$_REQUEST             = $input;
		try {
			$this->_handleAjax( Customizer::ACTION );
		} catch ( WPAjaxDieContinueException $end ) {
			unset( $end );
		}
		return json_decode( $this->_last_response, true );
	}

	public function test_answer_for_the_customizer_needs_right_and_nonce(): void {
		$this->_setRole( 'administrator' );
		$input = array(
			'scheme' => 'custom',
			'base'   => '#ffcc00',
			'accent' => '#07647a',
		);
		$this->assertFalse( $this->ask( $input )['success'] );
		$answer = $this->ask( $input + array( 'nonce' => wp_create_nonce( Customizer::ACTION ) ) );
		$this->assertTrue( $answer['success'] );
		$this->assertSame( array( 'base' ), array_keys( $answer['data']['warnings'] ) );
		$this->assertSame( array( 'color1', 'color2', 'color3', 'color4', 'color5', 'color6', 'color7', 'color8' ), array_keys( $answer['data']['palette'] ) );
		$this->assertFalse( get_option( Settings::OPTION ) );

		$this->_setRole( 'editor' );
		$this->assertFalse( $this->ask( $input + array( 'nonce' => wp_create_nonce( Customizer::ACTION ) ) )['success'] );
	}

	public function test_layouts_replace_only_their_own_pages(): void {
		$page    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Alle <b>Sendungen</b>',
				'post_content' => '<!-- wp:' . Broadcasts::BLOCK . ' /-->',
			)
		);
		$short   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '[' . Broadcasts::SHORTCODE . ']',
			)
		);
		$other   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => 'Impressum',
			)
		);
		$locked  = self::factory()->post->create(
			array(
				'post_type'     => 'page',
				'post_password' => 'x',
				'post_content'  => '[' . Broadcasts::SHORTCODE . ']',
			)
		);
		$episode = self::factory()->post->create( array( 'post_type' => PostType::NAME ) );
		// Past the publication lock, which wants an approval.
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_status' => 'publish' ), array( 'ID' => $episode ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( $episode );
		$show = function ( int $id ): string {
			$this->go_to(
				PostType::NAME === get_post_type( $id ) ? add_query_arg(
					array(
						'post_type' => PostType::NAME,
						'p'         => $id,
					),
					home_url( '/' )
				) : add_query_arg(
					'page_id',
					$id,
					home_url( '/' )
				)
			);
			the_post();
			return (string) apply_filters( BlocksyPost::FILTER, '' );
		};
		$this->assertSame( '', $show( $page ) . $show( $episode ) );

		Settings::apply( array( 'shows' => 'autonewshost' ) );
		$html = $show( $page );
		$this->assertStringContainsString( 'class="anh-broadcasts"', $html );
		$this->assertStringContainsString( '<h1 class="anh-page-title">Alle Sendungen</h1>', $html );
		$this->assertStringContainsString( 'class="anh-broadcasts"', $show( $short ) );
		$this->assertStringNotContainsString( 'class="anh-broadcasts"', $show( $locked ) );
		$this->assertStringContainsString( 'post_password', $show( $locked ) );
		$this->assertSame( '', $show( $other ) );
		$this->assertSame( '', $show( $episode ) );

		Settings::apply(
			array(
				'episode' => 'autonewshost',
				'shows'   => 'blocksy',
			)
		);
		$this->assertStringContainsString( 'anh-page-episode', $show( $episode ) );
		$this->assertSame( '', $show( $page ) );
		$this->assertSame( 'before', Layouts::output( 'before' ) );
	}
}
