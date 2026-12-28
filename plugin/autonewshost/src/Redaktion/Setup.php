<?php
/**
 * The setup: one walk from the AI connection to the first episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Redaktion;

use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Show\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * An area of the workspace without an entry in the navigation, for administrators only: it
 * takes credentials. What is done is read from the data (SetupRest), so the walk can be left
 * at any time and repeated. Only whether the site still offers it by itself is stored.
 */
final class Setup {

	public const AREA       = 'einrichtung';
	public const CAPABILITY = 'manage_options';

	/**
	 * Set when somebody finished or closed the setup.
	 */
	public const CLOSED = 'anh_setup_closed';

	/**
	 * Hooks everything. Called by Module::register().
	 */
	public static function register(): void {
		add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
		add_action( 'rest_api_init', array( SetupRest::class, 'register_routes' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_filter( 'plugin_action_links', array( self::class, 'add_link' ), 10, 2 );
	}

	/**
	 * Address of the setup.
	 */
	public static function url(): string {
		return Address::url() . '#/' . self::AREA;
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
