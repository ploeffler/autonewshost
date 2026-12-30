#!/usr/bin/env php
<?php
/**
 * Stands in for Piper: a tone as long as the text on standard input, and a log of the call.
 * With a file "rhythm" beside it the tone is loud and quiet in turns, as speech is.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- runs outside WordPress.

$anh_text = (string) stream_get_contents( STDIN );
$anh_file = $argv[ array_search( '-f', $argv, true ) + 1 ];
$anh_data = str_repeat( pack( 'v', 8000 ) . pack( 'v', 0x10000 - 8000 ), 100 * max( 1, strlen( $anh_text ) ) );
if ( is_file( __DIR__ . '/rhythm' ) ) {
	$anh_data = '';
	mt_srand( crc32( $anh_text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the same text sounds the same.
	for ( $anh_left = strlen( $anh_text ); $anh_left > 0; $anh_left -= 5 ) {
		$anh_level = array( 0, 1500, 6000, 12000 )[ mt_rand( 0, 3 ) ];
		$anh_data .= str_repeat( pack( 'v', $anh_level ) . pack( 'v', ( 0x10000 - $anh_level ) % 0x10000 ), 100 * min( 5, $anh_left ) );
	}
}
file_put_contents( __DIR__ . '/calls.log', json_encode( array( array_slice( $argv, 1 ), $anh_text ) ) . "\n", FILE_APPEND );
file_put_contents( $anh_file, 'RIFF' . pack( 'V', 36 + strlen( $anh_data ) ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16 ) . 'data' . pack( 'V', strlen( $anh_data ) ) . $anh_data );
