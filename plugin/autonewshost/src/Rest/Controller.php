<?php
/**
 * Base of the controllers: registers routes, checks who asks, and turns errors of the service
 * classes into HTTP answers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Newsdesk\Publish\Desk;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsletter\Editions;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Publish\Telegram\ChatTest;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * The route asks for a right in any newsroom; the service class checks the newsroom of the
 * object. Requests with the login cookie need the REST nonce, WordPress checks it.
 *
 * Lists answer with an array and the headers X-WP-Total and X-WP-TotalPages. A change may
 * leave out fields that stay as they are.
 */
abstract class Controller {

	public const BASE = 'autonewshost/v1';

	public const MISSING     = 'anh_not_found';
	public const UNAVAILABLE = 'anh_unavailable';

	/**
	 * HTTP status by error code; everything else is a mistake in the input (400).
	 */
	private const STATUS = array(
		NewsroomGuard::FORBIDDEN => 403,
		self::MISSING            => 404,
		Desk::MISSING            => 404,
		'anh_approval_missing'   => 404,
		Desk::CONFLICT           => 409,
		Feeds::DUPLICATE         => 409,
		'anh_approval_stale'     => 409,
		'anh_approval_blocked'   => 409,
		'anh_partner_decided'    => 409,
		'anh_reel_not_released'  => 409,
		'anh_send_unclear'       => 409,
		Editions::STALE          => 409,
		ChatTest::LIMITED        => 429,
		self::UNAVAILABLE        => 503,
	);

	/**
	 * Routes of the area: method, path, capability, method of this class.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	abstract public static function routes(): array;

	/**
	 * Registers the routes.
	 */
	public static function register_routes(): void {
		foreach ( static::routes() as list( $method, $path, $cap, $callback ) ) {
			register_rest_route(
				self::BASE,
				$path,
				array(
					'methods'             => $method,
					'permission_callback' => static fn() => self::permit( $cap ),
					'callback'            => static fn( \WP_REST_Request $request ) => self::answer( array( static::class, $callback ), $request ),
				)
			);
		}
	}

	/**
	 * Whether the logged-in person holds a right in at least one newsroom.
	 *
	 * @param string $cap Capability.
	 * @return true|\WP_Error
	 */
	private static function permit( string $cap ) {
		$actor = self::actor();
		if ( $actor && self::newsrooms( $actor, $cap ) ) {
			return true;
		}
		// The first newsroom of a new site is created by an administrator.
		if ( $actor && user_can( $actor->user_id, 'manage_options' ) && Matrix::allowed( $actor, $cap, null ) ) {
			return true;
		}
		return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * The logged-in person; null for visitors and service accounts.
	 */
	private static function actor(): ?Actor {
		try {
			return Actor::real( get_current_user_id() );
		} catch ( \InvalidArgumentException $error ) {
			return null;
		}
	}

	/**
	 * Calls the method of a route.
	 *
	 * @param callable         $callback Takes actor and request.
	 * @param \WP_REST_Request $request  Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function answer( callable $callback, \WP_REST_Request $request ) {
		$result = $callback( self::actor(), $request );
		if ( ! is_wp_error( $result ) ) {
			return rest_ensure_response( $result );
		}
		$code   = (string) $result->get_error_code();
		$errors = $result->get_error_data();
		$data   = array( 'status' => self::STATUS[ $code ] ?? 400 );
		if ( NewsroomGuard::INVALID === $code && is_array( $errors ) ) {
			$data['errors'] = array_values( $errors );
		}
		return new \WP_Error( $code, $result->get_error_message(), $data );
	}

	/**
	 * Newsrooms in which the actor holds a right, deactivated ones included.
	 *
	 * @param Actor  $actor Who asks.
	 * @param string $cap   Capability.
	 * @return array<int,array{id:int,name:string,active:bool}> By id.
	 */
	protected static function newsrooms( Actor $actor, string $cap = Capabilities::VIEW ): array {
		return array_filter( NewsroomGuard::newsrooms(), static fn( int $id ): bool => Matrix::allowed( $actor, $cap, $id ), ARRAY_FILTER_USE_KEY );
	}

	/**
	 * Shows in newsrooms where the actor holds a right, deactivated ones included.
	 *
	 * @param Actor  $actor Who asks.
	 * @param string $cap   Capability.
	 * @return array<int,array<string,mixed>> Id => template plus `active`.
	 */
	protected static function shows( Actor $actor, string $cap = Capabilities::VIEW ): array {
		$shows = array();
		foreach ( get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		) as $post ) {
			$show = Template::get( (int) $post->ID );
			if ( $show && Matrix::allowed( $actor, $cap, (int) $show['newsroom_id'] ) ) {
				$shows[ (int) $post->ID ] = array( 'active' => 'publish' === $post->post_status ) + $show;
			}
		}
		return $shows;
	}

	/**
	 * A number from the path, which the body cannot overrule.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $name    Name in the path.
	 */
	protected static function id( \WP_REST_Request $request, string $name = 'id' ): int {
		return absint( $request->get_url_params()[ $name ] ?? 0 );
	}

	/**
	 * What was sent in the body, unslashed and not yet sanitised.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>
	 */
	protected static function input( \WP_REST_Request $request ): array {
		$json = $request->get_json_params();
		return is_array( $json ) ? $json : (array) $request->get_body_params();
	}

	/**
	 * Turns switches such as "false" or "0" into bool, so that the service classes read them right.
	 *
	 * @param array<string,mixed> $input Fields.
	 * @param string[]            $names Switches.
	 * @return array<string,mixed>
	 */
	protected static function switches( array $input, array $names ): array {
		foreach ( array_intersect( $names, array_keys( $input ) ) as $name ) {
			$input[ $name ] = filter_var( $input[ $name ], FILTER_VALIDATE_BOOLEAN );
		}
		return $input;
	}

	/**
	 * The field `active`, which must be there.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	protected static function active( \WP_REST_Request $request ) {
		$active = filter_var( self::input( $request )['active'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		return null === $active || ! isset( self::input( $request )['active'] )
			? NewsroomGuard::invalid( array( __( 'The field "active" must be true or false.', 'autonewshost' ) ) )
			: $active;
	}

	/**
	 * A show in a newsroom where the actor holds a right.
	 *
	 * @param Actor  $actor Who asks.
	 * @param int    $id    Show id.
	 * @param string $cap   Capability.
	 * @return array<string,mixed>|\WP_Error Template plus `active`.
	 */
	protected static function show_for( Actor $actor, int $id, string $cap = Capabilities::VIEW ) {
		$show = Template::get( $id );
		if ( ! $show ) {
			return self::missing();
		}
		$denied = NewsroomGuard::deny( $actor, $cap, (int) $show['newsroom_id'] );
		return $denied ? $denied : array( 'active' => 'publish' === get_post_status( $id ) ) + $show;
	}

	/**
	 * A sanitised filter of a list.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $name    Query argument.
	 */
	protected static function filter( \WP_REST_Request $request, string $name ): string {
		return sanitize_text_field( NewsroomGuard::text( $request->get_query_params()[ $name ] ?? '' ) );
	}

	/**
	 * Page asked for: rows per page and rows to leave out.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array{0:int,1:int}
	 */
	protected static function paging( \WP_REST_Request $request ): array {
		$per_page = (int) self::filter( $request, 'per_page' );
		$per_page = min( 100, $per_page > 0 ? $per_page : 20 );
		return array( $per_page, ( min( 100000, max( 1, (int) self::filter( $request, 'page' ) ) ) - 1 ) * $per_page );
	}

	/**
	 * One page of a list.
	 *
	 * @param \WP_REST_Request     $request Request.
	 * @param array<int|string,mixed> $items   Rows of this page.
	 * @param int                  $total   Rows in all.
	 */
	protected static function page( \WP_REST_Request $request, array $items, int $total ): \WP_REST_Response {
		$response = new \WP_REST_Response( array_values( $items ) );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $total / self::paging( $request )[0] ) );
		return $response;
	}

	/**
	 * One page of a list that is complete in memory.
	 *
	 * @param \WP_REST_Request        $request Request.
	 * @param array<int|string,mixed> $items   All rows.
	 * @param callable|null           $format  Turns one row into its answer.
	 */
	protected static function slice( \WP_REST_Request $request, array $items, ?callable $format = null ): \WP_REST_Response {
		list( $limit, $offset ) = self::paging( $request );
		$rows                   = array_slice( array_values( $items ), $offset, $limit );
		return self::page( $request, $format ? array_map( $format, $rows ) : $rows, count( $items ) );
	}

	/**
	 * Error for an object that does not exist.
	 */
	protected static function missing(): \WP_Error {
		return new \WP_Error( self::MISSING, __( 'Not found.', 'autonewshost' ) );
	}

	/**
	 * Error for an object of a newsroom the actor does not belong to.
	 */
	protected static function forbidden(): \WP_Error {
		return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
	}

	/**
	 * Error while the newsdesk rests, because Cross-Source Fact Check is active or its data has
	 * not been taken over yet, else null.
	 */
	protected static function newsdesk_error(): ?\WP_Error {
		if ( Newsdesk::running() && Feeds::ready() ) {
			return null;
		}
		return new \WP_Error( self::UNAVAILABLE, __( 'The newsdesk is not running on this site.', 'autonewshost' ) );
	}

	/**
	 * Which of several rights the actor holds in a newsroom, for the buttons of the workspace.
	 *
	 * @param Actor                $actor    Who asks.
	 * @param int                  $newsroom Newsroom id.
	 * @param array<string,string> $caps     Name => capability.
	 * @return array<string,bool>
	 */
	protected static function can( Actor $actor, int $newsroom, array $caps ): array {
		return array_map( static fn( string $cap ): bool => Matrix::allowed( $actor, $cap, $newsroom ), $caps );
	}
}
