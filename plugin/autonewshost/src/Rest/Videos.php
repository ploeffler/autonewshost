<?php
/**
 * REST routes for the own videos of a newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Data\Log;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Video\Actions;
use Autonewshost\Video\Folder;
use Autonewshost\Video\Library;
use Autonewshost\Video\Limits;
use Autonewshost\Video\Stream;

defined( 'ABSPATH' ) || exit;

/**
 * Everybody in the newsroom may see the videos. Every change answers with the whole video.
 * There is no address of a file that works without login.
 */
final class Videos extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$one = '/videos/(?P<id>\d+)';
		return array(
			array( 'GET', '/videos', Capabilities::VIEW, 'index' ),
			array( 'POST', '/videos', Capabilities::MANAGE_STUDIO, 'add' ),
			array( 'GET', $one, Capabilities::VIEW, 'show' ),
			array( 'POST', $one, Capabilities::MANAGE_STUDIO, 'change' ),
			array( 'DELETE', $one, Capabilities::MANAGE_STUDIO, 'delete' ),
			array( 'POST', $one . '/fassungen', Capabilities::MANAGE_STUDIO, 'add_version' ),
			array( 'POST', $one . '/freigabe', Capabilities::APPROVE_EPISODES, 'decide' ),
			array( 'GET', $one . '/fassungen/(?P<version>\d+)/datei', Capabilities::VIEW, 'file' ),
			array( 'GET', $one . '/fassungen/(?P<version>\d+)/untertitel', Capabilities::VIEW, 'subtitles' ),
		);
	}

	/**
	 * Videos of the query argument `newsroom`, with the limits for an upload.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function index( Actor $actor, \WP_REST_Request $request ) {
		$newsroom = absint( self::filter( $request, 'newsroom' ) );
		if ( ! Matrix::allowed( $actor, Capabilities::VIEW, $newsroom ) ) {
			return self::forbidden();
		}
		return array(
			'videos' => array_map(
				static function ( array $video ): array {
					$entry = $video['versions'][ $video['current'] ];
					return array(
						'id'       => $video['id'],
						'title'    => $video['title'],
						'state'    => $entry['state'],
						'version'  => $video['current'],
						'source'   => $entry['source'],
						'seconds'  => $entry['seconds'],
						'width'    => $entry['width'],
						'height'   => $entry['height'],
						'bytes'    => $entry['bytes'],
						'uploaded' => self::person( $entry['uploaded'] ),
					);
				},
				Library::of_newsroom( $newsroom )
			),
			'limits' => self::limits(),
			'upload' => rest_url( self::BASE . '/videos' ),
			'can'    => self::can( $actor, $newsroom, array( 'edit' => Capabilities::MANAGE_STUDIO ) ),
		);
	}

	/**
	 * Uploads a video: form fields `newsroom`, `title`, `description`, `source`, `rights`,
	 * `language`, files `file` and, if wanted, `subtitles`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function add( Actor $actor, \WP_REST_Request $request ) {
		$input = self::input( $request );
		$files = $request->get_file_params();
		if ( ! $input && ! $files ) {
			// PHP drops everything if a request is larger than post_max_size.
			return Actions::lost();
		}
		return self::done( $actor, Actions::add( $actor, absint( is_scalar( $input['newsroom'] ?? null ) ? $input['newsroom'] : 0 ), $input, $files ) );
	}

	/**
	 * One video.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		return self::done( $actor, self::id( $request ) );
	}

	/**
	 * Changes texts and subtitles; fields as in add(), and `subtitles` "none" removes them.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function change( Actor $actor, \WP_REST_Request $request ) {
		return self::done( $actor, Actions::change( $actor, self::id( $request ), self::input( $request ), $request->get_file_params() ) );
	}

	/**
	 * Uploads a new version: files as in add(), and `source`, `rights`, `language`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function add_version( Actor $actor, \WP_REST_Request $request ) {
		return self::done( $actor, Actions::add_version( $actor, self::id( $request ), self::input( $request ), $request->get_file_params() ) );
	}

	/**
	 * Approves or rejects the current version: `decision`, `seal`, `note`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function decide( Actor $actor, \WP_REST_Request $request ) {
		return self::done( $actor, Actions::decide( $actor, self::id( $request ), self::input( $request ) ) );
	}

	/**
	 * Deletes a video that is not used.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{deleted:bool}|\WP_Error
	 */
	public static function delete( Actor $actor, \WP_REST_Request $request ) {
		$done = Actions::delete( $actor, self::id( $request ) );
		return is_wp_error( $done ) ? $done : array( 'deleted' => true );
	}

	/**
	 * The video itself, for the preview. Understands the header Range.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function file( Actor $actor, \WP_REST_Request $request ) {
		$entry = self::version( $actor, $request );
		$path  = is_wp_error( $entry ) ? '' : Folder::path( $entry['file'] );
		return '' === $path ? ( is_wp_error( $entry ) ? $entry : self::missing() ) : Stream::answer( $path, $entry['mime'], (string) $request->get_header( 'range' ) );
	}

	/**
	 * The subtitles as WebVTT, for the preview.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function subtitles( Actor $actor, \WP_REST_Request $request ) {
		$entry = self::version( $actor, $request );
		$path  = is_wp_error( $entry ) || ! $entry['subtitles'] ? '' : Folder::path( $entry['subtitles']['file'] );
		return '' === $path ? ( is_wp_error( $entry ) ? $entry : self::missing() ) : Stream::answer( $path, 'text/vtt; charset=utf-8', '' );
	}

	/**
	 * The version in the path.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function version( Actor $actor, \WP_REST_Request $request ) {
		$video = Actions::video_for( $actor, self::id( $request ), Capabilities::VIEW );
		return is_wp_error( $video ) ? $video : ( $video['versions'][ self::id( $request, 'version' ) ] ?? self::missing() );
	}

	/**
	 * The video after a change, or the error.
	 *
	 * @param Actor         $actor  Who asks.
	 * @param int|\WP_Error $result Video.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function done( Actor $actor, $result ) {
		$video = is_wp_error( $result ) ? $result : Actions::video_for( $actor, $result, Capabilities::VIEW );
		return is_wp_error( $video ) ? $video : self::data( $actor, $video );
	}

	/**
	 * Everything about a video, versions newest first.
	 *
	 * @param Actor               $actor Who asks.
	 * @param array<string,mixed> $video Video.
	 * @return array<string,mixed>
	 */
	private static function data( Actor $actor, array $video ): array {
		$versions = $video['versions'];
		krsort( $versions );
		$newsroom = $video['newsroom_id'];
		return array(
			'id'          => $video['id'],
			'newsroom_id' => $newsroom,
			'title'       => $video['title'],
			'description' => $video['description'],
			'version'     => $video['current'],
			'versions'    => array_values( array_map( static fn( array $entry ): array => self::entry( $video['id'], $entry ), $versions ) ),
			'uses'        => Library::uses( $video['id'] ),
			'limits'      => self::limits(),
			'upload'      => rest_url( self::BASE . '/videos/' . $video['id'] ),
			'log'         => Matrix::allowed( $actor, Capabilities::VIEW_LOG, $newsroom ) ? array_map(
				static fn( array $row ): array => self::person(
					array(
						'type' => (string) $row['actor_type'],
						'id'   => (int) $row['actor_id'],
						'at'   => (int) $row['created_at'],
					)
				) + array(
					'action'   => (string) $row['action'],
					'version'  => (int) ( $row['details']['version'] ?? 0 ),
					'fields'   => (array) ( $row['details']['fields'] ?? array() ),
					'reopened' => ! empty( $row['details']['reopened'] ),
				),
				Log::of( 'video', $video['id'] )
			) : null,
			'can'         => self::can(
				$actor,
				$newsroom,
				array(
					'edit'    => Capabilities::MANAGE_STUDIO,
					'approve' => Capabilities::APPROVE_EPISODES,
				)
			),
		);
	}

	/**
	 * Limits for an upload.
	 *
	 * @return array{bytes:int,seconds:int,excerpt:int}
	 */
	private static function limits(): array {
		return array(
			'bytes'   => Limits::upload_bytes(),
			'seconds' => Limits::seconds(),
			'excerpt' => Limits::excerpt(),
		);
	}

	/**
	 * One version. The names of the stored files stay on the server.
	 *
	 * @param int                 $id    Video.
	 * @param array<string,mixed> $entry Version.
	 * @return array<string,mixed>
	 */
	private static function entry( int $id, array $entry ): array {
		$url = static fn( string $what ): string => add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), rest_url( self::BASE . "/videos/$id/fassungen/{$entry['version']}/$what" ) );
		return array_intersect_key( $entry, array_flip( array( 'version', 'state', 'name', 'type', 'mime', 'bytes', 'seconds', 'width', 'height', 'rate', 'picture', 'sound', 'checks', 'source', 'rights' ) ) ) + array(
			'seal'      => Library::seal( $entry ),
			'present'   => '' !== Folder::path( $entry['file'] ),
			'url'       => $url( 'datei' ),
			'subtitles' => $entry['subtitles'] ? array(
				'language' => $entry['subtitles']['language'],
				'url'      => $url( 'untertitel' ),
			) : null,
			'uploaded'  => self::person( $entry['uploaded'] ),
			'decided'   => $entry['decided'] ? self::person( $entry['decided'] ) + array( 'note' => $entry['decided']['note'] ) : null,
		);
	}

	/**
	 * Name and time of an action.
	 *
	 * @param array{type:string,id:int,at:int} $stamp Who and when.
	 * @return array{person:string,at:int}
	 */
	private static function person( array $stamp ): array {
		if ( Log::REAL === $stamp['type'] ) {
			$user = get_userdata( $stamp['id'] );
			$name = $user ? $user->display_name : '';
		} else {
			$name = (string) Repository::member( $stamp['id'] )?->name;
		}
		return array(
			'person' => $name,
			'at'     => $stamp['at'],
		);
	}
}
