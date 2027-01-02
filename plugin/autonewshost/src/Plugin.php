<?php
/**
 * Plugin bootstrap.
 *
 * @package Autonewshost
 */

namespace Autonewshost;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin's components into WordPress.
 */
final class Plugin {

	/**
	 * Registers hooks once WordPress has loaded all plugins.
	 *
	 * The newsdesk runs exactly when Cross-Source Fact Check is not active. While that plugin is
	 * active, the shows get events, AI and file jobs from it as in version 1.0.
	 */
	public static function boot(): void {
		add_action( 'init', array( self::class, 'load_textdomain' ), 0 );
		Newsroom\ServiceAccount::protect();
		// Only the GitHub build updates itself from GitHub releases; the WordPress.org build
		// ships without this class. Registered first, so a broken component cannot stop an update.
		if ( class_exists( Update\GitHubUpdater::class ) ) {
			Update\GitHubUpdater::register();
		}
		Newsdesk\Module::register();
		if ( Newsdesk\Module::blocked() && ! Source\Provider::factchecker_usable() ) {
			add_action( 'admin_notices', array( self::class, 'old_factchecker_notice' ) );
		}
		Data\Installer::register();
		Source\Bridge::register();
		Settings\Page::register();
		Admin\Menu::register();
		Newsroom\Module::register();
		Show\PostType::register();
		Roles\Module::register();
		Einladung\Module::register();
		Schedule\Module::register();
		Approval\Module::register();
		Coverage\Module::register();
		Render\Core\Module::register();
		Studio\Module::register();
		Import\Module::register();
		Staff\Module::register();
		Style\Module::register();
		Webauftritt\Module::register();
		Render\Avatar\Module::register();
		Startbild\Module::register();
		Video\Module::register();
		// Components that come later register themselves with a class of this name.
		foreach ( array( Render\Local\Module::class, Render\OpenHands\Module::class, Render\Sandbox\Module::class, Episode\Module::class, Publish\Feed\Module::class, Publish\Telegram\Module::class, Maintenance\Module::class, I18n\Module::class, Social\Text\Module::class, Reel\Module::class, Clip\Module::class, Newsletter\Module::class, Migration\Module::class, Rest\Module::class, Redaktion\Module::class, Saying\Module::class, Weather\Module::class, OnThisDay\Module::class, Special\Module::class, Partner\Module::class ) as $module ) {
			if ( class_exists( $module ) ) {
				$module::register();
			}
		}
		Social\Core\Module::register();
		Social\Drivers\Module::register();
		Privacy\Module::register();
	}

	/**
	 * Loads the translations.
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( 'autonewshost', false, dirname( plugin_basename( ANH_FILE ) ) . '/languages' );
	}

	/**
	 * Tells administrators why no events arrive.
	 */
	public static function old_factchecker_notice(): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html__( 'The active version of Cross-Source Fact Check is too old: Autonewshost gets no events from it, and the newsdesk of Autonewshost is off while it is active. Update or deactivate Cross-Source Fact Check.', 'autonewshost' )
			);
		}
	}
}
