<?php
/**
 * Brings an uploaded LoRA into the file storage of fal, piece by piece.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Mirror\Vault;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- pieces of a local file.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; caught in this class.

/**
 * Free. Works like the client library of fal: start, one request per piece, finish. What is done
 * is noted after each piece, so an interrupted run goes on where it stopped, and several orders
 * share one copy. At fal, whoever knows the address can load the file until it expires; the
 * address is therefore stored encrypted and never shown.
 */
final class LoraUpload {

	/**
	 * Hours until fal deletes the copy.
	 */
	public const HOURS = 3;

	private const START  = 'https://rest.fal.ai/storage/upload/initiate-multipart?storage_type=fal-cdn-v3';
	private const PREFIX = 'anh_lora_copy_';
	private const PIECE  = 10485760;
	private const TRIES  = 4;
	private const TIME   = 25;   // Seconds one run may start new pieces.
	private const SPARE  = 3600; // Seconds a copy must still last for a new order.

	/**
	 * Address of the copy at fal; brings the file there first, as far as the time allows.
	 *
	 * @param string     $id   LoRA.
	 * @param string     $path File.
	 * @param Connection $c    Connection.
	 * @return string|\WP_Error|null Null while it is not finished.
	 */
	public static function address( string $id, string $path, Connection $c ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$lock = 'anh_lora_' . $id;
		if ( ! \WP_Upgrader::create_lock( $lock, 300 ) ) {
			return null; // Another order brings it there.
		}
		$copy = self::read( $id );
		try {
			if ( ! $copy || $copy['connection'] !== $c->id || $copy['until'] < time() + self::SPARE ) {
				$copy = self::start( $c );
				self::store( $id, $copy );
			}
			$size = (int) filesize( $path );
			$stop = time() + self::TIME;
			while ( ! $copy['done'] ) {
				$sent = count( $copy['pieces'] );
				if ( $sent * self::PIECE >= $size ) {
					self::send(
						'POST',
						self::part( $copy['target'], 'complete' ),
						(string) wp_json_encode( array( 'parts' => $copy['pieces'] ) ),
						'application/json'
					);
					$copy['done'] = true;
				} else {
					$answer           = self::send( 'PUT', self::part( $copy['target'], (string) ( $sent + 1 ) ), (string) file_get_contents( $path, false, null, $sent * self::PIECE, self::PIECE ), 'application/octet-stream' );
					$data             = json_decode( wp_remote_retrieve_body( $answer ), true );
					$copy['pieces'][] = array(
						'partNumber' => $sent + 1,
						'etag'       => (string) ( $data['etag'] ?? wp_remote_retrieve_header( $answer, 'etag' ) ),
					);
				}
				$copy['tries'] = 0;
				self::store( $id, $copy );
				if ( ! $copy['done'] && time() >= $stop ) {
					return null;
				}
			}
			return $copy['file'];
		} catch ( \RuntimeException $e ) {
			$copy          = is_array( $copy ) ? $copy : array( 'until' => 0 );
			$copy['tries'] = ( $copy['tries'] ?? 0 ) + 1;
			if ( $copy['tries'] < self::TRIES ) {
				self::store( $id, $copy + self::blank( $c ) );
				return null;
			}
			self::forget( $id );
			return new \WP_Error( 'anh_lora', Secrets::mask( $e->getMessage(), $c ) );
		} finally {
			\WP_Upgrader::release_lock( $lock );
		}
	}

	/**
	 * Forgets the address of a copy. fal deletes the copy itself when it expires.
	 *
	 * @param string $id LoRA.
	 */
	public static function forget( string $id ): void {
		delete_option( self::PREFIX . $id );
	}

	/**
	 * Asks fal for a place.
	 *
	 * @param Connection $c Connection.
	 * @return array<string,mixed>
	 * @throws \RuntimeException If there is none.
	 */
	private static function start( Connection $c ): array {
		$life   = (string) wp_json_encode( array( 'expiration_duration_seconds' => self::HOURS * HOUR_IN_SECONDS ) );
		$answer = self::send(
			'POST',
			self::START,
			(string) wp_json_encode(
				array(
					'file_name'    => 'lora.safetensors',
					'content_type' => 'application/octet-stream',
				)
			),
			'application/json',
			array(
				'Authorization'                     => 'Key ' . $c->get( 'key' ),
				// The documentation names the first one, the client library of fal sends the second.
				'X-Fal-Object-Lifecycle-Preference' => $life,
				'X-Fal-Object-Lifecycle'            => $life,
			)
		);
		$data   = json_decode( wp_remote_retrieve_body( $answer ), true );
		$target = (string) ( $data['upload_url'] ?? '' );
		$file   = (string) ( $data['file_url'] ?? '' );
		if ( ! Importer::allowed( $target ) || ! Importer::allowed( $file ) ) {
			throw new \RuntimeException( 'fal.ai: unexpected answer to the upload.' );
		}
		return array(
			'target' => $target,
			'file'   => $file,
			'until'  => time() + self::HOURS * HOUR_IN_SECONDS,
		) + self::blank( $c );
	}

	/**
	 * A copy of which nothing is there yet.
	 *
	 * @param Connection $c Connection.
	 * @return array<string,mixed>
	 */
	private static function blank( Connection $c ): array {
		return array(
			'connection' => $c->id,
			'target'     => '',
			'file'       => '',
			'until'      => 0,
			'pieces'     => array(),
			'done'       => false,
			'tries'      => 0,
		);
	}

	/**
	 * Address of one piece.
	 *
	 * @param string $target Address from start().
	 * @param string $name   Number, or "complete".
	 */
	private static function part( string $target, string $name ): string {
		$parts = explode( '?', $target, 2 );
		return $parts[0] . '/' . $name . ( isset( $parts[1] ) ? '?' . $parts[1] : '' );
	}

	/**
	 * Sends one request. Errors never repeat the address.
	 *
	 * @param string               $method  Method.
	 * @param string               $url     Address.
	 * @param string               $body    Content.
	 * @param string               $type    MIME type.
	 * @param array<string,string> $headers More headers.
	 * @return array<string,mixed> Answer.
	 * @throws \RuntimeException If it fails.
	 */
	private static function send( string $method, string $url, string $body, string $type, array $headers = array() ): array {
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
			throw new \RuntimeException( $code ? "fal.ai: HTTP $code for the upload." : 'fal.ai: no connection for the upload.' );
		}
		return $answer;
	}

	/**
	 * What is known about the copy.
	 *
	 * @param string $id LoRA.
	 * @return array<string,mixed>|null
	 */
	private static function read( string $id ): ?array {
		$copy = json_decode( Vault::reveal( (string) get_option( self::PREFIX . $id, '' ) ), true );
		return is_array( $copy ) ? $copy : null;
	}

	/**
	 * Notes what is known about the copy.
	 *
	 * @param string              $id   LoRA.
	 * @param array<string,mixed> $copy Copy.
	 */
	private static function store( string $id, array $copy ): void {
		update_option( self::PREFIX . $id, Vault::protect( (string) wp_json_encode( $copy ) ), false );
	}
}
