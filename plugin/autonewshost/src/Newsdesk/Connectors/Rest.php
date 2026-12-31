<?php
/**
 * REST routes for the connectors (MCP servers).
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connectors;

use Autonewshost\Newsdesk\AI\Checks;
use Autonewshost\Newsdesk\Api\Rest as Api;
use Autonewshost\Newsdesk\Connections\Rest as Connections;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under autonewshost/v1/newsdesk/connectors, for administrators only. The token is
 * written, never read. POST .../{id}/tools fetches the tool list. The sign-in (OAuth) stays on the page.
 *
 * Body of POST and PATCH: label, enabled, url (own connector only), name, tools, per_day,
 * max_calls, cost_limit, run_cap, extended (fal: paid and changing tools), token (null removes it). What is missing stays as it is.
 */
final class Rest {

	private const FIELDS = array( 'url', 'name', 'tools', 'per_day', 'max_calls', 'cost_limit', 'run_cap', 'search_tool', 'fetch_tool', 'map_tool' );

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
		$one = '/connectors/(?P<id>[a-z0-9_-]+)';
		foreach ( array(
			array( '/connectors', 'GET', 'index' ),
			array( '/connectors', 'POST', 'create' ),
			array( $one, 'GET', 'show' ),
			array( $one, 'PATCH', 'update' ),
			array( $one, 'DELETE', 'delete' ),
			array( $one . '/tools', 'POST', 'fetch' ),
		) as $route ) {
			register_rest_route(
				Api::NS,
				$route[0],
				array(
					'methods'             => $route[1],
					'permission_callback' => array( Connections::class, 'allowed' ),
					'callback'            => array( self::class, $route[2] ),
				)
			);
		}
	}

	/**
	 * All connectors and the services of the catalog.
	 *
	 * @return array{connectors:array<int,array<string,mixed>>,services:array<int,array{id:string,name:string,auth:string}>}
	 */
	public static function index(): array {
		$services = array();
		foreach ( Catalog::offered() as $key => $def ) {
			$services[] = array(
				'id'   => (string) $key,
				'name' => (string) $def['name'],
				'auth' => (string) ( $def['auth'] ?? 'bearer' ),
			);
		}
		return array(
			'connectors' => array_map( array( self::class, 'item' ), Repository::all() ),
			'services'   => $services,
		);
	}

	/**
	 * One connector.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( $request ) {
		$k = Repository::get( (string) $request['id'] );
		return $k ? self::item( $k ) : self::missing();
	}

	/**
	 * Adds a connector.
	 *
	 * @param \WP_REST_Request $request Request with "service", a catalog key or "custom".
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create( $request ) {
		$body    = (array) $request->get_json_params();
		$service = sanitize_key( Connections::text( $body['service'] ?? '' ) );
		if ( 'custom' !== $service && null === Catalog::get( $service ) ) {
			return Connections::invalid( __( 'Unknown service.', 'autonewshost' ) );
		}
		return new \WP_REST_Response( self::apply( Admin::new_connector( $service ), $body ), 201 );
	}

	/**
	 * Changes a connector.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function update( $request ) {
		$k = Repository::get( (string) $request['id'] );
		return $k ? self::apply( $k, (array) $request->get_json_params() ) : self::missing();
	}

	/**
	 * Removes a connector.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array{deleted:bool}|\WP_Error
	 */
	public static function delete( $request ) {
		$id = (string) $request['id'];
		if ( ! Repository::get( $id ) ) {
			return self::missing();
		}
		Repository::delete( $id );
		Checks::forget( 'connector:' . $id );
		return array( 'deleted' => true );
	}

	/**
	 * Fetches the tools of a connector (free of charge, no model call).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error The connector with "status" of the fetch.
	 */
	public static function fetch( $request ) {
		$k = Repository::get( (string) $request['id'] );
		if ( ! $k ) {
			return self::missing();
		}
		$status = ToolList::fetch( $k );
		Admin::changed( $k->id );
		return self::item( Repository::get( $k->id ) ?? $k ) + array( 'status' => $status );
	}

	/**
	 * Saves the changes of a request.
	 *
	 * @param Connector           $k    Connector, without id for a new one.
	 * @param array<string,mixed> $body Body.
	 * @return array<string,mixed>
	 */
	private static function apply( Connector $k, array $body ): array {
		$now  = $k->to_array();
		$post = array(
			'label'       => Connections::text( $body['label'] ?? $k->label ),
			'enabled'     => ! empty( $body['enabled'] ?? $k->enabled ),
			'extended'    => ! empty( $body['extended'] ?? $k->extended ),
			'clear_token' => array_key_exists( 'token', $body ) && null === $body['token'],
			'f'           => array( 'token' => Connections::text( $body['token'] ?? '' ) ),
		);
		foreach ( self::FIELDS as $field ) {
			$post['f'][ $field ] = Connections::text( $body[ $field ] ?? $now[ $field ] );
		}
		$saved = Repository::save( Admin::apply_post( $k, $post ) );
		Checks::forget( 'connector:' . $saved->id );
		Admin::changed( $saved->id );
		if ( Admin::new_token( $k, $saved ) ) {
			ToolList::fetch( $saved );
		}
		return self::item( Repository::get( $saved->id ) ?? $saved );
	}

	/**
	 * A connector without its token.
	 *
	 * @param Connector $k Connector.
	 * @return array<string,mixed>
	 */
	public static function item( Connector $k ): array {
		$row = $k->to_array();
		unset( $row['token'] );
		return $row + array(
			'token_set' => '' !== $k->token,
			'offered'   => ToolList::of( $k )['tools'] ?? null,
			'warnings'  => Admin::warning_lines( $k ),
		);
	}

	/**
	 * Error for an unknown id.
	 */
	private static function missing(): \WP_Error {
		return new \WP_Error( 'anh_nd_not_found', __( 'Connector not found.', 'autonewshost' ), array( 'status' => 404 ) );
	}
}
