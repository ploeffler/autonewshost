<?php
/**
 * Einstellungen des Stacks, geladen von wp-config.php über WORDPRESS_CONFIG_EXTRA.
 *
 * Ohne eigene Domain ist die Seite unter jedem Namen und jeder IP aus ANH_LOCAL_NAMES erreichbar.
 * Andere Host-Angaben werden nie übernommen, sonst könnten Fremde Links in E-Mails umlenken.
 */

if ( 'https' === ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' ) ) {
	$_SERVER['HTTPS'] = 'on';
}

( static function (): void {
	$domain = trim( (string) getenv( 'ANH_DOMAIN' ) );
	$names  = preg_split( '/[\s,]+/', '' !== $domain ? $domain : (string) getenv( 'ANH_LOCAL_NAMES' ), -1, PREG_SPLIT_NO_EMPTY );
	$names  = $names ? array_map( 'strtolower', $names ) : array( 'localhost' );
	$port   = (string) getenv( 'HTTPS_PORT' );
	$url    = rtrim( (string) getenv( 'WP_URL' ), '/' );
	if ( '' === $url ) {
		$url = 'https://' . $names[0] . ( in_array( $port, array( '', '443' ), true ) ? '' : ':' . $port );
	}
	$host = strtolower( (string) ( $_SERVER['HTTP_HOST'] ?? '' ) );
	if ( '' === $domain && preg_match( '/^([a-z0-9.-]+)(:\d{1,5})?$/', $host, $parts ) && in_array( $parts[1], $names, true ) ) {
		$url = 'https://' . $host;
	}
	define( 'WP_HOME', $url );
	define( 'WP_SITEURL', $url );
} )();

// Die Stimmen von Piper liegen im Image; ffmpeg und piper findet das Plugin selbst. Als Filter statt
// als Konstante: So gilt ein eigenes ANH_PIPER_VOICES aus wp-config.php, auch wenn es weiter unten steht.
$GLOBALS['wp_filter']['anh_piper_voices_dir'][10][] = array(
	'function'      => static fn( string $folder ): string => defined( 'ANH_PIPER_VOICES' ) ? $folder : '/opt/anh-render/voices',
	'accepted_args' => 1,
);

// Fällige Ereignisse startet nur der Dienst anh-cron.
define( 'DISABLE_WP_CRON', true );
