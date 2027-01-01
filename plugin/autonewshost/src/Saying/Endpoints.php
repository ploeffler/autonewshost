<?php
/**
 * The two public sources of sayings.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

use Autonewshost\Newsdesk\Fetch\Url;

defined( 'ABSPATH' ) || exit;

/**
 * The farm rules of the day and the dialect source. Both are asked at most once a day and at most
 * ten times a minute, their address passes the check for public targets, and their answer is
 * foreign input: it is kept as a saying and never handed to a model as an instruction.
 *
 * The answer format of both services was not seen yet (see issue #593), so the reading takes JSON
 * as well as plain text.
 */
final class Endpoints {

	public const BAUERNREGELN = 'bauernregeln';
	public const INSULT       = 'insult';

	public const HOST_BAUERNREGELN = 'https://bauernregeln-api.de/heute';
	public const HOST_INSULT       = 'https://beleidigungs-api.de';

	/**
	 * Note on the rights of the farm rules, as their terms of use say it.
	 */
	public const RIGHTS_BAUERNREGELN = 'Bedingungen von bauernregeln-api.de: Einbindung erlaubt, Quellenangabe freiwillig, 10 Anfragen je Minute, keine Zusage zur Verfügbarkeit.';

	/**
	 * Note on the rights of the dialect source, as their terms of use say it.
	 */
	public const RIGHTS_INSULT = 'Bedingungen von beleidigungs-api.de: Einbindung in eigene Projekte erlaubt, geschäftliche Nutzung nicht ausdrücklich geregelt, Quellenangabe freiwillig, 10 Anfragen je Minute; keine realen Personen, keine Gruppen.';

	/**
	 * How many answers a source may give within a minute.
	 */
	public const PER_MINUTE = 10;

	/**
	 * Reads an address, for tests replaced by a callable( string $url ): array{code:int,body:string}|\WP_Error.
	 *
	 * @var callable
	 */
	private $http;

	/**
	 * Constructor.
	 *
	 * @param callable|null $http Replaces the request (tests).
	 */
	public function __construct( ?callable $http = null ) {
		$this->http = $http ?? array( self::class, 'get' );
	}

	/**
	 * The sayings a source offers now, not stored yet.
	 *
	 * @param string              $source   Id of the source.
	 * @param array<string,mixed> $settings Settings of the show.
	 * @param \DateTimeImmutable  $now      Time of the broadcast.
	 * @return Saying[]|\WP_Error
	 */
	public function fetch( string $source, array $settings, \DateTimeImmutable $now ) {
		if ( ! in_array( $source, array( self::BAUERNREGELN, self::INSULT ), true ) ) {
			return new \WP_Error( 'anh_saying_source', __( 'Unknown source of sayings.', 'autonewshost' ) );
		}
		$cached = $this->cached( $source, $now );
		if ( $cached ) {
			return $this->sayings( $source, $cached, $settings );
		}
		$url = $this->url( $source, $settings );
		if ( ! Url::allowed( $url, true ) ) {
			return new \WP_Error( 'anh_saying_address', __( 'The address of this source is not allowed.', 'autonewshost' ) );
		}
		if ( ! $this->may_ask( $source ) ) {
			return new \WP_Error( 'anh_saying_limit', __( 'This source was asked too often. The next episode asks again.', 'autonewshost' ) );
		}
		$answer = ( $this->http )( $url );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$body = (string) ( $answer['body'] ?? '' );
		if ( (int) ( $answer['code'] ?? 0 ) < 200 || (int) ( $answer['code'] ?? 0 ) > 299 || '' === trim( $body ) ) {
			return new \WP_Error( 'anh_saying_answer', __( 'This source did not answer with sayings.', 'autonewshost' ) );
		}
		$texts = self::read( $source, $body );
		if ( ! $texts ) {
			return new \WP_Error( 'anh_saying_answer', __( 'This source did not answer with sayings.', 'autonewshost' ) );
		}
		set_transient( $this->cache_key( $source, $now ), $texts, DAY_IN_SECONDS );
		return $this->sayings( $source, $texts, $settings );
	}

	/**
	 * The address of a source for these settings.
	 *
	 * @param string              $source   Id of the source.
	 * @param array<string,mixed> $settings Settings of the show.
	 */
	public function url( string $source, array $settings ): string {
		if ( self::INSULT === $source ) {
			$dialect = (string) ( $settings['dialect'] ?? 'at' );
			$style   = (string) ( $settings['style'] ?? 'humorvoll' );
			return self::HOST_INSULT . '/' . rawurlencode( $dialect ) . '/' . rawurlencode( $style ) . '/all?format=json';
		}
		return self::HOST_BAUERNREGELN . '?format=json';
	}

	/**
	 * Reads the answer of a source: JSON with one saying, a list, or plain text lines.
	 *
	 * @param string $source Id of the source.
	 * @param string $body   Answer.
	 * @return string[]
	 */
	public static function read( string $source, string $body ): array {
		$body  = trim( $body );
		$texts = array();
		$data  = json_decode( $body, true );
		if ( is_array( $data ) ) {
			foreach ( array( 'text', 'saying', 'spruch', 'insult', 'value', 'data', 'items' ) as $key ) {
				if ( isset( $data[ $key ] ) ) {
					$data = $data[ $key ];
					break;
				}
			}
			foreach ( is_array( $data ) ? $data : array( $data ) as $entry ) {
				if ( is_array( $entry ) ) {
					$entry = $entry['text'] ?? $entry['saying'] ?? $entry['spruch'] ?? '';
				}
				if ( is_string( $entry ) && '' !== trim( $entry ) ) {
					$texts[] = self::clean( $entry );
				}
			}
		} else {
			foreach ( explode( "\n", $body ) as $line ) {
				$line = self::clean( $line );
				if ( '' !== $line && '<' !== $line[0] ) {
					$texts[] = $line;
				}
			}
		}
		return array_slice( array_values( array_unique( array_filter( $texts ) ) ), 0, 300 );
	}

	/**
	 * Sayings from the texts of one source.
	 *
	 * @param string              $source   Id of the source.
	 * @param string[]            $texts    Texts.
	 * @param array<string,mixed> $settings Settings of the show.
	 * @return Saying[]
	 */
	private function sayings( string $source, array $texts, array $settings ): array {
		$kind    = self::INSULT === $source ? Saying::KIND_INSULT : Saying::KIND_BAUERNREGEL;
		$sayings = array();
		foreach ( $texts as $text ) {
			if ( ! is_string( $text ) || '' === trim( $text ) ) {
				continue;
			}
			$sayings[] = new Saying(
				0,
				$text,
				$kind,
				'de',
				self::INSULT === $source
				? sprintf(
					/* translators: %1$s: dialect, %2$s: style. */
					__( 'Dialect source beleidigungs-api.de (%1$s, %2$s)', 'autonewshost' ),
					(string) ( $settings['dialect'] ?? 'at' ),
					(string) ( $settings['style'] ?? 'humorvoll' )
				)
				: __( 'Farm rules of bauernregeln-api.de', 'autonewshost' ),
				self::INSULT === $source ? self::RIGHTS_INSULT : self::RIGHTS_BAUERNREGELN,
				$source
			);
		}
		return $sayings;
	}

	/**
	 * One line as a saying: without markup and without the surrounding quotation marks.
	 *
	 * @param string $text Line.
	 */
	private static function clean( string $text ): string {
		$text = wp_strip_all_tags( $text );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		return trim( $text, " \t\n\r\0\x0B\"„“”'»«*" );
	}

	/**
	 * What the source said today, empty if it was not asked yet.
	 *
	 * @param string             $source Id of the source.
	 * @param \DateTimeImmutable $now    Time.
	 * @return string[]
	 */
	private function cached( string $source, \DateTimeImmutable $now ): array {
		$texts = get_transient( $this->cache_key( $source, $now ) );
		return is_array( $texts ) ? array_values( array_filter( $texts, 'is_string' ) ) : array();
	}

	/**
	 * Key of the answer of one day. A source is asked at most once a day, so a show that runs
	 * several times a day always works from the same answer.
	 *
	 * @param string             $source Id of the source.
	 * @param \DateTimeImmutable $now    Time.
	 */
	private function cache_key( string $source, \DateTimeImmutable $now ): string {
		return 'anh_saying_' . $source . '_' . $now->format( 'Ymd' );
	}

	/**
	 * Whether another question is allowed within this minute.
	 * Whether another question is allowed within this minute.
	 *
	 * @param string $source Id of the source.
	 */
	private function may_ask( string $source ): bool {
		$key   = 'anh_saying_calls_' . $source;
		$calls = (int) get_transient( $key );
		if ( $calls >= self::PER_MINUTE ) {
			return false;
		}
		set_transient( $key, $calls + 1, MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * One request, with a short time to answer and without cookies.
	 *
	 * @param string $url Address.
	 * @return array{code:int,body:string}|\WP_Error
	 */
	public static function get( string $url ) {
		$answer = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 2,
				'headers'     => array( 'Accept' => 'application/json, text/plain;q=0.9' ),
				'user-agent'  => 'autonewshost/' . ( defined( 'ANH_VERSION' ) ? ANH_VERSION : '1' ),
			)
		);
		if ( is_wp_error( $answer ) ) {
			return new \WP_Error( 'anh_saying_unreachable', __( 'This source cannot be reached now.', 'autonewshost' ) );
		}
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $answer ),
			'body' => (string) wp_remote_retrieve_body( $answer ),
		);
	}
}
