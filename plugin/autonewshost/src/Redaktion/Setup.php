<?php
/**
 * The setup: one walk from the activation to the first episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Redaktion;

use Autonewshost\Admin\Backend;
use Autonewshost\Approval\Status;
use Autonewshost\Approval\Store;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Newsdesk\Sources\SourcePostType;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Show\PostType;
use Autonewshost\Webauftritt\Module as Webauftritt;

defined( 'ABSPATH' ) || exit;

/**
 * An area of the workspace without an entry in the navigation, for administrators only: it
 * leads to the AI connections, which are set up in wp-admin. What is done is read from the data
 * (SetupRest), so the walk can be left at any time and repeated. Only whether the site still
 * offers it by itself is stored, and of a new site that it is one.
 */
final class Setup {

	public const AREA       = 'einrichtung';
	public const CAPABILITY = 'manage_options';

	/**
	 * Step with the preparation list, in the address of the workspace.
	 */
	private const PREPARATION = 'vorbereitung';

	/**
	 * '1' when somebody finished or closed the setup, LATER when somebody only left it: then
	 * the area "Today" still offers to go on.
	 */
	public const CLOSED = 'anh_setup_closed';
	public const LATER  = 'later';

	/**
	 * Only there if this version or a later one was the first on this site. `user`: the
	 * administrator who activated the plugin, until the setup has opened for them; `style`: the
	 * look from before the style was switched on here.
	 */
	public const NEW = 'anh_setup_new';

	/**
	 * Marks the way from the setup to wp-admin: query argument, and with the user id a
	 * transient, because saving there drops the argument. The value is the step to return to.
	 */
	private const AWAY = 'anh_setup_away';

	/**
	 * Steps besides the AI connection and the preparation list that lead to wp-admin.
	 */
	private const STEPS = array( 'redaktion', 'video' );

	/**
	 * Step with the cards of the AI providers.
	 */
	private const AI = 'ki';

	/**
	 * Hooks everything. Called by Module::register().
	 */
	public static function register(): void {
		add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
		add_action( 'rest_api_init', array( SetupRest::class, 'register_routes' ) );
		add_action( 'admin_init', array( self::class, 'open' ), 1 );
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
	 * @param string $step    Step to return to, empty for the one that comes next.
	 */
	public static function connections_url( string $section = 'ai', string $step = '' ): string {
		return self::away_url( Backend::CONNECTIONS, $section, $step );
	}

	/**
	 * Address of one AI connection in wp-admin, with the way back to the cards of the setup.
	 *
	 * @param string $id Connection.
	 */
	public static function connection_url( string $id ): string {
		return Backend::url(
			Backend::CONNECTIONS,
			'ai',
			array(
				self::AWAY   => self::AI,
				'connection' => $id,
			),
			'fc-panel-' . $id
		);
	}

	/**
	 * Address of a section in wp-admin, with the way back to the setup.
	 *
	 * @param string $tab     Tab.
	 * @param string $section Section.
	 * @param string $step    Step to return to, empty for the one that comes next.
	 */
	public static function away_url( string $tab, string $section, string $step = '' ): string {
		return Backend::url( $tab, $section, array( self::AWAY => '' === $step ? 1 : $step ) );
	}

	/**
	 * Address of the takeover of the data of Cross-Source Fact Check, which comes before the setup.
	 */
	public static function takeover_url(): string {
		return Backend::url( Backend::MAINTENANCE, 'migration' );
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
	 * In the tab of the connections and on "Take over from a website": leads those who came
	 * from the setup back to it.
	 */
	public static function way_back(): void {
		if ( ! Backend::requested() || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		list( $tab, $section ) = Backend::current();
		$website               = Backend::WEBSITE === $tab && Webauftritt::SECTION === $section;
		if ( Backend::CONNECTIONS !== $tab && ! $website ) {
			return;
		}
		$key = self::AWAY . '_' . get_current_user_id();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only decides whether a link is shown, and where it leads.
		if ( isset( $_GET[ self::AWAY ] ) ) {
			$step = is_string( $_GET[ self::AWAY ] ) ? sanitize_key( $_GET[ self::AWAY ] ) : '';
			set_transient( $key, in_array( $step, array( ...self::STEPS, self::AI ), true ) ? $step : '1', HOUR_IN_SECONDS );
		}
		// phpcs:enable
		$step = (string) get_transient( $key );
		if ( '' === $step || ( $website && 'redaktion' !== $step ) ) {
			return;
		}
		if ( in_array( $step, self::STEPS, true ) && ( $website || 'video' === $step ) ) {
			printf(
				'<div class="notice notice-info"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				$website ? esc_html__( 'You came here from the setup. What you take over is filled in there.', 'autonewshost' ) : esc_html__( 'You came here from the setup.', 'autonewshost' ),
				esc_url( Address::url( self::AREA . '/' . $step ) ),
				esc_html__( 'Back to the setup', 'autonewshost' )
			);
			return;
		}
		if ( 'ai' !== $section ) {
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
			esc_url( self::AI === $step ? Address::url( self::AREA . '/' . self::AI ) : self::url() ),
			$ready ? esc_html__( 'Continue the setup', 'autonewshost' ) : esc_html__( 'Back to the setup', 'autonewshost' )
		);
	}

	/**
	 * Whether the site is still empty: no AI connection, no show, and nobody closed the setup.
	 */
	public static function pending(): bool {
		return ! get_option( self::CLOSED )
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
	 * Plugin activation: notes that the site is new, and for whom the setup opens by itself.
	 * Called before the newsdesk creates its tables.
	 *
	 * @param bool      $network_wide Activated for a whole network.
	 * @param bool|null $cli          Whether WP-CLI activates it, by default found out.
	 */
	public static function activated( bool $network_wide = false, ?bool $cli = null ): void {
		if ( $network_wide || false !== get_option( Schema::OPTION ) || get_option( Seeder::DONE_OPTION ) ) {
			return;
		}
		$cli = $cli ?? ( defined( 'WP_CLI' ) && WP_CLI );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress has checked the activation.
		$several = array_intersect( array( 'activate-selected' ), array( $_REQUEST['action'] ?? '', $_REQUEST['action2'] ?? '' ) );
		add_option( self::NEW, array( 'user' => $cli || $several || wp_doing_ajax() || wp_doing_cron() ? 0 : get_current_user_id() ) );
	}

	/**
	 * Action `admin_init`: after the activation on a new site, opens the setup once for the
	 * administrator who activated the plugin.
	 */
	public static function open(): void {
		$new = get_option( self::NEW );
		if ( empty( $new['user'] ) || get_current_user_id() !== (int) $new['user'] || wp_doing_ajax() || wp_doing_cron() || is_network_admin() || defined( 'IFRAME_REQUEST' ) ) {
			return;
		}
		if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}
		update_option( self::NEW, array( 'user' => 0 ) + $new );
		if ( ! self::pending() || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		wp_safe_redirect( Newsdesk::running() ? self::url() : self::takeover_url() );
		exit;
	}

	/**
	 * Whether this version or a later one was the first on this site.
	 */
	public static function is_new(): bool {
		return is_array( get_option( self::NEW ) );
	}

	/**
	 * What the style was before it was switched on in the setup.
	 *
	 * @return array<string,mixed> Values for Design\Settings::apply(), empty if it was not.
	 */
	public static function former_style(): array {
		return (array) ( ( (array) get_option( self::NEW ) )['style'] ?? array() );
	}

	/**
	 * Keeps the former style for "undo".
	 *
	 * @param array<string,mixed> $values Former values, empty to forget them.
	 */
	public static function keep_style( array $values ): void {
		update_option( self::NEW, array( 'style' => $values ) + (array) get_option( self::NEW, array() ) );
	}

	/**
	 * Necessary steps that are not done yet, for the line in the area "Today". Once there has
	 * been an episode the setup is over, whatever changes later.
	 *
	 * @return string[]|null Keys of the steps; null if the line is not shown to the current user.
	 */
	public static function remaining(): ?array {
		if ( '1' === (string) get_option( self::CLOSED ) || ! Newsdesk::running() || ! current_user_can( self::CAPABILITY ) ) {
			return null;
		}
		$ids   = static fn( string $type, array $more = array() ): array => get_posts(
			array(
				'post_type'   => $type,
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
			) + $more
		);
		$shows = $ids( PostType::NAME );
		if ( Store::find( $shows, array( Status::DRAFT, Status::PENDING, Status::APPROVED, Status::REJECTED, Status::DISCARDED ), 1 )['ids'] ) {
			return null;
		}
		$active = array(
			'meta_key'   => 'anh_nd_active', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one row, until the setup is over.
			'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		);
		return array_keys(
			array_filter(
				array(
					'ki'      => ! SetupRest::connection()['ready'],
					'quellen' => ! $ids( SourcePostType::NAME, array( 'numberposts' => 1 ) + $active ),
					'sendung' => ! $shows,
					'folge'   => true,
				)
			)
		);
	}

	/**
	 * Filter `anh_redaktion_areas`: on an empty site the setup comes first, because the workspace
	 * opens the first area. While the newsdesk rests it leads to the takeover of the data.
	 *
	 * @param array<string,array{title:string,capability:string,nav:bool}> $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		$areas = (array) $areas;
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
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || ! current_user_can( self::CAPABILITY ) || ! Newsdesk::running() || ! self::pending() ) {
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
		if ( plugin_basename( ANH_FILE ) === $file && current_user_can( self::CAPABILITY ) ) {
			array_unshift( $links, '<a href="' . esc_url( Newsdesk::running() ? self::url() : self::takeover_url() ) . '">' . esc_html__( 'Setup', 'autonewshost' ) . '</a>' );
		}
		return $links;
	}
}
