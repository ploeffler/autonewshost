<?php
/**
 * Calls to the Telegram Bot API.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

defined( 'ABSPATH' ) || exit;

/**
 * The token is part of the address, so no message of this class contains the address.
 */
final class BotApi {

	private const BASE = 'https://api.telegram.org/bot';

	/**
	 * Largest file a bot can upload.
	 */
	public const MAX_UPLOAD = 50000000;

	/**
	 * Constructor.
	 *
	 * @param string $token Bot token.
	 */
	public function __construct( private readonly string $token ) {}

	/**
	 * Calls a method.
	 *
	 * @param string                                                $method Method.
	 * @param array<string,string|int>                              $fields Parameters.
	 * @param array{field:string,path:string,name:string,mime:string}|null $file File to upload.
	 * @param int                                                   $timeout Seconds without a file.
	 * @return array{ok:bool,unknown:bool,result:mixed,error:string,retry_after:int,new_chat:string} "unknown":
	 *         the request may have taken effect although no success was reported. "new_chat": the
	 *         number a group has got when it became a supergroup, else empty.
	 */
	public function call( string $method, array $fields, ?array $file = null, int $timeout = 20 ): array {
		$args = array(
			'timeout'     => $file ? 120 : $timeout,
			'redirection' => 0,
			'body'        => $fields,
		);
		if ( $file ) {
			$content = file_get_contents( $file['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
			if ( false === $content ) {
				return self::answer( false, false, null, 'The file cannot be read.' );
			}
			$boundary = 'anh' . bin2hex( random_bytes( 16 ) );
			$body     = '';
			foreach ( $fields as $name => $value ) {
				$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
			}
			$filename        = str_replace( array( '"', "\r", "\n" ), '', $file['name'] );
			$body           .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$file['field']}\"; filename=\"{$filename}\"\r\n"
				. "Content-Type: {$file['mime']}\r\n\r\n";
			$body           .= $content . "\r\n--{$boundary}--\r\n";
			$args['body']    = $body;
			$args['headers'] = array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary );
		}
		$response = wp_remote_post( self::BASE . $this->token . '/' . $method, $args );
		if ( is_wp_error( $response ) ) {
			return self::answer( false, true, null, str_replace( $this->token, '***', $response->get_error_message() ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( is_array( $data ) && ! empty( $data['ok'] ) ) {
			return self::answer( true, false, $data['result'] ?? null, '' );
		}
		// Only a clear refusal means that nothing happened.
		$refused = is_array( $data ) && isset( $data['ok'] ) && $status >= 400 && $status < 500;
		$error   = str_replace( $this->token, '***', (string) ( $data['description'] ?? 'HTTP ' . $status ) );
		return self::answer( false, ! $refused, null, $error, (int) ( $data['parameters']['retry_after'] ?? 0 ), (string) ( $data['parameters']['migrate_to_chat_id'] ?? '' ) );
	}

	/**
	 * Shape of an answer.
	 *
	 * @param bool   $ok          Success.
	 * @param bool   $unknown     Outcome unknown.
	 * @param mixed  $result      Result of Telegram.
	 * @param string $error       Message without secrets.
	 * @param int    $retry_after Seconds Telegram asks to wait.
	 * @param string $new_chat    New number of a group.
	 * @return array{ok:bool,unknown:bool,result:mixed,error:string,retry_after:int,new_chat:string}
	 */
	private static function answer( bool $ok, bool $unknown, mixed $result, string $error, int $retry_after = 0, string $new_chat = '' ): array {
		return array(
			'ok'          => $ok,
			'unknown'     => $unknown,
			'result'      => $result,
			'error'       => $error,
			'retry_after' => $retry_after,
			'new_chat'    => $new_chat,
		);
	}
}
