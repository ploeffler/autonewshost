<?php
/**
 * Plugin bootstrap.
 *
 * @package Autonewshost
 */

namespace Autonewshost;

defined( 'ABSPATH' ) || exit;

/**
 * Checks the requirements and wires the plugin's components into WordPress.
 */
final class Plugin {

	/**
	 * Registers hooks once WordPress has loaded all plugins.
	 *
	 * Without a usable Cross-Source Fact Check the shows are paused and an admin notice is
	 * shown. The newsdesk runs exactly when Cross-Source Fact Check is not active.
	 */
	public static function boot(): void {
		add_action( 'init', array( self::class, 'load_textdomain' ), 0 );
		// Service accounts stay locked even while the plugin is paused.
		Newsroom\ServiceAccount::protect();
		// Only the GitHub build updates itself from GitHub releases; the WordPress.org build
		// ships without this class. Registered first, so a paused plugin can still be updated.
		if ( class_exists( Update\GitHubUpdater::class ) ) {
			Update\GitHubUpdater::register();
		}
		Newsdesk\Module::register();
		if ( ! self::requirements_met() ) {
			add_action( 'admin_notices', array( self::class, 'requirements_notice' ) );
			return;
		}
		Data\Installer::register();
		Source\Bridge::register();
		Settings\Page::register();
		Admin\Menu::register();
		Newsroom\Module::register();
		Show\PostType::register();
		Roles\Module::register();
		Admin\NewsroomModule::register();
		Schedule\Module::register();
		Approval\Module::register();
		Admin\PreviewModule::register();
		Render\Core\Module::register();
		Admin\CostsModule::register();
		Admin\StatsModule::register();
		Studio\Module::register();
		Staff\Module::register();
		Admin\StaffModule::register();
		Render\Avatar\Module::register();
		// Components that come later register themselves with a class of this name.
		foreach ( array( Render\Local\Module::class, Render\OpenHands\Module::class, Episode\Module::class, Publish\Feed\Module::class, Publish\Telegram\Module::class, Maintenance\Module::class, I18n\Module::class, Social\Text\Module::class, Reel\Module::class, Migration\Module::class ) as $module ) {
			if ( class_exists( $module ) ) {
				$module::register();
			}
		}
		Social\Core\Module::register();
		Social\Drivers\Module::register();
		Privacy\Module::register();
	}

	/**
	 * Whether Cross-Source Fact Check is active in the required version.
	 */
	public static function requirements_met(): bool {
		return defined( 'FACTCHECKER_VERSION' )
			&& defined( 'ANH_MIN_FACTCHECKER_VERSION' )
			&& version_compare( (string) FACTCHECKER_VERSION, (string) ANH_MIN_FACTCHECKER_VERSION, '>=' );
	}

	/**
	 * Loads the translations.
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( 'autonewshost', false, dirname( plugin_basename( ANH_FILE ) ) . '/languages' );
	}

	/**
	 * Tells administrators why the shows are paused.
	 */
	public static function requirements_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		if ( defined( 'FACTCHECKER_VERSION' ) ) {
			$message = sprintf(
				/* translators: 1: required version, 2: installed version. */
				__( 'Autonewshost needs Cross-Source Fact Check %1$s or newer (installed: %2$s). Autonewshost is paused until you update it.', 'autonewshost' ),
				ANH_MIN_FACTCHECKER_VERSION,
				(string) FACTCHECKER_VERSION
			);
		} else {
			$message = __( 'Shows and episodes of Autonewshost still need the plugin Cross-Source Fact Check and are paused until it is active. Sources, events and posts work without it; while Cross-Source Fact Check is active, it does this work instead.', 'autonewshost' );
		}
		printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $message ) );
	}
}
