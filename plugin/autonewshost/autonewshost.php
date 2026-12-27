<?php
/**
 * Plugin Name:       Autonewshost
 * Plugin URI:        https://github.com/ploeffler/autonewshost
 * Description:       Turns checked events of the Cross-Source Fact Check plugin into news content. Requires Cross-Source Fact Check.
 * Version:           0.3.0-dev
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  cross-source-fact-check
 * Author:            ploeffler
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       autonewshost
 * Domain Path:       /languages
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

define( 'ANH_VERSION', '0.3.0-dev' );
define( 'ANH_FILE', __FILE__ );
define( 'ANH_DIR', plugin_dir_path( __FILE__ ) );
// Lowest Cross-Source Fact Check version this plugin works with.
define( 'ANH_MIN_FACTCHECKER_VERSION', '2.1.0' );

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

add_action( 'plugins_loaded', array( \Autonewshost\Plugin::class, 'boot' ) );
