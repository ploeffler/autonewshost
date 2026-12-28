<?php
/**
 * Plugin Name:       Autonewshost
 * Plugin URI:        https://github.com/ploeffler/autonewshost
 * Description:       Collects and checks news across sources and turns the checked events into news shows. Shows still need the plugin Cross-Source Fact Check.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            ploeffler
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       autonewshost
 * Domain Path:       /languages
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

define( 'ANH_VERSION', '1.0.0' );
define( 'ANH_FILE', __FILE__ );
define( 'ANH_DIR', plugin_dir_path( __FILE__ ) );
// Lowest Cross-Source Fact Check version this plugin works with.
define( 'ANH_MIN_FACTCHECKER_VERSION', '2.1.0' );
// Newsdesk (src/Newsdesk/). Never define FACTCHECKER_*: that would make Cross-Source Fact Check look active.
define( 'ANH_ND_VERSION', ANH_VERSION );
define( 'ANH_ND_API_VERSION', '1.0.0' ); // Interface for other plugins, see docs/newsdesk/api.md.
define( 'ANH_ND_FILE', ANH_FILE );
define( 'ANH_ND_DIR', ANH_DIR );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Autonewshost\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		$file     = ANH_DIR . 'src/' . $relative . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( \Autonewshost\Newsdesk\Module::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Autonewshost\Newsdesk\Module::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \Autonewshost\Plugin::class, 'boot' ) );
