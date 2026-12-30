<?php
/**
 * REST routes behind the buttons "Test Telegram" and "Search channels", for each field that takes a chat.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Publish\Telegram\ChatSearch;
use Autonewshost\Publish\Telegram\ChatTest;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * `test`: POST sends: `chat` (content of the field), `confirmed` (for a channel). DELETE takes
 * the message back: `key`. `chats`: POST searches the channels of the bot, without a body.
 * The right is the one for saving the field.
 */
final class TelegramTests extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$general  = '/telegram/';
		$newsroom = '/redaktion/(?P<id>\d+)/telegram/';
		$show     = '/sendungen/(?P<id>\d+)/telegram/';
		return array(
			array( 'POST', $general . 'test', Capabilities::MANAGE_SETTINGS, 'general' ),
			array( 'DELETE', $general . 'test', Capabilities::MANAGE_SETTINGS, 'general' ),
			array( 'POST', $general . 'chats', Capabilities::MANAGE_SETTINGS, 'general' ),
			array( 'POST', $newsroom . 'test', Capabilities::MANAGE_DISTRIBUTION, 'newsroom' ),
			array( 'DELETE', $newsroom . 'test', Capabilities::MANAGE_DISTRIBUTION, 'newsroom' ),
			array( 'POST', $newsroom . 'chats', Capabilities::MANAGE_DISTRIBUTION, 'newsroom' ),
			array( 'POST', $show . 'test', Capabilities::MANAGE_DISTRIBUTION, 'show' ),
			array( 'DELETE', $show . 'test', Capabilities::MANAGE_DISTRIBUTION, 'show' ),
			array( 'POST', $show . 'chats', Capabilities::MANAGE_DISTRIBUTION, 'show' ),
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
	 * Searches, sends or deletes.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @param string           $place   Field.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function run( Actor $actor, \WP_REST_Request $request, string $place ) {
		$id = self::id( $request );
		if ( str_ends_with( $request->get_route(), '/chats' ) ) {
			return ChatSearch::find( $actor, $place, $id );
		}
		$input = self::switches( self::input( $request ), array( 'confirmed' ) );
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
