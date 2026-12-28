<?php
/**
 * How a check came to its result: pictures looked at, tools the AI used, similarity of the
 * reports. The event page and the workspace share it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Check;

use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Publish\Images;

defined( 'ABSPATH' ) || exit;

/**
 * Connections, models and limits are a matter of the administrators: of() never names them.
 */
final class Details {

	/**
	 * Details of the last check of an event.
	 *
	 * @param object $event Event row.
	 * @return array{owners:string[],countries:string[],image:array<string,mixed>|null,tools:array<string,mixed>|null,similarity:array<int,array<string,mixed>>|null}
	 */
	public static function of( object $event ): array {
		$details  = Store::check_details( array( (int) $event->check_id ) )[ (int) $event->check_id ] ?? array();
		$coverage = (array) ( $details['coverage'] ?? array() );
		return array(
			'owners'     => array_values( array_map( 'strval', (array) ( $coverage['owners'] ?? array() ) ) ),
			'countries'  => array_values( array_map( 'strval', (array) ( $coverage['countries'] ?? array() ) ) ),
			'image'      => self::image( (int) $event->post_id, (string) ( $details['image_reason'] ?? '' ) ),
			'tools'      => self::tools( (array) ( $details['tools'] ?? array() ) ),
			'similarity' => self::similarity( (int) $event->id ),
		);
	}

	/**
	 * Choice of the image in the last run: what became of each stage.
	 *
	 * @param int    $post_id Post.
	 * @param string $reason  What the check said about a picture.
	 * @return array{reason:string,stages:array<int,array{name:string,taken:bool,status:string}>,prompt:string}|null Null if nothing is known.
	 */
	private static function image( int $post_id, string $reason ): ?array {
		$decision = $post_id ? Images::decision( $post_id ) : array();
		if ( ! $decision && '' === $reason ) {
			return null;
		}
		$names  = Images::stage_names();
		$chosen = (string) ( $decision['chosen'] ?? '' );
		$stages = array();
		foreach ( $decision ? Images::decision_table( $decision ) : array() as $stage => $status ) {
			// The stored reason may be the limit or the key of a connection; runs before 1.1 do not say so.
			$waits    = 'ai' === $stage && 'ai' !== $chosen && ! empty( $decision['reasons']['ai'] ) && false !== ( $decision['ai_waits'] ?? null );
			$stages[] = array(
				'name'   => (string) ( $names[ $stage ] ?? $stage ),
				'taken'  => $chosen === $stage,
				'status' => $waits ? __( 'was not possible', 'autonewshost' ) : $status,
			);
		}
		return array(
			'reason' => self::mask( $reason ),
			'stages' => $stages,
			'prompt' => self::mask( (string) ( $decision['prompt'] ?? '' ) ),
		);
	}

	/**
	 * Tools the AI used. Messages of failed calls are left out, they can name connections and limits.
	 *
	 * @param array<string,mixed> $tools Stored report: calls, hints, error.
	 * @return array{failed:bool,calls:array<int,array{tool:string,input:string,ok:bool,result:string}>,hints:string[]}|null Null if no tool was tried.
	 */
	private static function tools( array $tools ): ?array {
		$calls = array();
		foreach ( (array) ( $tools['calls'] ?? array() ) as $call ) {
			$call    = (array) $call;
			$ok      = ! empty( $call['ok'] );
			$calls[] = array(
				'tool'   => self::mask( (string) ( $call['tool'] ?? '' ) ),
				'input'  => self::mask( (string) ( $call['input'] ?? '' ) ),
				'ok'     => $ok,
				'result' => $ok ? self::mask( (string) ( $call['excerpt'] ?? '' ) ) : '',
			);
		}
		$hints  = array_values( array_map( static fn( $url ): string => self::mask( (string) $url ), (array) ( $tools['hints'] ?? array() ) ) );
		$failed = '' !== trim( (string) ( $tools['error'] ?? '' ) );
		return $calls || $hints || $failed ? compact( 'failed', 'calls', 'hints' ) : null;
	}

	/**
	 * Similarity of the reports of an event, pair by pair.
	 *
	 * @param int $event_id Event id.
	 * @return array<int,array<string,mixed>>|null See Independence::pairs(); null while the diagnostic switch is off.
	 */
	public static function similarity( int $event_id ): ?array {
		return get_option( Independence::OPTION_DEBUG, false ) ? Independence::pairs( Store::event_articles( $event_id ) ) : null;
	}

	/**
	 * Masks every secret of every connection, the usual key patterns and credentials in addresses.
	 *
	 * @param string $text Text.
	 */
	public static function mask( string $text ): string {
		foreach ( Repository::all() as $c ) {
			$text = Secrets::mask( $text, $c );
		}
		$text = Secrets::mask( $text );
		// The input of a tool is JSON, where a slash can be escaped.
		$text = (string) preg_replace( '#(https?:(?:\\\\?/){2})[^/\s"\'\\\\@]+@#i', '$1***@', $text );
		$text = (string) preg_replace( '/([?&][^=&\s"\']*(?:key|token|secret|passw|signature|auth)[^=&\s"\']*=)[^&\s"\'\\\\]+/i', '$1***', $text );
		return (string) preg_replace( '/("[^"]*(?:api_?key|token|secret|passw)[^"]*"\s*:\s*")(?:[^"\\\\]|\\\\.)*/i', '$1***', $text );
	}
}
