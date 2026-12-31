<?php
/**
 * REST routes for the clip of a single story.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Clip\Actions;
use Autonewshost\Clip\Files;
use Autonewshost\Clip\Settings;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Publish\Desk;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Video\Stream;

defined( 'ABSPATH' ) || exit;

/**
 * Looking needs the right to see the newsroom, making a clip the right to manage media, the
 * choices of the newsroom the right to manage newsrooms. Nothing here publishes anything.
 */
final class Meldungsclip extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$room = '/redaktion/(?P<newsroom>\d+)';
		$clip = $room . '/meldungen/(?P<id>\d+)/clip';
		return array(
			array( 'GET', $room . '/clip', Capabilities::VIEW, 'settings' ),
			array( 'POST', $room . '/clip', Capabilities::MANAGE_NEWSROOMS, 'save' ),
			array( 'GET', $clip, Capabilities::VIEW, 'show' ),
			array( 'POST', $clip . '/text', Capabilities::MANAGE_MEDIA, 'write' ),
			array( 'POST', $clip . '/sprechtext', Capabilities::MANAGE_MEDIA, 'change' ),
			array( 'POST', $clip . '/bestellen', Capabilities::MANAGE_MEDIA, 'order' ),
			array( 'GET', $clip . '/datei', Capabilities::VIEW, 'video' ),
			array( 'GET', $clip . '/untertitel', Capabilities::VIEW, 'subtitles' ),
		);
	}

	/**
	 * Choices of the newsroom.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function settings( Actor $actor, \WP_REST_Request $request ) {
		$newsroom = self::newsroom( $actor, $request, Capabilities::VIEW );
		return is_wp_error( $newsroom ) ? $newsroom : Settings::get( $newsroom );
	}

	/**
	 * Stores person, studio, format, seconds and daily_usd; what is left out stays.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function save( Actor $actor, \WP_REST_Request $request ) {
		$newsroom = self::newsroom( $actor, $request, Capabilities::MANAGE_NEWSROOMS );
		if ( is_wp_error( $newsroom ) ) {
			return $newsroom;
		}
		$saved = Settings::save( $newsroom, self::input( $request ) );
		if ( true !== $saved ) {
			return NewsroomGuard::invalid( $saved );
		}
		NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'clip_settings_saved' );
		return Settings::get( $newsroom );
	}

	/**
	 * Everything the window of a clip shows.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		$found = self::clip( $actor, $request, Capabilities::VIEW );
		return is_wp_error( $found ) ? $found : $found[0]->state( $found[1], $found[2] );
	}

	/**
	 * Writes the text.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function write( Actor $actor, \WP_REST_Request $request ) {
		$found = self::clip( $actor, $request, Capabilities::MANAGE_MEDIA );
		return is_wp_error( $found ) ? $found : $found[0]->write( $actor, $found[1], $found[2], self::input( $request ) );
	}

	/**
	 * Takes over a changed text or choice.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function change( Actor $actor, \WP_REST_Request $request ) {
		$found = self::clip( $actor, $request, Capabilities::MANAGE_MEDIA );
		return is_wp_error( $found ) ? $found : $found[0]->change( $actor, $found[1], $found[2], self::input( $request ) );
	}

	/**
	 * Orders the offered clip.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function order( Actor $actor, \WP_REST_Request $request ) {
		$found = self::clip( $actor, $request, Capabilities::MANAGE_MEDIA );
		return is_wp_error( $found ) ? $found : $found[0]->order( $actor, $found[1], $found[2], self::input( $request ) );
	}

	/**
	 * The finished video, with ranges.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function video( Actor $actor, \WP_REST_Request $request ) {
		return self::stream( $actor, $request, Files::VIDEO, 'video/mp4' );
	}

	/**
	 * Its subtitles.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function subtitles( Actor $actor, \WP_REST_Request $request ) {
		return self::stream( $actor, $request, Files::SUBTITLES, 'text/vtt; charset=utf-8' );
	}

	/**
	 * A file of the finished clip.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @param string           $file    File.
	 * @param string           $mime    Type.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function stream( Actor $actor, \WP_REST_Request $request, string $file, string $mime ) {
		$found = self::clip( $actor, $request, Capabilities::VIEW );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$path = Actions::file( $found[1], $found[2], $file );
		return '' === $path ? self::missing() : Stream::answer( $path, $mime, (string) $request->get_header( 'range' ) );
	}

	/**
	 * The newsroom of the address, if the actor holds the right there.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @param string           $cap     Capability.
	 * @return int|\WP_Error
	 */
	private static function newsroom( Actor $actor, \WP_REST_Request $request, string $cap ) {
		$id = self::id( $request, 'newsroom' );
		if ( ! Repository::find( $id ) ) {
			return self::missing();
		}
		$denied = NewsroomGuard::deny( $actor, $cap, $id );
		return $denied ? $denied : $id;
	}

	/**
	 * The newsroom and story of the address. On the newsdesk the section rights hold as for the
	 * story itself.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @param string           $cap     Capability.
	 * @return array{0:Actions,1:int,2:int}|\WP_Error
	 */
	private static function clip( Actor $actor, \WP_REST_Request $request, string $cap ) {
		$newsroom = self::newsroom( $actor, $request, $cap );
		if ( is_wp_error( $newsroom ) ) {
			return $newsroom;
		}
		$event = self::id( $request );
		if ( ! self::newsdesk_error() && Store::event( $event ) ) {
			$story = Desk::event( $actor, Capabilities::VIEW, $event );
			if ( is_wp_error( $story ) ) {
				return $story;
			}
		}
		$actions = Actions::create();
		return $actions ? array( $actions, $newsroom, $event ) : new \WP_Error( self::UNAVAILABLE, __( 'No news stories are available on this site.', 'autonewshost' ) );
	}
}
