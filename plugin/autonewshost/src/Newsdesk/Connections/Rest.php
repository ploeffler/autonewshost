<?php
/**
 * REST routes for the connections.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connections;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\AI\Checks;
use Autonewshost\Newsdesk\Api\Rest as Api;
use Autonewshost\Newsdesk\Connectors\Repository as Connectors;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under autonewshost/v1/newsdesk/connections, for administrators only. Secrets are
 * written, never read: an answer only says whether one is stored.
 *
 * Body of POST and PATCH: label, enabled, order, settings (field => value, null removes it),
 * limit (calls, amount, unit, currency), connectors (ids), newsrooms (ids, null for all; only
 * for drivers with per_newsroom). What is missing stays as it is.
 */
final class Rest {

	/**
	 * Hooks the routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * The routes.
	 */
	public static function routes(): void {
		$one = '/connections/(?P<id>[a-z0-9_-]+)';
		self::route( '/connections', 'GET', array( self::class, 'index' ) );
		self::route( '/connections', 'POST', array( self::class, 'create' ) );
		self::route( $one, 'GET', array( self::class, 'show' ) );
		self::route( $one, 'PATCH', array( self::class, 'update' ) );
		self::route( $one, 'DELETE', array( self::class, 'delete' ) );
		self::route( $one . '/check', 'POST', array( self::class, 'check' ) );
	}

	/**
	 * Adds a route.
	 *
	 * @param string   $path     Path.
	 * @param string   $method   HTTP method.
	 * @param callable $callback Callback.
	 */
	private static function route( string $path, string $method, callable $callback ): void {
		register_rest_route(
			Api::NS,
			$path,
			array(
				'methods'             => $method,
				'permission_callback' => array( self::class, 'allowed' ),
				'callback'            => $callback,
			)
		);
	}

	/**
	 * Credentials are for administrators. Not filterable, unlike the rest of the interface.
	 */
	public static function allowed(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * All connections and the kinds that can be added.
	 *
	 * @return array{connections:array<int,array<string,mixed>>,drivers:array<int,array<string,mixed>>}
	 */
	public static function index(): array {
		$drivers = array();
		foreach ( Repository::drivers() as $id => $class ) {
			$fields = array();
			foreach ( $class::fields() as $key => $spec ) {
				$fields[] = array(
					'key'     => (string) $key,
					'label'   => (string) $spec[0],
					'type'    => (string) $spec[1],
					'default' => (string) $spec[2],
					'options' => (object) ( $spec[3] ?? array() ),
					'help'    => (string) ( $spec[4] ?? '' ),
				);
			}
			$drivers[] = array(
				'id'           => (string) $id,
				'type'         => $class::type(),
				'label'        => $class::label(),
				'paid'         => $class::paid(),
				'has_limit'    => ! Services::is_service( (string) $id ),
				'can_add'      => ! Services::taken( (string) $id ),
				'per_newsroom' => Services::per_newsroom( (string) $id ),
				'fields'       => $fields,
			);
		}
		return array(
			'connections' => array_map( array( self::class, 'item' ), Repository::all() ),
			'drivers'     => $drivers,
		);
	}

	/**
	 * One connection.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( $request ) {
		$c = Repository::get( (string) $request['id'] );
		return $c ? self::item( $c ) : self::missing();
	}

	/**
	 * Adds a connection.
	 *
	 * @param \WP_REST_Request $request Request with "driver".
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create( $request ) {
		$body   = (array) $request->get_json_params();
		$driver = sanitize_key( self::text( $body['driver'] ?? '' ) );
		$c      = Editor::create( $driver );
		if ( ! $c ) {
			return self::invalid( __( 'Unknown kind of connection.', 'autonewshost' ) );
		}
		if ( Services::taken( $driver ) ) {
			return new \WP_Error( 'anh_nd_exists', __( 'There is already a connection of this kind.', 'autonewshost' ), array( 'status' => 409 ) );
		}
		$answer = self::apply( $c, $body );
		return is_wp_error( $answer ) ? $answer : new \WP_REST_Response( $answer, 201 );
	}

	/**
	 * Changes a connection.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function update( $request ) {
		$c = Repository::get( (string) $request['id'] );
		return $c ? self::apply( $c, (array) $request->get_json_params() ) : self::missing();
	}

	/**
	 * Removes a connection.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array{deleted:bool}|\WP_Error
	 */
	public static function delete( $request ) {
		$id = (string) $request['id'];
		if ( ! Repository::get( $id ) ) {
			return self::missing();
		}
		Checks::forget( $id );
		Repository::delete( $id );
		return array( 'deleted' => true );
	}

	/**
	 * Runs the free check.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function check( $request ) {
		$c = Repository::get( (string) $request['id'] );
		if ( ! $c ) {
			return self::missing();
		}
		Editor::check( $c, true );
		return self::item( $c );
	}

	/**
	 * Saves the changes of a request. "messages" names what was not saved as sent.
	 *
	 * @param Connection          $c    Connection, without id for a new one.
	 * @param array<string,mixed> $body Body.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function apply( Connection $c, array $body ) {
		$class = Repository::drivers()[ $c->driver ] ?? null;
		if ( ! $class ) {
			return self::invalid( __( 'Unknown kind of connection.', 'autonewshost' ) );
		}
		$fields = $class::fields();
		$post   = array(
			'label'          => self::text( $body['label'] ?? $c->label ),
			'enabled'        => ! empty( $body['enabled'] ?? $c->enabled ),
			'order'          => (int) self::text( $body['order'] ?? $c->order ),
			'f'              => array(),
			'clear'          => array(),
			'limit_calls'    => $c->limit_calls,
			'limit_amount'   => $c->limit_amount['amount'] ?? '',
			'limit_unit'     => $c->limit_amount['unit'] ?? Quota::USD,
			'limit_currency' => $c->limit_amount['currency'] ?? Currency::code(),
			'connectors'     => is_array( $body['connectors'] ?? null ) ? $body['connectors'] : Connectors::assigned_ids( $c ),
		);
		foreach ( $fields as $key => $spec ) {
			if ( 'password' !== $spec[1] ) {
				$post['f'][ $key ] = $c->get( (string) $key );
			}
		}
		foreach ( is_array( $body['settings'] ?? null ) ? $body['settings'] : array() as $key => $value ) {
			if ( ! isset( $fields[ $key ] ) ) {
				/* translators: %s: name of a setting. */
				return self::invalid( sprintf( __( 'Unknown setting: %s', 'autonewshost' ), sanitize_key( (string) $key ) ) );
			}
			$post['f'][ $key ]     = self::text( $value );
			$post['clear'][ $key ] = null === $value;
		}
		if ( array_key_exists( 'newsrooms', $body ) ) {
			$rooms = $body['newsrooms'];
			if ( ! Services::per_newsroom( $c->driver ) ? null !== $rooms : ! self::known_newsrooms( $rooms ) ) {
				return self::invalid( __( 'Unknown newsroom, or this kind of connection always applies to all.', 'autonewshost' ) );
			}
			$post['scope']     = null === $rooms ? 'all' : 'some';
			$post['newsrooms'] = $rooms;
		}
		$limit = is_array( $body['limit'] ?? null ) ? $body['limit'] : array();
		foreach ( array( 'calls', 'amount', 'unit', 'currency' ) as $key ) {
			if ( array_key_exists( $key, $limit ) ) {
				$post[ 'limit_' . $key ] = self::text( $limit[ $key ] );
			}
		}
		$after = Editor::apply( $c, $post );
		if ( ! $limit ) { // Only a limit in the request confirms one taken over.
			$after = $after->with( array( 'limit_adopted' => $c->limit_adopted ) );
		}
		$conflict = Services::conflict( $after );
		if ( null !== $conflict ) {
			return new \WP_Error( 'anh_nd_exists', $conflict, array( 'status' => 409 ) );
		}
		$messages = Editor::problems( $c, $after, $post );
		$saved    = Repository::save( $after );
		StatusStore::forget( $saved->id );
		return self::item( Repository::get( $saved->id ) ?? $saved ) + array( 'messages' => $messages );
	}

	/**
	 * Whether a value is null (all newsrooms) or a list of ids of newsrooms.
	 *
	 * @param mixed $rooms Value of a request.
	 */
	private static function known_newsrooms( $rooms ): bool {
		if ( null === $rooms ) {
			return true;
		}
		return is_array( $rooms ) && array_filter( $rooms, 'is_int' ) === $rooms && ! array_diff( $rooms, array_keys( NewsroomGuard::newsrooms() ) );
	}

	/**
	 * A connection without its secrets.
	 *
	 * @param Connection $c Connection.
	 * @return array<string,mixed>
	 */
	public static function item( Connection $c ): array {
		$class    = Repository::drivers()[ $c->driver ] ?? null;
		$settings = array();
		$secrets  = array();
		foreach ( $class ? $class::fields() : array() as $key => $spec ) {
			if ( 'password' === $spec[1] ) {
				$secrets[ $key ] = '' !== $c->get( (string) $key );
			} else {
				$settings[ $key ] = $c->get( (string) $key );
			}
		}
		$status = StatusStore::get( $c->id );
		return array(
			'id'         => $c->id,
			'driver'     => $c->driver,
			'type'       => $class ? $class::type() : '',
			'label'      => $c->label,
			'enabled'    => $c->enabled,
			'order'      => $c->order,
			'settings'   => (object) $settings,
			'secrets'    => (object) $secrets,
			'connectors' => Connectors::assigned_ids( $c ),
			'newsrooms'  => $c->newsrooms,
			'limit'      => array(
				'calls'    => $c->limit_calls,
				'amount'   => isset( $c->limit_amount['amount'] ) ? (float) $c->limit_amount['amount'] : null,
				'unit'     => $c->limit_unit(),
				'currency' => $c->limit_amount['currency'] ?? null,
				'adopted'  => $c->limit_adopted,
			),
			'status'     => array(
				'state'      => $status ? $status->state : Status::UNCHECKED,
				'account'    => $status ? $status->account : null,
				'model'      => $status ? $status->model : null,
				'latency_ms' => $status ? $status->latency_ms : null,
				'error'      => $status && null !== $status->error ? Secrets::mask( $status->error, $c ) : null,
				'checked_at' => $status ? $status->checked_at : 0,
			),
		);
	}

	/**
	 * A value as text; lists and objects count as empty.
	 *
	 * @param mixed $value Value.
	 */
	public static function text( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Error for a bad request.
	 *
	 * @param string $message Message.
	 */
	public static function invalid( string $message ): \WP_Error {
		return new \WP_Error( 'anh_nd_invalid', $message, array( 'status' => 400 ) );
	}

	/**
	 * Error for an unknown id.
	 */
	private static function missing(): \WP_Error {
		return new \WP_Error( 'anh_nd_not_found', __( 'Connection not found.', 'autonewshost' ), array( 'status' => 404 ) );
	}
}
