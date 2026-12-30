#!/usr/bin/env php
<?php
/**
 * Stands in for ffmpeg: knows its features, and "burns" overlay.txt into a video by adding
 * the text and all arguments to the end of the file.
 *
 * @package Autonewshost
 */

// phpcs:disable -- a program of its own, without WordPress.

$args = array_slice( $argv, 1 );
if ( in_array( '-filters', $args, true ) ) {
	echo " T. drawtext V->V Draw text\n";
	exit( 0 );
}
if ( in_array( '-encoders', $args, true ) ) {
	echo " V. libx264 H.264\n A. aac AAC\n";
	exit( 0 );
}
$text = is_file( 'overlay.txt' ) && is_file( 'font.ttf' ) ? (string) file_get_contents( 'overlay.txt' ) : '';
if ( ! is_file( 'in.mp4' ) || '' === $text || ! str_contains( implode( ' ', $args ), 'textfile=overlay.txt' ) ) {
	fwrite( STDERR, "fake-ffmpeg: no video or no text\n" );
	exit( 1 );
}
file_put_contents( end( $args ), file_get_contents( 'in.mp4' ) . "\n" . $text . "\n" . implode( "\n", $args ) );
