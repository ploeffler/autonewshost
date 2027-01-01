<?php
/**
 * Integration test bootstrap (WordPress test suite).
 *
 * Needs WP_TESTS_DIR, see bin/install-wp-tests.sh.
 *
 * @package Autonewshost
 */

// bin/test-wp.sh: every process has its own database, its own WordPress and its own temporary folder.
if ( getenv( 'ANH_TEST_RUN' ) ) {
	$anh_worker = getenv( 'ANH_TEST_RUN' ) . '/' . (int) getenv( 'TEST_TOKEN' );
	// Before the first sys_get_temp_dir(): PHP keeps the answer. Some tests count files left behind there.
	putenv( 'TMPDIR=' . $anh_worker . '/tmp' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv
	// Helper processes of the tests (tests/*-worker.php) read their configuration from here.
	putenv( 'WP_TESTS_DIR=' . $anh_worker . '/lib' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv
	define( 'WP_TESTS_CONFIG_FILE_PATH', $anh_worker . '/lib/wp-tests-config.php' );
}

$anh_tests_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : '/tmp/wordpress-tests-lib';

if ( ! file_exists( $anh_tests_dir . '/includes/functions.php' ) ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI message.
	exit( "WordPress test suite not found in {$anh_tests_dir}. Run bin/install-wp-tests.sh first.\n" );
}

require dirname( __DIR__ ) . '/vendor/autoload.php';
require_once $anh_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/autonewshost.php';
	}
);

// Whatever no test double answers must not reach fal.
tests_add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		return false === $response && preg_match( '/(^|\.)fal\.(ai|run|media)$/', $host ) ? new WP_Error( 'anh_test', 'No request to fal leaves the tests.' ) : $response;
	},
	PHP_INT_MAX,
	3
);

require $anh_tests_dir . '/includes/bootstrap.php';
