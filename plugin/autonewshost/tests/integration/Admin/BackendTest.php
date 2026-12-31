<?php
/**
 * The one page of the plugin in wp-admin, and the addresses it had before.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\Menu;
use Autonewshost\Admin\OldAddresses;
use Autonewshost\Newsdesk\Admin\AiFigures;
use Autonewshost\Newsdesk\Admin\SettingsPage;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Sources\SourcePostType;
use Autonewshost\Redaktion\Address;
use Autonewshost\Roles\Installer;

/**
 * One menu entry, four tabs, no lost setting and no dead link.
 */
class BackendTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Schema::install();
		Autonewshost\Data\Installer::maybe_upgrade();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		SourcePostType::register();
		$this->login( 'administrator' );
	}

	public function tear_down(): void {
		$_GET = array();
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function login( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * Two connections old addresses may name.
	 */
	private function connect(): void {
		foreach ( array(
			'anthropic-1' => 'anthropic',
			'apify-1'     => 'apify',
		) as $id => $driver ) {
			Connections::save( Connection::from_array( compact( 'id', 'driver' ) + array( 'label' => $id ) ) );
		}
	}

	private static function open( string $tab, string $section, array $args = array() ): string {
		set_current_screen( 'toplevel_page_' . Backend::SLUG );
		$_GET = array(
			'page'    => Backend::SLUG,
			'tab'     => $tab,
			'section' => $section,
		) + $args;
		ob_start();
		Backend::render();
		return (string) ob_get_clean();
	}

	public function test_messages_of_failed_tools_are_listed_and_masked(): void {
		global $wpdb;
		$this->connect();
		$ids = array();
		foreach ( array(
			'Whole'  => array( 'tools' => array( 'error' => 'anthropic-1: limit reached, key sk-ant-api03-ZZZZZZZZZZZZ' ) ),
			'Single' => array(
				'tools' => array(
					'error' => '',
					'calls' => array(
						array(
							'tool'    => 'fetch',
							'server'  => 'apify-1',
							'ok'      => false,
							'excerpt' => 'daily <b>limit</b>',
						),
						array(
							'tool'    => 'search',
							'ok'      => true,
							'excerpt' => 'worked',
						),
					),
				),
			),
			'Fine'   => array(
				'tools'       => array(
					'error' => '',
					'calls' => array(),
				),
				'second_pass' => array( 'error' => 'other error' ),
			),
		) as $headline => $details ) {
			$wpdb->insert( Schema::table( 'events' ), array( 'headline' => $headline ) );
			$ids[ $headline ] = (int) $wpdb->insert_id;
			$wpdb->insert(
				Schema::table( 'checks' ),
				array(
					'event_id'   => $ids[ $headline ],
					'started_at' => 'Whole' === $headline ? time() - 100 * DAY_IN_SECONDS : time(),
					'details'    => wp_json_encode( $details ),
				)
			);
		}
		$html = self::open( Backend::CONNECTIONS, 'runs' );
		$this->assertStringContainsString( '<strong>fetch · apify-1:</strong> daily &lt;b&gt;limit&lt;/b&gt;', $html );
		$this->assertStringContainsString( esc_url( Address::url( 'meldungen/' . $ids['Single'] ) ), $html );
		foreach ( array( 'worked', 'other error', '>Fine<', '>Whole<' ) as $other ) {
			$this->assertStringNotContainsString( $other, $html );
		}

		// The link of a story shows its errors whatever their age.
		wp_parse_str( (string) wp_parse_url( AiFigures::tools_url( $ids['Whole'] ), PHP_URL_QUERY ), $query );
		$html = self::open( $query['tab'], $query['section'], array( 'event' => $query['event'] ) );
		$this->assertStringContainsString( 'anthropic-1: limit reached', $html );
		$this->assertStringNotContainsString( 'ZZZZ', $html );
		$this->assertStringNotContainsString( '>Single<', $html );
	}

	public function test_there_is_one_menu_entry(): void {
		global $menu, $submenu;
		$menu    = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- built anew for this test.
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- built anew for this test.
		remove_all_actions( 'admin_menu' );
		Menu::register();
		do_action( 'admin_menu' );
		$this->assertSame( array( Backend::SLUG ), array_column( $menu, 2 ) );
		$this->assertSame( array(), $submenu );
		foreach ( array( SourcePostType::NAME, 'anh_newsroom', 'anh_staff', 'anh_show', 'anh_schedule', Autonewshost\Episode\PostType::NAME ) as $type ) {
			$this->assertFalse( (bool) ( get_post_type_object( $type )->show_in_menu ?? false ), $type );
		}
	}

	public function test_every_section_opens_and_links_to_no_old_page(): void {
		$this->assertSame( array( Backend::CONNECTIONS, Backend::RUN, Backend::WEBSITE, Backend::MAINTENANCE ), array_keys( Backend::allowed() ) );
		foreach ( Backend::allowed() as $tab => $sections ) {
			foreach ( $sections as $section => $entry ) {
				$html = self::open( $tab, $section );
				$name = $tab . '/' . $section;
				$this->assertSame( array( $tab, $section ), Backend::current(), $name );
				$this->assertStringContainsString( '<h2', $html, $name );
				$this->assertStringContainsString( esc_html( $entry['title'] ), $html, $name );
				$this->assertSame( 1, substr_count( $html, 'nav-tab-active' ), $name );
				preg_match_all( '/[?&;]page=([a-z0-9_-]+)/', $html, $pages );
				$this->assertSame( array( Backend::SLUG ), array_values( array_unique( $pages[1] ) ), $name );
				$this->assertSame( substr_count( $html, '<form' ), substr_count( $html, '</form>' ), $name );
			}
		}
	}

	public function test_unknown_tabs_and_sections_open_the_first_one(): void {
		$first = array( Backend::CONNECTIONS, 'overview' );
		foreach ( array( array( '', '' ), array( 'gone', 'x' ), array( Backend::CONNECTIONS, 'feeds' ) ) as list( $tab, $section ) ) {
			self::open( $tab, $section );
			$this->assertSame( $first, Backend::current() );
		}
	}

	public function test_roles_see_only_their_sections(): void {
		$sections = static fn(): array => array_map( 'array_keys', Backend::allowed() );

		$this->login( 'anh_operator' );
		$operator = $sections();
		$this->assertSame( array( 'avatar-service', 'sandbox-anthropic', 'sandbox-openai' ), $operator[ Backend::CONNECTIONS ] );
		$this->assertSame( array( 'data' ), $operator[ Backend::MAINTENANCE ] );
		$this->assertStringNotContainsString( 'fc-conn', self::open( Backend::CONNECTIONS, 'ai' ) );
		$this->assertTrue( current_user_can( Backend::capability() ) );

		foreach ( array( 'anh_observer', 'editor', 'subscriber' ) as $role ) {
			$this->login( $role );
			$this->assertSame( array(), $sections(), $role );
			$this->assertSame( 'manage_options', Backend::capability(), $role );
			$this->assertSame( '', self::open( Backend::MAINTENANCE, 'data' ), $role );
		}
	}

	/**
	 * A setting without a field would be emptied by every save.
	 */
	public function test_every_setting_has_a_field_in_the_form_that_saves_it(): void {
		SettingsPage::settings();
		$checked = 0;
		$missing = array();
		foreach ( array( Backend::RUN, Backend::WEBSITE ) as $tab ) {
			$html = self::open( $tab, (string) array_key_first( SettingsPage::tabs( $tab ) ) );
			$this->assertStringContainsString( "value='" . 'anh_nd_settings_' . $tab . "'", $html );
			foreach ( get_registered_settings() as $name => $setting ) {
				if ( 'anh_nd_settings_' . $tab === $setting['group'] ) {
					++$checked;
					if ( ! preg_match( '/name=["\']' . preg_quote( $name, '/' ) . '["\'\[]/', $html ) ) {
						$missing[] = $tab . ' ' . $name;
					}
				}
			}
		}
		$this->assertSame( array(), $missing );
		$this->assertGreaterThan( 50, $checked );
	}

	/**
	 * Saving the page must not touch an option that the server fixes: the form sends no value for it.
	 */
	public function test_a_switch_fixed_by_the_server_is_not_saved(): void {
		$option = 'anh_nd_trigger_on_visit';
		add_filter( 'pre_option_' . $option, '__return_zero' );
		unregister_setting( 'anh_nd_settings_' . Backend::RUN, $option );
		SettingsPage::settings();
		$this->assertArrayNotHasKey( $option, get_registered_settings() );

		remove_filter( 'pre_option_' . $option, '__return_zero' );
		SettingsPage::settings();
		$this->assertArrayHasKey( $option, get_registered_settings() );
	}

	/**
	 * Old addresses and where they lead.
	 *
	 * @return array<string,array{0:string,1:string,2:string}>
	 */
	public static function addresses(): array {
		$back  = static fn( string $tab, string $section ): string => 'tab=' . $tab . '&section=' . $section;
		$cases = array(
			'page=anh-nd-events'                   => '#/meldungen',
			'page=anh-nd-stats'                    => '#/auswertung/quellen',
			'page=anh-nd-stats&source=7'           => '#/auswertung/quellen/7',
			'page=anh-nd-stats&tab=cost'           => $back( 'connections', 'models' ),
			'page=anh-nd-stats&tab=runs'           => $back( 'connections', 'runs' ),
			'page=anh-nd-stats&tab=quality'        => $back( 'connections', 'quality' ),
			'page=anh-nd-stats&tab=source_quality' => '#/auswertung/zuverlaessigkeit',
			'page=anh-nd-stats&tab=breaking'       => '#/auswertung/eilmeldungen',
			'page=anh-nd-stats&tab=weak'           => '#/auswertung/bestaetigung',
			'page=anh-nd-stats&tab=coverage'       => '#/auswertung/abdeckung',
			'page=anh-nd-stats&tab=distribution'   => '#/auswertung/verteilung',
			'page=anh-nd-stats&tab=ratings'        => '#/auswertung/bewertungen',
			'page=anh-nd-stats&tab=pictures'       => '#/auswertung/bilder',
			'page=anh-nd-connections'              => 'tab=connections',
			'page=anh-nd-connections&section=ai'   => $back( 'connections', 'ai' ),
			'page=anh-nd-ai&tab=anthropic-1'       => 'connection=anthropic-1',
			'page=anh-nd-connections&section=connectors&tab=apify-1' => 'section=connectors&connection=apify-1',
			'page=anh-nd-costs'                    => $back( 'connections', 'costs' ),
			'page=anh-nd-settings'                 => 'tab=run',
			'page=anh-nd-settings&tab=run'         => $back( 'run', 'run' ),
			'page=anh-nd-settings&tab=runs'        => $back( 'run', 'runs' ),
			'page=anh-nd-settings&tab=check'       => $back( 'run', 'check' ),
			'page=anh-nd-settings&tab=posts'       => $back( 'website', 'posts' ),
			'page=anh-nd-settings&tab=sections'    => $back( 'website', 'sections' ),
			'page=anh-nd-settings&tab=rights'      => $back( 'website', 'rights' ),
			'page=anh-nd-settings&tab=images'      => $back( 'website', 'images' ),
			'page=anh-nd-settings&tab=focus'       => $back( 'website', 'focus' ),
			'page=anh-nd-settings&tab=filters'     => $back( 'website', 'filters' ),
			'page=anh-nd-settings&tab=breaking'    => $back( 'website', 'breaking' ),
			'page=anh-nd-settings&tab=repair'      => $back( 'maintenance', 'repair' ),
			'page=anh-nd-how'                      => $back( 'website', 'how' ),
			'page=anh-nd-reset'                    => $back( 'maintenance', 'reset' ),
			'page=anh-nd-import'                   => '#/redaktion/quellen',
			'page=anh-nd-preview'                  => '#/redaktion/quellen',
			'page=anh-costs'                       => '#/auswertung',
			'page=anh-stats'                       => '#/auswertung',
			'page=anh-episodes'                    => '#/sendungen',
			'page=anh-episodes&episode=5'          => '#/sendungen/folgen/5',
			'page=anh-newsrooms'                   => '#/redaktion/profil',
			'page=anh-staff'                       => '#/redaktion/team',
			'page=anh-shows'                       => '#/sendungen',
			'page=anh-shows&show=5'                => '#/sendungen/5',
			'page=anh-shows&show=new'              => '#/sendungen',
			'page=anh-studios'                     => '#/sendungen',
			'page=anh-reels'                       => '#/sendungen',
			'page=autonewshost-schedule'           => $back( 'run', 'trigger' ),
			'page=autonewshost-maintenance'        => $back( 'maintenance', 'data' ),
			'page=autonewshost-migration'          => $back( 'maintenance', 'migration' ),
			'page=autonewshost-social'             => $back( 'website', 'social' ),
			'page=autonewshost-telegram'           => $back( 'website', 'telegram' ),
			'page=autonewshost-avatars'            => $back( 'connections', 'avatar-service' ),
			'page=autonewshost-feeds'              => $back( 'website', 'feeds' ),
		);
		$all   = array();
		foreach ( $cases as $query => $target ) {
			$all[ $query ] = array( 'admin.php', $query, $target );
		}
		return $all + array(
			'sources'      => array( 'edit.php', 'post_type=anh_source', '#/redaktion/quellen' ),
			'new source'   => array( 'post-new.php', 'post_type=anh_source', '#/redaktion/quellen/neu' ),
			'focus topics' => array( 'edit-tags.php', 'taxonomy=anh_focus', '#/meldungen/schwerpunkte' ),
			'focus topic'  => array( 'term.php', 'taxonomy=anh_focus&tag_ID=9', '#/meldungen/schwerpunkte/9' ),
		);
	}

	/**
	 * Every old address has a new one.
	 *
	 * @dataProvider addresses
	 *
	 * @param string $file   File in wp-admin.
	 * @param string $query  Query.
	 * @param string $target End of the new address.
	 */
	#[PHPUnit\Framework\Attributes\DataProvider( 'addresses' )]
	public function test_an_old_address_leads_to_its_new_place( string $file, string $query, string $target ): void {
		$this->connect();
		parse_str( $query, $args );
		$url = OldAddresses::target( $file, $args );
		$this->assertSame( $target, substr( strtok( str_starts_with( $target, '#' ) ? $url : (string) strtok( $url, '#' ), "\n" ), -strlen( $target ) ), $url );
		$this->assertStringStartsWith( str_starts_with( $target, '#' ) ? Address::url() : admin_url( 'admin.php?page=' . Backend::SLUG . '&' ), $url );
		if ( ! str_starts_with( $target, '#' ) ) {
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $new );
			$_GET = $new;
			if ( isset( $new['section'] ) ) {
				$this->assertSame( array( $new['tab'], $new['section'] ), Backend::current() );
			}
		}
	}

	public function test_a_source_opens_in_the_workspace_and_other_screens_stay(): void {
		$source = self::factory()->post->create( array( 'post_type' => SourcePostType::NAME ) );
		$post   = self::factory()->post->create();
		$edit   = static fn( int $id ): array => array(
			'post'   => (string) $id,
			'action' => 'edit',
		);
		$this->assertSame( Address::url( 'redaktion/quellen/' . $source ), OldAddresses::target( 'post.php', $edit( $source ) ) );
		foreach ( array(
			array( 'post.php', $edit( $post ) ),
			array( 'post.php', array( 'action' => 'trash' ) + $edit( $source ) ),
			array( 'edit.php', array() ),
			array( 'edit.php', array( 'anh_nd_approval' => '1' ) ),
			array( 'edit-tags.php', array( 'taxonomy' => 'anh_folder' ) ),
			array( 'edit-tags.php', array( 'taxonomy' => array( 'anh_focus' ) ) ),
			array( 'admin.php', array( 'page' => Backend::SLUG ) ),
			array( 'admin.php', array( 'page' => 'factchecker' ) ),
			array( 'admin.php', array( 'page' => array( 'anh-shows' ) ) ),
		) as list( $file, $query ) ) {
			$this->assertSame( '', OldAddresses::target( $file, $query ), $file . ' ' . wp_json_encode( $query ) );
		}
	}
}
