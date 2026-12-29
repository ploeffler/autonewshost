<?php
/**
 * The setup: one walk from the AI connection to the first episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Redaktion;

use Autonewshost\Admin\Backend;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Show\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * An area of the workspace without an entry in the navigation, for administrators only: it
 * leads to the AI connections, which are set up in wp-admin. What is done is read from the data
 * (SetupRest), so the walk can be left at any time and repeated. Only whether the site still
 * offers it by itself is stored.
 */
final class Setup {

	public const AREA       = 'einrichtung';
	public const CAPABILITY = 'manage_options';

	/**
	 * Step with the preparation list, in the address of the workspace.
	 */
	private const PREPARATION = 'vorbereitung';

	/**
	 * Set when somebody finished or closed the setup.
	 */
	public const CLOSED = 'anh_setup_closed';

	/**
	 * Marks the way from the setup to the connections: query argument, and with the user id a
	 * transient, because saving on that page drops the argument.
	 */
	private const AWAY = 'anh_setup_away';

	/**
	 * Hooks everything. Called by Module::register().
	 */
	public static function register(): void {
		add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
		add_action( 'rest_api_init', array( SetupRest::class, 'register_routes' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'admin_notices', array( self::class, 'way_back' ) );
		add_filter( 'plugin_action_links', array( self::class, 'add_link' ), 10, 2 );
	}

	/**
	 * Address of the setup.
	 */
	public static function url(): string {
		return Address::url( self::AREA );
	}

	/**
	 * Address of the connections in wp-admin, with the way back to the setup.
	 *
	 * @param string $section Section of the tab, by default the AI connections.
	 */
	public static function connections_url( string $section = 'ai' ): string {
		return Backend::url( Backend::CONNECTIONS, $section, array( self::AWAY => 1 ) );
	}

	/**
	 * Address of the settings for the regular call by the server.
	 */
	public static function trigger_url(): string {
		return Backend::url( Backend::RUN, 'trigger' );
	}

	/**
	 * Whether the current user may open the connections.
	 */
	public static function manages_connections(): bool {
		return isset( Backend::allowed()[ Backend::CONNECTIONS ]['overview'] );
	}

	/**
	 * In the tab of the connections: leads those who came from the setup back to it.
	 */
	public static function way_back(): void {
		if ( ! Backend::requested() || Backend::CONNECTIONS !== Backend::current()[0] || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$key = self::AWAY . '_' . get_current_user_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether a link is shown.
		if ( isset( $_GET[ self::AWAY ] ) ) {
			set_transient( $key, 1, HOUR_IN_SECONDS );
		} elseif ( ! get_transient( $key ) ) {
			return;
		}
		if ( 'ai' !== Backend::current()[1] ) {
			printf(
				'<div class="notice notice-info"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html__( 'You came here from the preparation list of the setup.', 'autonewshost' ),
				esc_url( Address::url( self::AREA . '/' . self::PREPARATION ) ),
				esc_html__( 'Back to the list', 'autonewshost' )
			);
			return;
		}
		$ready = SetupRest::connection()['ready'];
		printf(
			'<div class="notice notice-%1$s"><p>%2$s <a href="%3$s">%4$s</a></p></div>',
			$ready ? 'success' : 'info',
			$ready ? esc_html__( 'The AI connection is ready.', 'autonewshost' ) : esc_html__( 'Add an AI connection, enter its key and set a daily limit.', 'autonewshost' ),
			esc_url( self::url() ),
			$ready ? esc_html__( 'Continue the setup', 'autonewshost' ) : esc_html__( 'Back to the setup', 'autonewshost' )
		);
	}

	/**
	 * Whether the site is new: no AI connection, no show, and nobody closed the setup.
	 */
	public static function pending(): bool {
		return Newsdesk::running()
			&& ! get_option( self::CLOSED )
			&& ! Registry::connections()
			&& ! get_posts(
				array(
					'post_type'   => PostType::NAME,
					'post_status' => array( 'publish', 'draft' ),
					'numberposts' => 1,
					'fields'      => 'ids',
				)
			);
	}

	/**
	 * Filter `anh_redaktion_areas`: on a new site the setup comes first, because the workspace
	 * opens the first area.
	 *
	 * @param array<string,array{title:string,capability:string,nav:bool}> $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		$areas = (array) $areas;
		if ( ! Newsdesk::running() ) {
			return $areas;
		}
		$setup = array(
			self::AREA => array(
				'title'      => __( 'Setup', 'autonewshost' ),
				'capability' => self::CAPABILITY,
				'nav'        => false,
			),
		);
		return self::pending() ? $setup + $areas : $areas + $setup;
	}

	/**
	 * Points administrators of a new site to the setup, on the pages they see after activation.
	 */
	public static function notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || ! current_user_can( self::CAPABILITY ) || ! self::pending() ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'Autonewshost is not set up yet.', 'autonewshost' ),
			esc_url( self::url() ),
			esc_html__( 'Set it up now', 'autonewshost' )
		);
	}

	/**
	 * Adds the setup to the links of the plugin in the list of plugins.
	 *
	 * @param mixed $links Links.
	 * @param mixed $file  Plugin the links belong to.
	 * @return array<int|string,string>
	 */
	public static function add_link( $links, $file ): array {
		$links = (array) $links;
		if ( plugin_basename( ANH_FILE ) === $file && Newsdesk::running() && current_user_can( self::CAPABILITY ) ) {
			array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Setup', 'autonewshost' ) . '</a>' );
		}
		return $links;
	}
}
