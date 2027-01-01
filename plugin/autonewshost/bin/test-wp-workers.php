<?php
/**
 * Creates and removes the databases and WordPress copies of bin/test-wp.sh.
 *
 * Usage: php bin/test-wp-workers.php create|drop <wp-tests-config.php> <run dir> <processes>
 *
 * Worker 0 belongs to the main process of ParaTest and to suites that run alone.
 *
 * @package Autonewshost
 */

// phpcs:disable

if ( 'cli' !== PHP_SAPI || 5 !== $argc ) {
	exit( 1 );
}
list( , $action, $config, $run, $processes ) = $argv;

$source = (string) file_get_contents( $config );
require $config;

list( $host, $port ) = array_pad( explode( ':', DB_HOST, 2 ), 2, null );
mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
$db     = new mysqli( $host, DB_USER, DB_PASSWORD, '', (int) ( $port ?: 3306 ) );
$prefix = DB_NAME . '_' . strtolower( preg_replace( '/\W/', '', substr( $run, -6 ) ) );

for ( $i = 0; $i <= (int) $processes; $i++ ) {
	$name = $prefix . '_' . $i;
	$db->query( "DROP DATABASE IF EXISTS `$name`" );
	if ( 'create' !== $action ) {
		continue;
	}
	$db->query( "CREATE DATABASE `$name`" );

	$dir = "$run/$i";
	mkdir( "$dir/wordpress", 0777, true );
	mkdir( "$dir/tmp" );
	mkdir( "$dir/lib" );
	foreach ( array( 'includes', 'data' ) as $part ) {
		symlink( realpath( dirname( $config ) . "/$part" ), "$dir/lib/$part" );
	}
	passthru( 'cp -a ' . escapeshellarg( rtrim( ABSPATH, '/' ) . '/.' ) . ' ' . escapeshellarg( "$dir/wordpress" ), $code );
	if ( 0 !== $code ) {
		exit( 1 );
	}
	passthru( 'rm -rf ' . escapeshellarg( "$dir/wordpress/wp-content/uploads" ) );

	// Later definitions lose: these two stand in front of the ones of the source file.
	$own = sprintf( "<?php\ndefine( 'ABSPATH', %s );\ndefine( 'DB_NAME', %s );\n", var_export( "$dir/wordpress/", true ), var_export( $name, true ) );
	$rest = preg_replace( '/^\s*<\?php/', '', preg_replace( "/^\s*define\(\s*'(ABSPATH|DB_NAME)'.*$/m", '', $source ) );
	file_put_contents( "$dir/lib/wp-tests-config.php", $own . $rest );
}
