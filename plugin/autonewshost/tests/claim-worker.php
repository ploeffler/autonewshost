<?php
/**
 * Helper for DataTest: claims jobs until the queue is empty and prints their ids.
 *
 * Usage: php claim-worker.php <wp-tests-dir> <start time>
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress, Squiz

require $argv[1] . '/wp-tests-config.php';
define( 'SHORTINIT', true );
$_SERVER['HTTP_HOST'] = 'example.org';
require ABSPATH . 'wp-settings.php';
require dirname( __DIR__ ) . '/src/Data/Schema.php';
require dirname( __DIR__ ) . '/src/Data/Jobs.php';

global $wpdb;
$wpdb->set_prefix( $table_prefix );
time_sleep_until( max( (float) $argv[2], microtime( true ) + 0.01 ) );

$ids = array();
$job = \Autonewshost\Data\Jobs::claim();
while ( $job ) {
	$ids[] = $job['id'];
	$job   = \Autonewshost\Data\Jobs::claim();
}
echo json_encode( $ids );
