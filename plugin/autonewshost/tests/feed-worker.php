<?php
/**
 * Helper for SourceNewsroomsTest: creates one source at a fixed time and prints its id or the error code.
 *
 * Usage: php feed-worker.php <wp-tests-dir> <start time> <feed address> <newsroom id>
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress, Squiz

require $argv[1] . '/wp-tests-config.php';
$_SERVER['HTTP_HOST'] = 'example.org';
define( 'DISABLE_WP_CRON', true );
require_once $argv[1] . '/includes/functions.php';
tests_add_filter( 'muplugins_loaded', static fn() => require dirname( __DIR__ ) . '/autonewshost.php' );
require ABSPATH . 'wp-settings.php';

time_sleep_until( max( (float) $argv[2], microtime( true ) + 0.01 ) );
$result = \Autonewshost\Newsdesk\Admin\SourcesAdmin::create(
	array(
		'feed_url' => $argv[3],
		'title'    => 'Worker',
		'site_url' => '',
	),
	false,
	(int) $argv[4]
);
echo json_encode( is_wp_error( $result ) ? $result->get_error_code() : $result );
