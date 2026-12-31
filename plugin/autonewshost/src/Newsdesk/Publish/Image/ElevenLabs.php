<?php
/**
 * ElevenLabs as an image connection, over its MCP connector (ElevenCreative). The sign-in is the one of the
 * connector (see Newsdesk\OAuth); the connection holds no key.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish\Image;

use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Driver;
use Autonewshost\Newsdesk\Connections\Quota;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\StatusStore;
use Autonewshost\Newsdesk\Connectors\Catalog;
use Autonewshost\Newsdesk\Connectors\Connector;
use Autonewshost\Newsdesk\Connectors\Repository as Connectors;
use Autonewshost\Newsdesk\Mcp\Client;
use Autonewshost\Newsdesk\OAuth\ClientFile;
use Autonewshost\Newsdesk\OAuth\Link;
use Autonewshost\Newsdesk\OAuth\Store as SignIns;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.

/**
 * Credits instead of money: before an order the plugin reads the plan (free) and asks for the price
 * (estimate only). Not enough credits or no clear answer: nothing is ordered. An order is sent once;
 * if nobody knows whether it arrived, it is never sent again.
 */
final class ElevenLabs implements Driver {

	public const DEFAULT_MODEL = 'gpt-image-2.5-sunburst';

	private const RATIO       = '16:9';
	private const PRICE_FOR   = DAY_IN_SECONDS; // How long an asked price counts.
	private const PAUSE       = HOUR_IN_SECONDS; // After the daily limit of ElevenLabs.
	private const MAX_WAIT    = 60; // Seconds to wait for the image; what takes longer is fetched later.
	private const MAX_POLL    = 10;
	private const DAILY_LIMIT = 'daily_generation_limit_reached';

	/**
	 * Adds the driver to the connection registry.
	 */
	public static function register(): void {
		add_filter(
			'anh_nd_connection_drivers',
			static function ( $drivers ) {
				$drivers[ self::id() ] = self::class;
				return $drivers;
			}
		);
	}

	/** {@inheritDoc} */
	public static function id(): string {
		return 'elevenlabs-image';
	}

	/** {@inheritDoc} */
	public static function type(): string {
		return 'image';
	}

	/** {@inheritDoc} */
	public static function label(): string {
		return 'ElevenLabs';
	}

	/** {@inheritDoc} */
	public static function fields(): array {
		return array(
			'model' => array( __( 'Model', 'autonewshost' ), 'text', self::DEFAULT_MODEL, array(), __( 'Sign in first: add the connector “ElevenLabs” under Connectors and sign in there. Each image costs credits of your ElevenLabs plan, so limit the number of calls per day.', 'autonewshost' ) ),
		);
	}

	/** {@inheritDoc} */
	public static function paid(): bool {
		return true;
	}

	/** {@inheritDoc} */
	public static function external_service(): array {
		return array(
			'name'        => 'ElevenLabs (https://api.elevenlabs.io/v1/mcp-creative)',
			'purpose'     => __( 'Makes the AI image for posts without a usable source image, if you choose it as the image service. Signed in with your ElevenLabs account.', 'autonewshost' ),
			'data'        => __( 'An image description made from the headline and section.', 'autonewshost' ),
			'terms_url'   => 'https://elevenlabs.io/terms-of-use',
			'privacy_url' => 'https://elevenlabs.io/privacy-policy',
		);
	}

	/** {@inheritDoc} */
	public static function legacy(): ?Connection {
		return null;
	}

	/**
	 * Model of a connection, limited to safe characters.
	 *
	 * @param Connection $c Connection.
	 */
	public static function model( Connection $c ): string {
		$model = (string) preg_replace( '#[^A-Za-z0-9_.\-]#', '', $c->get( 'model', self::DEFAULT_MODEL ) );
		return '' === $model ? self::DEFAULT_MODEL : $model;
	}

	/**
	 * The signed-in ElevenLabs connector, or null. One with the address of the service list comes first:
	 * another server at ElevenLabs may not offer the tools for images.
	 */
	public static function connector(): ?Connector {
		$own   = rtrim( (string) ( Catalog::get( 'elevenlabs' )['url'] ?? '' ), '/' );
		$other = null;
		foreach ( Connectors::all() as $k ) {
			if ( ! ClientFile::is_elevenlabs( $k->url ) || ! Link::linked( $k->id ) || ! SignIns::get( $k->id )['token'] ) {
				continue;
			}
			if ( rtrim( $k->url, '/' ) === $own ) {
				return $k;
			}
			$other ??= $k;
		}
		return $other;
	}

	/**
	 * Why no image can be ordered now, known without any request; null if one can be tried.
	 *
	 * @param Connection $c Connection.
	 */
	public static function blocked( Connection $c ): ?string {
		if ( ! self::connector() ) {
			return self::sign_in_text();
		}
		if ( (int) ( StatusStore::meta( $c->id )['paused_until'] ?? 0 ) > time() ) {
			return __( 'ElevenLabs reported its daily limit. The plugin tries again later.', 'autonewshost' );
		}
		return null;
	}

	/**
	 * Price per image in credits as last asked, or null.
	 *
	 * @param Connection $c Connection.
	 */
	public static function known_price( Connection $c ): ?float {
		$meta = StatusStore::meta( $c->id );
		return isset( $meta['points'], $meta['points_model'] ) && self::model( $c ) === $meta['points_model'] ? (float) $meta['points'] : null;
	}

	/**
	 * Free checks before an order: the credits left and the price of one image.
	 *
	 * @param Connection $c      Connection.
	 * @param string     $prompt Prompt.
	 * @return float Price in credits.
	 * @throws \RuntimeException When the image must not be ordered.
	 */
	public static function preflight( Connection $c, string $prompt ): float {
		$blocked = self::blocked( $c );
		if ( null !== $blocked ) {
			throw new \RuntimeException( $blocked );
		}
		$client = self::client( $c );
		$usage  = self::usage( $client );
		if ( null === $usage ) {
			throw new \RuntimeException( __( 'ElevenLabs did not tell the credits left, so nothing was ordered.', 'autonewshost' ) );
		}
		$meta  = StatusStore::meta( $c->id );
		$price = self::known_price( $c );
		if ( null === $price || time() - (int) ( $meta['points_at'] ?? 0 ) > self::PRICE_FOR ) {
			$price = self::estimate( $c, $client, $prompt );
		}
		$left = $usage['limit'] - $usage['used'];
		if ( $price > $left ) {
			/* translators: 1: credits of one image, 2: credits left, 3: date. */
			throw new \RuntimeException( sprintf( __( 'Not enough credits at ElevenLabs: an image costs %1$s, %2$s are left (new credits on %3$s). Nothing was ordered.', 'autonewshost' ), number_format_i18n( $price ), number_format_i18n( max( 0, $left ) ), self::date( $usage['reset'] ) ) );
		}
		if ( 'credits' === $c->limit_unit() && null !== $c->limit_value() && \Autonewshost\Newsdesk\Connections\Usage::today( $c )['credits'] + $price > $c->limit_value() ) {
			throw new \RuntimeException( __( 'The daily credit limit of this connection does not cover another image.', 'autonewshost' ) );
		}
		return $price;
	}

	/** {@inheritDoc} */
	public function status( Connection $c ): Status {
		if ( ! self::connector() ) {
			return new Status( Status::NOT_CONFIGURED, null, false, null, null, null, self::sign_in_text(), time(), null, time() );
		}
		$start = microtime( true );
		try {
			$client = self::client( $c );
			$names  = array_map( static fn( $tool ): string => $tool->name, $client->list_tools() );
			foreach ( array( 'account_get_usage', 'creative_generate_image', 'creative_get_flow_run_status' ) as $need ) {
				if ( ! in_array( $need, $names, true ) ) {
					/* translators: 1: name of a tool, 2: name of the connector, 3: server address. */
					throw new \RuntimeException( sprintf( __( 'The ElevenLabs connector does not offer the tool “%1$s” (connector “%2$s” at %3$s).', 'autonewshost' ), $need, (string) self::connector()?->label, (string) self::connector()?->url ) );
				}
			}
			$usage = self::usage( $client );
		} catch ( \Throwable $e ) {
			return new Status( Status::ERROR, null, null, null, null, null, Secrets::mask( $e->getMessage(), $c ), time(), null, time() );
		}
		if ( null === $usage ) {
			return new Status( Status::ERROR, true, true, null, self::model( $c ), null, __( 'ElevenLabs did not tell the credits left, so nothing is ordered.', 'autonewshost' ), time(), null, time() );
		}
		$price = self::known_price( $c );
		/* translators: 1: name of the plan, 2: date. */
		$account = sprintf( __( 'Plan %1$s, new credits on %2$s', 'autonewshost' ), $usage['tier'], self::date( $usage['reset'] ) );
		if ( null !== $price ) {
			/* translators: %s: credits. */
			$account .= '. ' . sprintf( __( '%s credits per image, taken from the plan', 'autonewshost' ), number_format_i18n( $price ) );
		}
		return new Status( Status::OK, true, true, $account, self::model( $c ), new Quota( Quota::PERCENT, $usage['used'], $usage['limit'], Quota::CREDITS, 'provider' ), null, null, (int) round( ( microtime( true ) - $start ) * 1000 ), time() );
	}

	/**
	 * Orders one image, once, and waits for it a while.
	 *
	 * @param Connection $c      Connection.
	 * @param string     $prompt Prompt.
	 * @return array{model:string,url?:string,pending?:array<string,mixed>} `pending` if it is still being made.
	 * @throws UnclearOrder When nobody knows whether ElevenLabs took the order.
	 * @throws \RuntimeException When it did not, or the image failed.
	 */
	public static function generate( Connection $c, string $prompt ): array {
		$client = self::client( $c );
		$client->initialize(); // Fails here, not in the order: then nothing was sent.
		try {
			$answer = $client->call_tool( 'creative_generate_image', self::order_input( $c, $prompt ) );
		} catch ( AiException $e ) {
			throw new UnclearOrder( $e->getMessage() );
		}
		if ( $answer['error'] ) {
			self::refused( $c, $answer['text'] );
		}
		$data  = self::decode( $answer['text'] );
		$order = array(
			'flow_id'     => (string) self::find( $data, 'flow_id' ),
			'session_ids' => array_values( array_filter( array_map( 'strval', (array) self::find( $data, 'session_ids' ) ) ) ),
			'connection'  => $c->id,
			'model'       => self::model( $c ),
			'at'          => time(),
		);
		if ( '' === $order['flow_id'] || ! $order['session_ids'] ) {
			throw new UnclearOrder( 'ElevenLabs: ' . __( 'The answer to the order cannot be read.', 'autonewshost' ) );
		}
		StatusStore::record_meta( $c->id, array( 'flow_id' => $order['flow_id'] ) );
		$deadline = time() + (int) apply_filters( 'anh_nd_elevenlabs_wait', self::MAX_WAIT );
		$wait     = (int) self::find( $data, 'poll_after_seconds' );
		while ( time() < $deadline ) {
			sleep( max( 2, min( self::MAX_POLL, $wait ) ) );
			try {
				$state = self::state( $client, $order );
			} catch ( AiException $e ) {
				break; // Fetched later.
			}
			if ( null !== $state['url'] ) {
				return array(
					'url'   => $state['url'],
					'model' => $order['model'],
				);
			}
			$wait = $state['wait'];
		}
		return array(
			'pending' => $order,
			'model'   => $order['model'],
		);
	}

	/**
	 * Asks once for an order placed earlier. Free.
	 *
	 * @param Connection          $c     Connection.
	 * @param array<string,mixed> $order Order as returned by generate().
	 * @return string|null Address of the finished image, null while it is being made.
	 * @throws \RuntimeException When it failed or cannot be asked.
	 */
	public static function fetch( Connection $c, array $order ): ?string {
		return self::state( self::client( $c ), $order )['url'];
	}

	/**
	 * State of an order.
	 *
	 * @param Client              $client Client.
	 * @param array<string,mixed> $order  Order.
	 * @return array{url:?string,wait:int}
	 * @throws \RuntimeException When the image failed.
	 */
	private static function state( Client $client, array $order ): array {
		$answer = $client->call_tool(
			'creative_get_flow_run_status',
			array(
				'flow_id'     => (string) $order['flow_id'],
				'session_ids' => (array) $order['session_ids'],
			)
		);
		$data   = self::decode( $answer['text'] );
		if ( $answer['error'] || self::find( $data, 'has_failures' ) ) {
			throw new \RuntimeException( __( 'ElevenLabs could not make the image.', 'autonewshost' ) );
		}
		$url = self::find( $data, 'all_completed' ) ? self::first_link( self::find( $data, 'generation_links' ) ) : null;
		if ( '' === $url ) {
			throw new \RuntimeException( __( 'The image service returned no usable image.', 'autonewshost' ) );
		}
		return array(
			'url'  => $url,
			'wait' => (int) self::find( $data, 'poll_after_seconds' ),
		);
	}

	/**
	 * Price of one image in credits, asked without ordering.
	 *
	 * @param Connection $c      Connection.
	 * @param Client     $client Client.
	 * @param string     $prompt Prompt.
	 * @throws \RuntimeException When there is no clear price.
	 */
	private static function estimate( Connection $c, Client $client, string $prompt ): float {
		$input  = array( 'estimate_only' => true ) + self::order_input( $c, $prompt );
		$answer = $client->call_tool( 'creative_generate_image', $input );
		if ( $answer['error'] && isset( $input['flow_id'] ) ) {
			// The remembered canvas may be gone; asking again costs nothing.
			StatusStore::record_meta( $c->id, array( 'flow_id' => '' ) );
			unset( $input['flow_id'] );
			$answer = $client->call_tool( 'creative_generate_image', $input );
		}
		if ( $answer['error'] ) {
			self::refused( $c, $answer['text'] );
		}
		$data  = self::decode( $answer['text'] );
		$price = null;
		foreach ( array( 'estimated_credits', 'total_credits', 'credit_cost', 'credits', 'cost' ) as $name ) {
			$found = self::find( $data, $name );
			if ( is_numeric( $found ) && $found >= 0 ) {
				$price = (float) $found;
				break;
			}
		}
		if ( null === $price ) {
			throw new \RuntimeException( __( 'ElevenLabs did not tell the price of an image, so nothing was ordered.', 'autonewshost' ) );
		}
		$flow = (string) self::find( $data, 'flow_id' );
		StatusStore::record_meta(
			$c->id,
			array(
				'points'       => $price,
				'points_model' => self::model( $c ),
				'points_at'    => time(),
			) + ( '' !== $flow ? array( 'flow_id' => $flow ) : array() )
		);
		return $price;
	}

	/**
	 * Arguments of an order.
	 *
	 * @param Connection $c      Connection.
	 * @param string     $prompt Prompt.
	 * @return array<string,mixed>
	 */
	private static function order_input( Connection $c, string $prompt ): array {
		$model      = self::model( $c );
		$parameters = array( 'aspect_ratio' => self::RATIO );
		if ( str_starts_with( $model, 'gpt-image' ) ) {
			$parameters['quality'] = 'low'; // As at OpenAI: enough for a marked illustration, and cheaper.
		}
		$input = array(
			'prompt'            => $prompt,
			'model_id'          => $model,
			'generations_count' => 1,
			'model_parameters'  => $parameters,
		);
		$flow  = (string) ( StatusStore::meta( $c->id )['flow_id'] ?? '' );
		return '' === $flow ? $input : $input + array( 'flow_id' => $flow );
	}

	/**
	 * A refusal of the service: nothing was ordered.
	 *
	 * @param Connection $c    Connection.
	 * @param string     $text Text of the tool.
	 * @return never
	 * @throws \RuntimeException Always.
	 */
	private static function refused( Connection $c, string $text ): void {
		if ( str_contains( $text, self::DAILY_LIMIT ) ) {
			StatusStore::record_meta( $c->id, array( 'paused_until' => time() + self::PAUSE ) );
			throw new \RuntimeException( __( 'ElevenLabs reported its daily limit. The plugin tries again later.', 'autonewshost' ) );
		}
		StatusStore::record_meta( $c->id, array( 'flow_id' => '' ) );
		throw new \RuntimeException( 'ElevenLabs: ' . mb_substr( $text, 0, 200 ) );
	}

	/**
	 * Client with the current access token of the connector.
	 *
	 * @param Connection $c Connection.
	 * @throws \RuntimeException When the sign-in is gone.
	 */
	private static function client( Connection $c ): Client {
		$k     = self::connector();
		$token = $k ? Link::resolve( $k )->token : '';
		if ( '' === $token ) {
			throw new \RuntimeException( self::sign_in_text() );
		}
		return Client::for_server( $k->url, $token, 30 );
	}

	/**
	 * Plan and credits of the account (free), or null without a clear answer.
	 *
	 * @param Client $client Client.
	 * @return array{tier:string,used:float,limit:float,reset:int}|null
	 */
	private static function usage( Client $client ): ?array {
		$answer = $client->call_tool( 'account_get_usage' );
		$data   = self::decode( $answer['text'] );
		$used   = self::find( $data, 'character_count' );
		$limit  = self::find( $data, 'character_limit' );
		if ( $answer['error'] || ! is_numeric( $used ) || ! is_numeric( $limit ) ) {
			return null;
		}
		return array(
			'tier'  => sanitize_text_field( (string) self::find( $data, 'tier' ) ),
			'used'  => (float) $used,
			'limit' => (float) $limit,
			'reset' => (int) self::find( $data, 'next_character_count_reset_unix' ),
		);
	}

	/**
	 * The JSON a tool answered with.
	 *
	 * @param string $text Text.
	 * @return array<mixed>
	 */
	private static function decode( string $text ): array {
		$data = json_decode( $text, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * The first value under a name, at any depth.
	 *
	 * @param array<mixed> $data Data.
	 * @param string       $name Name.
	 * @return mixed Null if there is none.
	 */
	private static function find( array $data, string $name ) {
		if ( array_key_exists( $name, $data ) ) {
			return $data[ $name ];
		}
		foreach ( $data as $value ) {
			if ( is_array( $value ) ) {
				$found = self::find( $value, $name );
				if ( null !== $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * The first https address in the links of a result.
	 *
	 * @param mixed $links Text, list or objects.
	 */
	private static function first_link( $links ): string {
		foreach ( (array) $links as $value ) {
			$url = is_array( $value ) ? self::first_link( $value ) : (string) $value;
			if ( str_starts_with( $url, 'https://' ) ) {
				return $url;
			}
		}
		return '';
	}

	/**
	 * Note for a missing or expired sign-in.
	 */
	private static function sign_in_text(): string {
		return __( 'Not signed in at ElevenLabs, or the sign-in has expired. Sign in under Connectors.', 'autonewshost' );
	}

	/**
	 * A time as date of the site.
	 *
	 * @param int $time Unix time.
	 */
	private static function date( int $time ): string {
		return $time > 0 ? (string) wp_date( (string) get_option( 'date_format', 'Y-m-d' ), $time ) : '?';
	}
}
