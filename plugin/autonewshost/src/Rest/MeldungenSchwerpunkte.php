<?php
/**
 * REST routes for the AI help with focus topics in the area "Meldungen".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Focus\Assistant;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Every request names one `newsroom`; checks and changes are in Newsdesk\Focus\Assistant.
 */
final class MeldungenSchwerpunkte extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$base = '/meldungen/schwerpunkte';
		$cap  = Capabilities::MANAGE_NEWSROOMS;
		return array(
			array( 'GET', $base . '/ki', $cap, 'overview' ),
			array( 'POST', $base . '/vorschlaege', $cap, 'propose' ),
			array( 'POST', $base . '/vorschlaege/(?P<key>[0-9a-f]{32})', $cap, 'decide_proposal' ),
			array( 'GET', $base . '/beitraege', $cap, 'suggestions' ),
			array( 'POST', $base . '/beitraege/(?P<id>\d+)', $cap, 'decide_post' ),
			array( 'GET', $base . '/(?P<id>\d+)/zuordnung', $cap, 'preview' ),
			array( 'POST', $base . '/(?P<id>\d+)/zuordnung', $cap, 'start' ),
			array( 'POST', $base . '/zuordnung', $cap, 'control' ),
			array( 'POST', $base . '/beschreibungen', $cap, 'describe' ),
			array( 'POST', $base . '/schalter', $cap, 'save_switches' ),
		);
	}

	/**
	 * State of proposals, check and descriptions.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function overview( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		return $error ? $error : Assistant::overview( $actor, (int) self::filter( $request, 'newsroom' ) );
	}

	/**
	 * Calls a change for the newsroom in the body and answers with the new state.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @param callable         $change  Takes newsroom id and body, returns true or an error.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function change( Actor $actor, \WP_REST_Request $request, callable $change ) {
		$input    = self::input( $request );
		$newsroom = absint( NewsroomGuard::text( $input['newsroom'] ?? '' ) );
		$error    = self::newsdesk_error();
		$result   = $error ? $error : $change( $newsroom, $input );
		return is_wp_error( $result ) ? $result : Assistant::overview( $actor, $newsroom );
	}

	/**
	 * The field `action`.
	 *
	 * @param array<string,mixed> $input Body.
	 */
	private static function action( array $input ): string {
		return sanitize_key( NewsroomGuard::text( $input['action'] ?? '' ) );
	}

	/**
	 * Asks the AI for new focus topics.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function propose( Actor $actor, \WP_REST_Request $request ) {
		return self::change( $actor, $request, static fn( int $newsroom ) => Assistant::propose( $actor, $newsroom ) );
	}

	/**
	 * Decides a proposal: `action` is accept or reject.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function decide_proposal( Actor $actor, \WP_REST_Request $request ) {
		$key = (string) $request->get_url_params()['key'];
		return self::change( $actor, $request, static fn( int $newsroom, array $input ) => Assistant::decide_proposal( $actor, $newsroom, $key, self::action( $input ) ) );
	}

	/**
	 * Posts that the AI suggests for focus topics.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function suggestions( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		$rows  = $error ? $error : Assistant::suggestions( $actor, (int) self::filter( $request, 'newsroom' ) );
		return is_wp_error( $rows ) ? $rows : self::slice( $request, $rows );
	}

	/**
	 * Decides a suggested post: `topic`, `action` is confirm or reject.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function decide_post( Actor $actor, \WP_REST_Request $request ) {
		return self::change(
			$actor,
			$request,
			static fn( int $newsroom, array $input ) => Assistant::decide_post( $actor, $newsroom, self::id( $request ), absint( NewsroomGuard::text( $input['topic'] ?? '' ) ), self::action( $input ) )
		);
	}

	/**
	 * What a check of existing posts would cover and cost: `from`, `to`, `limit`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function preview( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		return $error ? $error : Assistant::preview( $actor, (int) self::filter( $request, 'newsroom' ), self::id( $request ), $request->get_query_params() );
	}

	/**
	 * Starts a check of existing posts: `from`, `to`, `limit`.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function start( Actor $actor, \WP_REST_Request $request ) {
		return self::change( $actor, $request, static fn( int $newsroom, array $input ) => Assistant::start( $actor, $newsroom, self::id( $request ), $input ) );
	}

	/**
	 * Controls the check: `action` is cancel or resume.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function control( Actor $actor, \WP_REST_Request $request ) {
		return self::change( $actor, $request, static fn( int $newsroom, array $input ) => Assistant::control( $actor, $newsroom, self::action( $input ) ) );
	}

	/**
	 * Writes the descriptions now.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function describe( Actor $actor, \WP_REST_Request $request ) {
		return self::change( $actor, $request, static fn( int $newsroom ) => Assistant::describe( $actor, $newsroom ) );
	}

	/**
	 * Switches `proposals` and `descriptions` on or off: true or false, a missing field stays.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function save_switches( Actor $actor, \WP_REST_Request $request ) {
		return self::change( $actor, $request, static fn( int $newsroom, array $input ) => Assistant::save_switches( $actor, $newsroom, $input ) );
	}
}
