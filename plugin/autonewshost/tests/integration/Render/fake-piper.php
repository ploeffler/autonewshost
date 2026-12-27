#!/usr/bin/env php
<?php
/**
 * Stands in for Piper: a tone as long as the text on standard input, and a log of the call.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- runs outside WordPress.

$anh_text = (string) stream_get_contents( STDIN );
$anh_file = $argv[ array_search( '-f', $argv, true ) + 1 ];
$anh_data = str_repeat( pack( 'v', 8000 ) . pack( 'v', 0x10000 - 8000 ), 100 * max( 1, strlen( $anh_text ) ) );
file_put_contents( __DIR__ . '/calls.log', json_encode( array( array_slice( $argv, 1 ), $anh_text ) ) . "\n", FILE_APPEND );
file_put_contents( $anh_file, 'RIFF' . pack( 'V', 36 + strlen( $anh_data ) ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16 ) . 'data' . pack( 'V', strlen( $anh_data ) ) . $anh_data );
