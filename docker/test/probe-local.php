<?php
/**
 * Prüfung im Container (test-stack.sh): Weg "local" mit je einer Probefolge auf Deutsch und Englisch.
 * Aufruf: wp eval-file probe-local.php. Legt nichts in der Datenbank an.
 */

use Autonewshost\Disclosure\Label;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\LocalRenderer;
use Autonewshost\Video\Inspector;

$host      = new Host();
$renderer  = new LocalRenderer( $host );
$available = $renderer->available();
if ( '/opt/anh-render/voices' !== $host->voices_dir() || ! $available->ok || ! in_array( 'video', $available->formats, true ) || ! $host->features()['mp3'] ) {
	WP_CLI::error( 'Weg local nicht verfügbar: ' . $host->voices_dir() . ' ' . $available->reason );
}

foreach ( array( 'de' => 'Guten Abend. Dies ist eine Probefolge.', 'en' => 'Good evening. This is a test episode.' ) as $language => $text ) {
	$label  = Label::for( Label::KIND_EPISODE, array( 'language' => $language ) );
	$remote = $renderer->submit(
		new RenderJob( 1, 0, 0, 'probe', 1, $language, 'video', 'Probe', array( array( 'type' => 'story', 'text' => $text, 'event_id' => 0, 'scene' => '' ) ), array( 'name' => 'Probe', 'voice' => '' ), array(), array(), true, $label )
	);
	do {
		$status = $renderer->poll( $remote );
	} while ( Status::RUNNING === $status->state );
	if ( Status::DONE !== $status->state ) {
		WP_CLI::error( $language . ': ' . $status->message );
	}
	$result = $renderer->fetch( $remote );
	$target = get_temp_dir() . 'probe-' . $language . '.mp4';
	rename( $result->path, $target );
	$renderer->cancel( $remote );
	// Wie beim Hochladen eines eigenen Videos: mit FFmpeg einmal ganz abgespielt.
	$check = ( new Inspector() )->check( $target, 'probe.mp4' );
	$played = is_wp_error( $check ) ? array() : array_column( $check['checks'], 'result', 'feature' );
	if ( Inspector::PASSED !== ( $played['decode'] ?? '' ) || '' === $check['sound'] ) {
		WP_CLI::error( $language . ': Video nicht vollständig abspielbar: ' . wp_json_encode( $check ) );
	}
	WP_CLI::log( $language . ': ' . $target . ', ' . $check['seconds'] . ' s' );
}
