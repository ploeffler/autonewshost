<?php
/**
 * REST routes behind the button "Test Telegram", one per field that takes a chat.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Publish\Telegram\ChatTest;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * POST sends: `chat` (content of the field), `confirmed` (for a channel). DELETE takes the
 * message back: `key`. The right is the one for saving the field.
 */
final class TelegramTests extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$general  = '/telegram/test';
		$newsroom = '/redaktion/(?P<id>\d+)/telegram/test';
		$show     = '/sendungen/(?P<id>\d+)/telegram/test';
		return array(
			array( 'POST', $general, Capabilities::MANAGE_SETTINGS, 'general' ),
			array( 'DELETE', $general, Capabilities::MANAGE_SETTINGS, 'general' ),
			array( 'POST', $newsroom, Capabilities::MANAGE_DISTRIBUTION, 'newsroom' ),
			array( 'DELETE', $newsroom, Capabilities::MANAGE_DISTRIBUTION, 'newsroom' ),
			array( 'POST', $show, Capabilities::MANAGE_DISTRIBUTION, 'show' ),
			array( 'DELETE', $show, Capabilities::MANAGE_DISTRIBUTION, 'show' ),
		);
	}

	/**
	 * Default chat for all newsrooms.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function general( Actor $actor, \WP_REST_Request $request ) {
		return self::run( $actor, $request, ChatTest::GENERAL );
	}

	/**
	 * Chat of a newsroom.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function newsroom( Actor $actor, \WP_REST_Request $request ) {
		return isset( NewsroomGuard::newsrooms()[ self::id( $request ) ] ) ? self::run( $actor, $request, ChatTest::NEWSROOM ) : self::missing();
	}

	/**
	 * Chat of a show.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_DISTRIBUTION );
		return is_wp_error( $show ) ? $show : self::run( $actor, $request, ChatTest::SHOW );
	}

	/**
	 * Sends or deletes.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @param string           $place   Field.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function run( Actor $actor, \WP_REST_Request $request, string $place ) {
		$input = self::switches( self::input( $request ), array( 'confirmed' ) );
		$id    = self::id( $request );
		if ( 'DELETE' === $request->get_method() ) {
			return ChatTest::delete( $actor, $place, $id, $input['key'] ?? '' );
		}
		if ( ! is_string( $input['chat'] ?? null ) ) {
			/* translators: %s: name of a field. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The field "%s" is missing.', 'autonewshost' ), 'chat' ) ) );
		}
		return ChatTest::send( $actor, $place, $id, $input['chat'], $input['confirmed'] ?? false );
	}
}
