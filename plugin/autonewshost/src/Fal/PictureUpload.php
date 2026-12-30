<?php
/**
 * Brings a picture of the media library into the file storage of fal.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Newsdesk\Connections\Connection;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.

/**
 * For entries of the fal library, which take pictures only from there. The file gets no end date,
 * because an entry does not keep its file alive. Whoever knows the address can load it.
 */
final class PictureUpload {

	private const START = 'https://rest.fal.ai/storage/upload/initiate?storage_type=fal-cdn-v3';
	private const TYPES = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
	);

	/**
	 * Uploads a picture. Starts no model.
	 *
	 * @param int        $id Attachment.
	 * @param Connection $c  Connection.
	 * @return string Address at fal.
	 * @throws RelayError If it fails; the message never repeats an address.
	 */
	public static function send( int $id, Connection $c ): string {
		$file  = (string) get_attached_file( $id );
		$type  = (string) get_post_mime_type( $id );
		$bytes = is_file( $file ) && isset( self::TYPES[ $type ] ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		if ( '' === $bytes ) {
			throw new RelayError( __( 'The picture could not be read.', 'autonewshost' ) );
		}
		$answer = self::request(
			'POST',
			self::START,
			(string) wp_json_encode(
				array(
					'file_name'    => 'studio.' . self::TYPES[ $type ],
					'content_type' => $type,
				)
			),
			'application/json',
			array(
				'Authorization'                     => 'Key ' . $c->get( 'key' ),
				'X-Fal-Object-Lifecycle-Preference' => (string) wp_json_encode( array( 'expiration_duration_seconds' => null ) ),
			)
		);
		$data   = json_decode( $answer, true );
		$target = is_string( $data['upload_url'] ?? null ) ? $data['upload_url'] : '';
		$url    = is_string( $data['file_url'] ?? null ) ? $data['file_url'] : '';
		if ( ! Importer::allowed( $target ) || ! Importer::allowed( $url ) ) {
			throw self::failed( 0 );
		}
		self::request( 'PUT', $target, $bytes, $type );
		return $url;
	}

	/**
	 * Sends one request.
	 *
	 * @param string               $method  Method.
	 * @param string               $url     Address.
	 * @param string               $body    Content.
	 * @param string               $type    MIME type.
	 * @param array<string,string> $headers More headers.
	 * @return string Body of the answer.
	 * @throws RelayError If it fails.
	 */
	private static function request( string $method, string $url, string $body, string $type, array $headers = array() ): string {
		$answer = wp_safe_remote_request(
			$url,
			array(
				'method'      => $method,
				'timeout'     => 100,
				'redirection' => 0,
				'headers'     => $headers + array( 'Content-Type' => $type ),
				'body'        => $body,
			)
		);
		$code   = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
		if ( $code < 200 || $code > 299 ) {
			throw self::failed( $code );
		}
		return wp_remote_retrieve_body( $answer );
	}

	/**
	 * The error for a failed upload.
	 *
	 * @param int $code HTTP status, 0 if there is none.
	 */
	private static function failed( int $code ): RelayError {
		/* translators: %s: error message of the service. */
		return new RelayError( sprintf( __( 'The picture could not be uploaded to fal (%s). No entry was made or changed.', 'autonewshost' ), $code ? 'HTTP ' . $code : '–' ), $code );
	}
}
