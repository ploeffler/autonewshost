<?php
/**
 * The one page of the plugin in the admin.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Maintenance;
use Autonewshost\Migration;
use Autonewshost\Newsdesk\Admin\AiFigures;
use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\Admin\HelpPage;
use Autonewshost\Newsdesk\Admin\ResetPage;
use Autonewshost\Newsdesk\Admin\SettingsPage;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Publish\Feed\AdminPage as Feeds;
use Autonewshost\Publish\Telegram;
use Autonewshost\Render\Avatar;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Schedule\Health;
use Autonewshost\Settings;
use Autonewshost\Social;
use Autonewshost\Style;
use Autonewshost\Webauftritt;

defined( 'ABSPATH' ) || exit;

/**
 * Four tabs with sections. This class is the only place that knows the address of a setting:
 * every link and redirect to the admin page comes from url(). Whoever runs newsrooms works in the
 * workspace instead (Redaktion\Address).
 */
final class Backend {

	public const SLUG = 'autonewshost';

	public const CONNECTIONS = 'connections';
	public const RUN         = 'run';
	public const WEBSITE     = 'website';
	public const MAINTENANCE = 'maintenance';

	/**
	 * Sections with wide tables of figures, stacked on phones.
	 */
	private const FIGURES = array( 'costs', 'models', 'runs', 'quality' );

	/**
	 * Titles of the tabs.
	 *
	 * @return array<string,string>
	 */
	public static function tabs(): array {
		return array(
			self::CONNECTIONS => __( 'Connections', 'autonewshost' ),
			self::RUN         => _x( 'Run', 'tab: collecting and checking news', 'autonewshost' ),
			self::WEBSITE     => __( 'Website', 'autonewshost' ),
			self::MAINTENANCE => __( 'Maintenance', 'autonewshost' ),
		);
	}

	/**
	 * Address of a tab or section.
	 *
	 * @param string                   $tab     Tab.
	 * @param string                   $section Section, empty for the first one.
	 * @param array<string,int|string> $args    Further query arguments.
	 * @param string                   $anchor  Id of an element on the page.
	 */
	public static function url( string $tab = '', string $section = '', array $args = array(), string $anchor = '' ): string {
		$query = array_filter(
			array(
				'page'    => self::SLUG,
				'tab'     => $tab,
				'section' => $section,
			)
		) + $args;
		return admin_url( 'admin.php?' . http_build_query( $query ) ) . ( '' === $anchor ? '' : '#' . $anchor );
	}

	/**
	 * All sections by tab. While the newsdesk rests, its sections are missing.
	 *
	 * @return array<string,array<string,array{title:string,capability:string,render:callable}>>
	 */
	public static function sections(): array {
		$newsdesk = Newsdesk::running();
		$admin    = 'manage_options';
		$settings = static fn( string $tab ): array => array_map(
			static fn( string $title ): array => self::section( $title, $admin, array( SettingsPage::class, 'render' ) ),
			$newsdesk ? SettingsPage::tabs( $tab ) : array()
		);

		$connections = array();
		if ( $newsdesk ) {
			foreach ( ConnectionsPage::sections() as $key => $title ) {
				$connections[ $key ] = self::section( $title, $admin, array( ConnectionsPage::class, 'render' ) );
			}
			$connections += array(
				'costs'   => self::section( __( 'Usage and costs', 'autonewshost' ), $admin, array( ConnectionsPage::class, 'render_costs' ) ),
				'models'  => self::section( __( 'Costs per model', 'autonewshost' ), $admin, array( AiFigures::class, 'render_costs' ) ),
				'runs'    => self::section( __( 'Run times and errors', 'autonewshost' ), $admin, array( AiFigures::class, 'render_runs' ) ),
				'quality' => self::section( __( 'AI check quality', 'autonewshost' ), $admin, array( AiFigures::class, 'render_quality' ) ),
			);
		}
		$connections['avatar-service']    = self::section( __( 'Avatar service: use and limit', 'autonewshost' ), Capabilities::MANAGE_SETTINGS, array( Avatar\Page::class, 'render' ) );
		$connections['sandbox-anthropic'] = self::section( __( 'Videos in the Anthropic sandbox (untried)', 'autonewshost' ), Capabilities::MANAGE_SETTINGS, array( \Autonewshost\Render\Sandbox\AnthropicPage::class, 'render' ) );
		$connections['sandbox-openai']    = self::section( __( 'Videos in the OpenAI sandbox (untried)', 'autonewshost' ), Capabilities::MANAGE_SETTINGS, array( \Autonewshost\Render\Sandbox\OpenAiPage::class, 'render' ) );

		$website = $settings( self::WEBSITE );
		if ( $newsdesk ) {
			$website['how'] = self::section( __( 'How it works', 'autonewshost' ), $admin, array( HelpPage::class, 'render' ) );
		}
		$website += array(
			'style'                     => self::section( __( 'Station style', 'autonewshost' ), $admin, array( Style\Page::class, 'render' ) ),
			Webauftritt\Module::SECTION => self::section( __( 'Take over from a website', 'autonewshost' ), $admin, array( Webauftritt\Page::class, 'render' ) ),
			'feeds'                     => self::section( __( 'Feeds and archive', 'autonewshost' ), Capabilities::MANAGE_DISTRIBUTION, array( Feeds::class, 'render' ) ),
			'telegram'                  => self::section( __( 'Telegram', 'autonewshost' ), Capabilities::MANAGE_SETTINGS, array( Telegram\Page::class, 'render' ) ),
			'social'                    => self::section( __( 'Social channels', 'autonewshost' ), Capabilities::MANAGE_DISTRIBUTION, array( Social\Core\Page::class, 'render' ) ),
		);

		$maintenance = array(
			'data' => self::section( __( 'Data and backup', 'autonewshost' ), Capabilities::MANAGE_SETTINGS, array( Maintenance\Page::class, 'render' ) ),
		);
		if ( $newsdesk ) {
			$maintenance['repair'] = self::section( __( 'Repair', 'autonewshost' ), $admin, array( SettingsPage::class, 'render_repair' ) );
		}
		$maintenance['migration'] = self::section( __( 'Migration', 'autonewshost' ), Migration\Module::CAPABILITY, array( Migration\Module::class, 'render' ) );
		if ( $newsdesk ) {
			$maintenance['reset'] = self::section( __( 'Test mode', 'autonewshost' ), $admin, array( ResetPage::class, 'render' ) );
		}
		$maintenance['uninstall'] = self::section( __( 'Uninstall', 'autonewshost' ), $admin, array( Settings\Page::class, 'render' ) );

		return array(
			self::CONNECTIONS => $connections,
			self::RUN         => $settings( self::RUN ) + array(
				'trigger' => self::section( __( 'Trigger for shows', 'autonewshost' ), Capabilities::MANAGE_SCHEDULE, array( Health::class, 'render' ) ),
			),
			self::WEBSITE     => $website,
			self::MAINTENANCE => $maintenance,
		);
	}

	/**
	 * One section.
	 *
	 * @param string   $title      Title.
	 * @param string   $capability Needed capability.
	 * @param callable $render     Prints the content without a heading.
	 * @return array{title:string,capability:string,render:callable}
	 */
	private static function section( string $title, string $capability, callable $render ): array {
		return array(
			'title'      => $title,
			'capability' => $capability,
			'render'     => $render,
		);
	}

	/**
	 * Tabs and sections the current user may open.
	 *
	 * @return array<string,array<string,array{title:string,capability:string,render:callable}>>
	 */
	public static function allowed(): array {
		return array_filter(
			array_map(
				static fn( array $sections ): array => array_filter( $sections, static fn( array $section ): bool => current_user_can( $section['capability'] ) ),
				self::sections()
			)
		);
	}

	/**
	 * Capability of the menu entry: one the user has, if any section is open to them.
	 */
	public static function capability(): string {
		foreach ( self::allowed() as $sections ) {
			return current( $sections )['capability'];
		}
		return 'manage_options';
	}

	/**
	 * Whether the current request shows this page.
	 */
	public static function requested(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only compares a page name.
		return is_admin() && isset( $_GET['page'] ) && self::SLUG === $_GET['page'];
	}

	/**
	 * Tab and section of the request: the first allowed ones by default, empty without access.
	 *
	 * @return array{0:string,1:string}
	 */
	public static function current(): array {
		$allowed = self::allowed();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only selects what is shown.
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		// phpcs:enable
		$tab = isset( $allowed[ $tab ] ) ? $tab : (string) array_key_first( $allowed );
		if ( ! isset( $allowed[ $tab ][ $section ] ) ) {
			$section = (string) array_key_first( $allowed[ $tab ] ?? array() );
		}
		return array( $tab, $section );
	}

	/**
	 * Prints the page.
	 */
	public static function render(): void {
		$allowed               = self::allowed();
		list( $tab, $section ) = self::current();
		if ( '' === $section ) {
			return;
		}
		// The settings of one tab are one form; its script switches between them without loading.
		$form = array( SettingsPage::class, 'render' ) === $allowed[ $tab ][ $section ]['render'] ? SettingsPage::tabs( $tab ) : array();

		echo '<div class="wrap anh-backend"><h1 class="screen-reader-text">AutoNewsHost</h1><hr class="wp-header-end">';
		echo '<nav class="nav-tab-wrapper" aria-label="AutoNewsHost">';
		foreach ( array_intersect_key( self::tabs(), $allowed ) as $key => $title ) {
			self::link( $key, '', $title, 'nav-tab', $key === $tab );
		}
		echo '</nav><nav class="fc-nav anh-sections" aria-label="' . esc_attr( self::tabs()[ $tab ] ) . '">';
		foreach ( $allowed[ $tab ] as $key => $entry ) {
			self::link( $tab, $key, $entry['title'], '', $key === $section, isset( $form[ $key ] ) );
		}
		echo '</nav>';
		if ( ! $form ) {
			echo '<h2 class="anh-section-title">' . esc_html( $allowed[ $tab ][ $section ]['title'] ) . '</h2>';
		}
		call_user_func( $allowed[ $tab ][ $section ]['render'] );
		echo '</div>';
	}

	/**
	 * One link of the navigation.
	 *
	 * @param string $tab     Tab.
	 * @param string $section Section, empty for a link to the tab.
	 * @param string $title   Title.
	 * @param string $css     Class.
	 * @param bool   $current Whether this is what the page shows.
	 * @param bool   $panel   Whether the script of the settings switches to it.
	 */
	private static function link( string $tab, string $section, string $title, string $css, bool $current, bool $panel = false ): void {
		printf(
			'<a class="%1$s" href="%2$s"%3$s%4$s>%5$s</a>',
			esc_attr( trim( $css . ( $current ? ( 'nav-tab' === $css ? ' nav-tab-active' : ' current' ) : '' ) ) ),
			esc_url( self::url( $tab, $section ) ),
			$current ? ' aria-current="page"' : '',
			$panel ? ' data-tab="' . esc_attr( $section ) . '"' : '',
			esc_html( $title )
		);
	}

	/**
	 * Styles and scripts of the section that is shown.
	 */
	public static function assets(): void {
		if ( ! self::requested() ) {
			return;
		}
		wp_enqueue_style( 'anh-nd-admin', plugins_url( 'assets/newsdesk/admin.css', ANH_FILE ), array(), ANH_VERSION );
		list( $tab, $section ) = self::current();
		if ( self::WEBSITE === $tab && 'style' === $section ) {
			Style\Page::assets();
		} elseif ( self::WEBSITE === $tab && Webauftritt\Module::SECTION === $section ) {
			Webauftritt\Page::assets();
		} elseif ( self::WEBSITE === $tab && 'telegram' === $section ) {
			Telegram\Page::assets();
		}
		if ( ! Newsdesk::running() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( self::CONNECTIONS === $tab ) {
			ConnectionsPage::enqueue();
			if ( in_array( $section, self::FIGURES, true ) ) {
				wp_enqueue_script( 'anh-nd-admin-tables', plugins_url( 'assets/newsdesk/admin-tables.js', ANH_FILE ), array(), ANH_VERSION, true );
			}
		} elseif ( self::MAINTENANCE === $tab && 'reset' === $section ) {
			ResetPage::assets();
		} elseif ( 'repair' === $section || isset( SettingsPage::tabs( $tab )[ $section ] ) ) {
			SettingsPage::assets();
		}
	}

	/**
	 * Filter `admin_body_class`: the styles apply to this page only.
	 *
	 * @param mixed $classes Space-separated body classes.
	 */
	public static function body_class( $classes ): string {
		if ( ! self::requested() ) {
			return (string) $classes;
		}
		list( $tab, $section ) = self::current();
		return trim( $classes . ' fc-admin' . ( self::CONNECTIONS === $tab && in_array( $section, self::FIGURES, true ) ? ' fc-area-figures' : '' ) );
	}
}
