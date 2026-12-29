<?php
/**
 * Reads a preview aloud.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Writing;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Disclosure\Label;
use Autonewshost\I18n\Language;
use Autonewshost\I18n\Voices;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\PiperSpeech;
use Autonewshost\Render\Local\Process;

defined( 'ABSPATH' ) || exit;

/**
 * Only with Piper on this server and only with exactly the voice of the show: a sample in
 * another voice would mislead, and one from a service would cost money.
 */
final class Sample {

	private const MAX_TEXT = 1500;
	private const TIMEOUT  = 45;

	/**
	 * Whether this server speaks with a voice.
	 *
	 * @param string $language Language of the newsroom.
	 * @param string $voice    Voice of the presenter, empty for the default.
	 */
	public static function available( string $language, string $voice ): bool {
		$language = Language::of( $language );
		$process  = new Process();
		$speech   = new PiperSpeech( new Host( $process ), $process );
		if ( ! $process->allowed() || '' !== $speech->unavailable_reason() ) {
			return false;
		}
		try {
			return $speech->voice( $language, $voice ) === self::voice( $language, $voice );
		} catch ( RenderException $error ) {
			return false;
		}
	}

	/**
	 * The text as WAV file, with the spoken AI notice in front.
	 *
	 * @param string $text     Text of a preview.
	 * @param string $language Language of the newsroom.
	 * @param string $voice    Voice of the presenter, empty for the default.
	 * @return array{type:string,data:string}|\WP_Error `data` is base64.
	 */
	public static function speak( string $text, string $language, string $voice ) {
		$text = trim( sanitize_textarea_field( $text ) );
		if ( '' === $text || mb_strlen( $text ) > self::MAX_TEXT ) {
			return NewsroomGuard::invalid( array( __( 'There is no text to read, or it is too long.', 'autonewshost' ) ) );
		}
		if ( ! self::available( $language, $voice ) ) {
			return Service::error( __( 'This voice is not installed on the server.', 'autonewshost' ) );
		}
		$language = Language::of( $language );
		$label    = Label::for( Label::KIND_EPISODE, array( 'language' => $language ) )['spoken'];
		$process  = new Process();
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = wp_tempnam( 'anh-sample' );
		try {
			( new PiperSpeech( new Host( $process ), $process ) )->synthesize( $label . ' ' . $text, $language, self::voice( $language, $voice ), $file, self::TIMEOUT );
			$audio = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temporary file.
		} catch ( RenderException $error ) {
			$audio = '';
		} finally {
			wp_delete_file( $file );
		}
		return '' === $audio ? Service::error( __( 'The sample could not be spoken.', 'autonewshost' ) ) : array(
			'type' => 'audio/wav',
			'data' => base64_encode( $audio ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- audio in a JSON answer.
		);
	}

	/**
	 * The voice that reads the shows, as Render\Local does it: one of another language is not used.
	 *
	 * @param string $language Result of Language::of().
	 * @param string $voice    Voice of the presenter.
	 */
	private static function voice( string $language, string $voice ): string {
		$other = preg_match( '/^[a-z]{2}_/', $voice ) && ! str_starts_with( $voice, $language . '_' );
		return '' === $voice || $other ? Voices::DEFAULTS[ $language ] ?? '' : $voice;
	}
}
