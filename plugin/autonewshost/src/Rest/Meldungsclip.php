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
use Autonewshost\Clip\Outlets;
use Autonewshost\Clip\Release;
use Autonewshost\Clip\Settings;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Publish\Desk;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Video\Stream;

defined( 'ABSPATH' ) || exit;

/**
 * Looking needs the right to see the newsroom, making a clip the right to manage media, the
 * choices of the newsroom the right to manage newsrooms, publishing and taking back the right to
 * approve episodes. Visitors only get the video and subtitles of a released, current clip.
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
			array( 'POST', $clip . '/freigeben', Capabilities::APPROVE_EPISODES, 'release' ),
			array( 'POST', $clip . '/zuruecknehmen', Capabilities::APPROVE_EPISODES, 'withdraw' ),
		);
	}

	/**
	 * Registers also the routes for visitors.
	 */
	public static function register_routes(): void {
		parent::register_routes();
		foreach ( array(
			'video'      => array( Files::VIDEO, 'video/mp4' ),
			'untertitel' => array( Files::SUBTITLES, 'text/vtt; charset=utf-8' ),
		) as $end => list( $file, $mime ) ) {
			register_rest_route(
				self::BASE,
				'/meldungsclip/(?P<newsroom>\d+)/(?P<id>\d+)/' . $end,
				array(
					'methods'             => 'GET',
					'permission_callback' => '__return_true', // Release::public_file() decides.
					'callback'            => static fn( \WP_REST_Request $request ) => self::open( $request, $file, $mime ),
				)
			);
		}
	}

	/**
	 * A file of a released clip, for anybody.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $file    File.
	 * @param string           $mime    Type.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function open( \WP_REST_Request $request, string $file, string $mime ) {
		$path = Release::public_file( self::id( $request, 'newsroom' ), self::id( $request ), $file );
		if ( '' === $path ) {
			return new \WP_Error( self::MISSING, __( 'Not found.', 'autonewshost' ), array( 'status' => 404 ) );
		}
		$response = Stream::answer( $path, $mime, (string) $request->get_header( 'range' ) );
		// A correction has to reach everybody at once.
		$response->header( 'Cache-Control', 'no-cache, private' );
		return $response;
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
		return is_wp_error( $found ) ? $found : self::window( $actor, $found, $found[0]->state( $found[1], $found[2] ) );
	}

	/**
	 * Releases the video the person has seen: `video`, its id, and `channels` to send it to.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function release( Actor $actor, \WP_REST_Request $request ) {
		$found = self::publishing( $actor, $request );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$input = self::input( $request );
		$done  = Release::release( $actor, $found[1], $found[2], sanitize_key( NewsroomGuard::text( $input['video'] ?? '' ) ), (array) ( $input['channels'] ?? array() ) );
		return is_wp_error( $done ) ? $done : self::window( $actor, $found, $found[0]->state( $found[1], $found[2] ) );
	}

	/**
	 * Takes the clip out of the post and off the channels.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function withdraw( Actor $actor, \WP_REST_Request $request ) {
		$found = self::publishing( $actor, $request );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$done = Release::withdraw( $actor, $found[1], $found[2] );
		return is_wp_error( $done ) ? $done : self::window( $actor, $found, $found[0]->state( $found[1], $found[2] ) );
	}

	/**
	 * Newsroom and story for publishing; on the newsdesk the right to publish in its section
	 * holds as for the post.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{0:Actions,1:int,2:int}|\WP_Error
	 */
	private static function publishing( Actor $actor, \WP_REST_Request $request ) {
		$found = self::clip( $actor, $request, Capabilities::APPROVE_EPISODES );
		if ( is_wp_error( $found ) || self::newsdesk_error() || ! Store::event( $found[2] ) ) {
			return $found;
		}
		return Desk::section_allows( $actor, 'publish', Desk::path( Store::event( $found[2] ) ) )
			? $found : new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You may not publish in this section.', 'autonewshost' ) );
	}

	/**
	 * The state of the window with what this person may do.
	 *
	 * @param Actor                          $actor Who asks.
	 * @param array{0:Actions,1:int,2:int}   $found Newsroom and story.
	 * @param array<string,mixed>|\WP_Error $state Result of Actions::state().
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function window( Actor $actor, array $found, $state ) {
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		$approve = Matrix::allowed( $actor, Capabilities::APPROVE_EPISODES, $found[1] );
		return $state + array(
			'can'      => array(
				'make'     => Matrix::allowed( $actor, Capabilities::MANAGE_MEDIA, $found[1] ),
				'release'  => $approve,
				'settings' => Matrix::allowed( $actor, Capabilities::MANAGE_NEWSROOMS, $found[1] ),
			),
			'post'     => (bool) Release::post_of( $found[2] ),
			'channels' => $approve ? Outlets::available( $found[1] ) : array(),
			'settings' => Settings::get( $found[1] ),
		);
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
		return is_wp_error( $found ) ? $found : self::window( $actor, $found, $found[0]->write( $actor, $found[1], $found[2], self::input( $request ) ) );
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
		return is_wp_error( $found ) ? $found : self::window( $actor, $found, $found[0]->change( $actor, $found[1], $found[2], self::input( $request ) ) );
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
		return is_wp_error( $found ) ? $found : self::window( $actor, $found, $found[0]->order( $actor, $found[1], $found[2], self::input( $request ) ) );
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
