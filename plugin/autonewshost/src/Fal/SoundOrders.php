<?php
/**
 * Sounds that were ordered with a fal account lately.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Fal\Shelf\Voice;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Publish\Image\Fal;
use Autonewshost\Render\Avatar\FalDriver;

defined( 'ABSPATH' ) || exit;

/**
 * Read over MCP (McpJobs), else from https://fal.ai/docs/platform-apis/v1/models/requests/by-endpoint,
 * free of charge. The
 * orders can come from any program that uses the account, so nothing in them is trusted, and
 * nothing of them is stored, cached or logged.
 */
final class SoundOrders {

	/**
	 * Days looked back, today included. Without a start fal answers only the last 24 hours.
	 */
	public const DAYS = 90;

	private const PER_PAGE = 20;
	private const MCP      = 'mcp:';
	private const MAX_TEXT = 140;

	/**
	 * One page, the newest first.
	 *
	 * @param Connection $c      Connection with a key.
	 * @param int        $member Presenter the voice is for.
	 * @param string     $cursor Where to go on, from the answer before.
	 * @return array{items:array<int,array<string,mixed>>,cursor:string}
	 * @throws \RuntimeException With a text for people.
	 */
	public static function page( Connection $c, int $member, string $cursor = '' ): array {
		// A cursor belongs to the way it came from.
		$mcp  = str_starts_with( $cursor, self::MCP );
		$data = '' === $cursor || $mcp ? ( new McpJobs( $c ) )->history( FalDriver::SPEECH, self::PER_PAGE, substr( $cursor, $mcp ? strlen( self::MCP ) : 0 ) ) : null;
		if ( $data ) {
			return array(
				'items'  => array_map( static fn( array $row ): array => self::item( $row, $member ), $data['items'] ),
				'cursor' => '' === $data['cursor'] ? '' : self::MCP . $data['cursor'],
			);
		}
		if ( $mcp ) {
			$cursor = ''; // Starts again the other way.
		}
		$query = array(
			'endpoint_id' => FalDriver::SPEECH,
			'expand'      => 'payloads',
			'start'       => gmdate( 'Y-m-d', time() - ( self::DAYS - 1 ) * DAY_IN_SECONDS ),
			'status'      => 'success',
			'limit'       => self::PER_PAGE,
		) + ( '' === $cursor ? array() : array( 'cursor' => $cursor ) );
		try {
			$data = Fal::call( 'GET', Fal::API . 'models/requests/by-endpoint?' . http_build_query( $query ), $c );
		} catch ( \RuntimeException $e ) {
			$text = preg_match( '/^HTTP 403\b/', $e->getMessage() )
				? __( 'The key of the fal connection may not read earlier orders. It needs the right "models:requests:read"; a key with the scope "API" has it.', 'autonewshost' )
				: Library::explain( Secrets::mask( $e->getMessage(), $c ) );
			throw new \RuntimeException( $text ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.
		}
		$items = array_values( array_filter( (array) ( $data['items'] ?? array() ), 'is_array' ) );
		return array(
			'items'  => array_map( static fn( array $row ): array => self::item( $row, $member ), $items ),
			'cursor' => empty( $data['has_more'] ) ? '' : self::text( $data, 'next_cursor' ),
		);
	}

	/**
	 * What is shown of an order.
	 *
	 * @param array<string,mixed> $row    Row of fal.
	 * @param int                 $member Presenter.
	 * @return array{id:string,at:int,text:string,voice:string,name:string,speed:float,pitch:int,emotion:string,usable:bool,sound:string}
	 *         `name` is empty if the voice is not one of the service, such as a cloned one.
	 */
	private static function item( array $row, int $member ): array {
		$input   = is_array( $row['json_input'] ?? null ) ? $row['json_input'] : array();
		$output  = is_array( $row['json_output'] ?? null ) ? $row['json_output'] : array();
		$setting = is_array( $input['voice_setting'] ?? null ) ? $input['voice_setting'] : array();
		$sound   = self::text( is_array( $output['audio'] ?? null ) ? $output['audio'] : array(), 'url' );
		$text    = sanitize_text_field( self::text( $input, 'prompt' ) );
		$speed   = $setting['speed'] ?? 1;
		$pitch   = $setting['pitch'] ?? 0;
		$voice   = array(
			'voice'   => mb_substr( sanitize_text_field( self::text( $setting, 'voice_id' ) ), 0, 100 ),
			'speed'   => is_numeric( $speed ) ? round( (float) $speed, 2 ) : 0.0,
			'pitch'   => is_numeric( $pitch ) ? (int) $pitch : 0,
			'emotion' => sanitize_text_field( self::text( $setting + array( 'emotion' => 'neutral' ), 'emotion' ) ),
		);
		return array(
			'id'     => self::text( $row, 'request_id' ),
			'at'     => (int) strtotime( self::text( $row, 'ended_at' ) ?: self::text( $row, 'sent_at' ) ),
			'text'   => mb_strlen( $text ) > self::MAX_TEXT ? rtrim( mb_substr( $text, 0, self::MAX_TEXT ) ) . ' …' : $text,
			'name'   => ( new FalDriver() )->speech()['voices'][ $voice['voice'] ] ?? '',
			'usable' => Voice::usable( $member, $voice ),
			'sound'  => Importer::allowed( $sound ) ? $sound : '',
		) + $voice;
	}

	/**
	 * A text field of a row.
	 *
	 * @param array<string,mixed> $row Row.
	 * @param string              $key Field.
	 */
	private static function text( array $row, string $key ): string {
		return is_scalar( $row[ $key ] ?? null ) ? (string) $row[ $key ] : '';
	}
}
