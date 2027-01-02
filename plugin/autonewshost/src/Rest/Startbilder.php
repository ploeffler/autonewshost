<?php
/**
 * REST routes for the start pictures of a show.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Approval\Episode;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Startbild\Actions;
use Autonewshost\Startbild\Batch;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Production;
use Autonewshost\Startbild\Shelf;

defined( 'ABSPATH' ) || exit;

/**
 * For those who manage the show. Every change answers with the whole list.
 */
final class Startbilder extends Controller {

	private const IMAGES = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
	);

	/**
	 * Routes. The id is that of a show, in /folgen that of an episode.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$show    = '/startbilder/(?P<id>\d+)';
		$episode = '/startbilder/folgen/(?P<id>\d+)';
		// A picture of one person is "12-desk-landscape", one of two or more "12+34+56-total-landscape".
		$one = $show . '/bilder/(?P<cell>\d+(?:\+\d+)*-[a-z]+-(?:landscape|portrait))';
		return array(
			array( 'GET', '/startbilder', Capabilities::MANAGE_SHOWS, 'about' ),
			array( 'GET', $show, Capabilities::MANAGE_SHOWS, 'index' ),
			array( 'POST', $show, Capabilities::MANAGE_SHOWS, 'save' ),
			array( 'POST', $show . '/preis', Capabilities::MANAGE_SHOWS, 'price' ),
			array( 'POST', $show . '/bilder', Capabilities::MANAGE_SHOWS, 'order' ),
			array( 'POST', $one, Capabilities::MANAGE_SHOWS, 'change' ),
			array( 'POST', $one . '/vorschau', Capabilities::MANAGE_SHOWS, 'preview' ),
			array( 'POST', $one . '/datei', Capabilities::MANAGE_SHOWS, 'upload' ),
			array( 'POST', $one . '/wahl', Capabilities::MANAGE_SHOWS, 'choose' ),
			array( 'GET', $show . '/vorhanden', Capabilities::MANAGE_SHOWS, 'available' ),
			array( 'GET', $show . '/schaetzung', Capabilities::MANAGE_SHOWS, 'estimate' ),
			array( 'POST', '/startbilder/folgen/(?P<id>\d+)', Capabilities::APPROVE_EPISODES, 'portrait' ),
			array( 'GET', $episode, Capabilities::APPROVE_EPISODES, 'episode' ),
			array( 'POST', $episode . '/bilder/(?P<cell>\d+(?:\+\d+)*-[a-z]+-(?:landscape|portrait))', Capabilities::APPROVE_EPISODES, 'own' ),
			array( 'POST', $episode . '/nochmal', Capabilities::APPROVE_EPISODES, 'again' ),
		);
	}

	/**
	 * Whether start pictures are suggested for a new show.
	 *
	 * @return array{suggested:bool}
	 */
	public static function about(): array {
		return array( 'suggested' => Actions::suggested() );
	}

	/**
	 * All start pictures of a show.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function index( Actor $actor, \WP_REST_Request $request ) {
		return self::with( $actor, $request, static fn(): bool => true );
	}

	/**
	 * Settings: `on`, `landscape`, `portrait`, `limit` (US dollars per month), `pose`, `own`, `nodesk`, `room`,
	 * `place` (scene, left, center or right, see Startbild\Places).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function save( Actor $actor, \WP_REST_Request $request ) {
		return self::with( $actor, $request, static fn( array $show ) => Actions::save( $actor, $show, self::input( $request ) ) );
	}

	/**
	 * Price of pictures: `cells` (names), and `fix` to correct one.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function price( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		return is_wp_error( $show ) ? $show : Actions::price( $show, self::input( $request ) );
	}

	/**
	 * Orders pictures: `orders` (number by name), `usd` (the price that was shown), `fix`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function order( Actor $actor, \WP_REST_Request $request ) {
		return self::with( $actor, $request, static fn( array $show ) => Actions::order( $actor, $show, self::input( $request ) ) );
	}

	/**
	 * Changes one picture: `text`, `pose`, `own`, `nodesk`, `room`, `place`, or `action` take or drop with
	 * `image`, or again.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function change( Actor $actor, \WP_REST_Request $request ) {
		$input = self::input( $request );
		return self::with(
			$actor,
			$request,
			static function ( array $show, string $cell ) use ( $actor, $input ) {
				$action = NewsroomGuard::text( $input['action'] ?? '' );
				if ( 'take' === $action || 'drop' === $action ) {
					return Actions::decide( $actor, $show, $cell, absint( NewsroomGuard::text( $input['image'] ?? 0 ) ), 'take' === $action );
				}
				if ( 'again' === $action ) {
					return Actions::again( (int) $show['id'], $cell );
				}
				return Actions::write( $actor, $show, $cell, $input );
			}
		);
	}

	/**
	 * What becomes of a `text` and a choice of pose, room and place. Nothing is stored.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function preview( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$cell = self::cell( $request );
		return in_array( $cell, Needs::of( $show ), true ) ? Actions::preview( $show, $cell, self::input( $request ) ) : self::missing();
	}

	/**
	 * Adds an own picture, form field "file", with the confirmation in "confirmed".
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function upload( Actor $actor, \WP_REST_Request $request ) {
		return self::with(
			$actor,
			$request,
			static function ( array $show, string $cell ) use ( $actor, $request ) {
				if ( ! rest_sanitize_boolean( NewsroomGuard::text( self::input( $request )['confirmed'] ?? '' ) ) ) {
					return NewsroomGuard::invalid( array( __( 'Confirm that you may use this picture.', 'autonewshost' ) ) );
				}
				$file = self::picture_file( $request );
				return is_wp_error( $file ) ? $file : Actions::upload( $actor, $show, $cell, $file );
			}
		);
	}

	/**
	 * Takes a picture that is there already: `source` (startbilder, studio, mediathek or fal), `id` of
	 * the attachment or for fal `picture` and `cursor`, and `confirmed`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function choose( Actor $actor, \WP_REST_Request $request ) {
		$input = self::input( $request );
		return self::with( $actor, $request, static fn( array $show, string $cell ) => Actions::choose( $actor, $show, $cell, $input ) );
	}

	/**
	 * What a source of pictures offers for one picture of the show. Query: `cell`, `source`, `search`.
	 * Nothing is stored and nothing is ordered.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function available( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$cell = self::filter( $request, 'cell' );
		if ( ! in_array( $cell, Needs::of( $show ), true ) ) {
			return self::missing();
		}
		$parts = Needs::parts( $cell );
		return Shelf::data(
			$actor,
			(int) $show['studio_id'],
			$parts['person'],
			(int) $show['newsroom_id'],
			self::filter( $request, 'source' ),
			self::filter( $request, 'search' ),
			$parts['format'],
			$parts['partner']
		);
	}

	/**
	 * Makes an episode that waits for start pictures with the portraits.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{done:bool}|\WP_Error
	 */
	public static function portrait( Actor $actor, \WP_REST_Request $request ) {
		$episode = Episode::load( self::id( $request ) );
		if ( ! $episode ) {
			return self::missing();
		}
		$show = self::show_for( $actor, $episode->show_id, Capabilities::APPROVE_EPISODES );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		if ( ! Production::use_portrait( $episode->id ) ) {
			return NewsroomGuard::invalid( array( __( 'This episode does not wait for start pictures any more.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'episode', $episode->id, 'start_pictures_skipped' );
		return array( 'done' => true );
	}

	/**
	 * What the own pictures of one episode would cost, before the switch is set and before the script
	 * is known. Nothing is ordered (issue #561).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function estimate( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		return is_wp_error( $show ) ? $show : Actions::estimate( $show );
	}

	/**
	 * The own pictures of one episode: outfit, pictures, what they cost and why it keeps the fixed
	 * ones (issue #561, points 4, 5 and 6).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function episode( Actor $actor, \WP_REST_Request $request ) {
		$episode = Episode::load( self::id( $request ) );
		if ( ! $episode ) {
			return self::missing();
		}
		$show = self::show_for( $actor, $episode->show_id, Capabilities::APPROVE_EPISODES );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		return Batch::describe( (int) $episode->id, $show );
	}

	/**
	 * Takes one own picture of an episode or refuses it: `action` take or drop, `image`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function own( Actor $actor, \WP_REST_Request $request ) {
		$episode = Episode::load( self::id( $request ) );
		if ( ! $episode ) {
			return self::missing();
		}
		$show = self::show_for( $actor, $episode->show_id, Capabilities::APPROVE_EPISODES );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$cell = self::cell( $request );
		if ( ! in_array( $cell, Needs::of( $show ), true ) ) {
			return self::missing();
		}
		$input  = self::input( $request );
		$action = NewsroomGuard::text( $input['action'] ?? '' );
		if ( ! in_array( $action, array( 'take', 'drop' ), true ) ) {
			return NewsroomGuard::invalid( array( __( 'Say whether the picture is taken or not.', 'autonewshost' ) ) );
		}
		$done = Batch::decide( $actor, (int) $episode->id, $show, $cell, absint( NewsroomGuard::text( $input['image'] ?? 0 ) ), 'take' === $action );
		return is_wp_error( $done ) ? $done : Batch::describe( (int) $episode->id, $show );
	}

	/**
	 * Lets an episode try again after it fell back to the fixed pictures. What was paid stays paid.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function again( Actor $actor, \WP_REST_Request $request ) {
		$episode = Episode::load( self::id( $request ) );
		if ( ! $episode ) {
			return self::missing();
		}
		$show = self::show_for( $actor, $episode->show_id, Capabilities::APPROVE_EPISODES );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$done = Batch::again( $actor, (int) $episode->id, $show );
		return is_wp_error( $done ) ? $done : Batch::describe( (int) $episode->id, $show );
	}

	/**
	 * Does something with a show and answers with its list.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @param \Closure         $change  Gets the show and the name of a picture from the path; returns an error if it fails.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function with( Actor $actor, \WP_REST_Request $request, \Closure $change ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$cell = self::cell( $request );
		if ( '' !== $cell && ! in_array( $cell, Needs::of( $show ), true ) ) {
			return self::missing();
		}
		$done = $change( $show, $cell );
		return is_wp_error( $done ) ? $done : Actions::data( $actor, $show );
	}

	/**
	 * Name of a picture from the path, empty if the path has none.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private static function cell( \WP_REST_Request $request ): string {
		return (string) ( $request->get_url_params()['cell'] ?? '' );
	}

	/**
	 * The uploaded picture, checked by its content.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array{name:string,tmp_name:string}|\WP_Error
	 */
	private static function picture_file( \WP_REST_Request $request ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = $request->get_file_params()['file'] ?? null;
		if ( ! is_array( $file ) || ! is_string( $file['tmp_name'] ?? null ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			return NewsroomGuard::invalid( array( __( 'The picture did not arrive. It may be too large.', 'autonewshost' ) ) );
		}
		$name = sanitize_file_name( NewsroomGuard::text( $file['name'] ?? '' ) );
		$type = wp_check_filetype_and_ext( $file['tmp_name'], $name, self::IMAGES );
		if ( ! $type['type'] || ! wp_getimagesize( $file['tmp_name'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose a picture in the format JPEG, PNG or WebP.', 'autonewshost' ) ) );
		}
		return array(
			'name'     => $type['proper_filename'] ? $type['proper_filename'] : $name,
			'tmp_name' => $file['tmp_name'],
		);
	}
}
