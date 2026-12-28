<?php
/**
 * Prints the WP-CLI command of the news run if one is due, for `wp eval-file`.
 * While Cross-Source Fact Check is still active, its own runs go on as in the stack of 1.0.0.
 *
 * Argument: time of the last attempt, so that a run that fails is not repeated every minute.
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'FACTCHECKER_VERSION' ) ) {
	$anh_run    = 'factchecker run';
	$anh_prefix = 'factchecker_';
} elseif ( class_exists( \Autonewshost\Newsdesk\Module::class ) && \Autonewshost\Newsdesk\Module::running() ) {
	$anh_run    = 'autonewshost newsdesk run';
	$anh_prefix = 'anh_nd_';
} else {
	return; // The plugin is off, or the newsdesk waits for the takeover.
}

$anh_minutes = (int) getenv( 'ANH_INTERVAL_MINUTES' );
if ( $anh_minutes < 1 ) {
	$anh_minutes = max( 1, (int) get_option( $anh_prefix . 'interval_minutes', 15 ) );
}
$anh_last = max( (int) get_option( $anh_prefix . 'last_run', 0 ), (int) ( $args[0] ?? 0 ) );
if ( time() - $anh_last >= $anh_minutes * 60 ) {
	echo esc_html( $anh_run );
}
