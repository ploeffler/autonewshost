<?php
/**
 * Integration test bootstrap with an active Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

define( 'FACTCHECKER_VERSION', '2.2.2' );

$anh_tests_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : '/tmp/wordpress-tests-lib';
require_once $anh_tests_dir . '/includes/functions.php';

// The other suite uses the same database: start without its tables.
tests_add_filter(
	'muplugins_loaded',
	static function () {
		Autonewshost\Newsdesk\Data\Schema::drop();
	},
	1
);

require __DIR__ . '/bootstrap-wp.php';
