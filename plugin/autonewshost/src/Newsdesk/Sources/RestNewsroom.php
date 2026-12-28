<?php
/**
 * Newsroom of a source in the REST interface of WordPress (/wp/v2/anh_source).
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Sources;

use Autonewshost\Newsroom\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * Field "newsroom": needed for a new source as soon as there are several newsrooms. A taken
 * address is refused before anything is written.
 */
final class RestNewsroom {

	public const FIELD = 'newsroom';

	/**
	 * Hooks the field and the checks. WordPress has checked the right to edit sources before.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_field' ) );
		add_filter( 'rest_pre_insert_' . SourcePostType::NAME, array( self::class, 'check' ), 10, 2 );
		// Runs before WordPress stores the meta fields.
		add_action( 'rest_insert_' . SourcePostType::NAME, array( self::class, 'store' ), 10, 2 );
	}

	/**
	 * Describes the field.
	 */
	public static function register_field(): void {
		register_rest_field(
			SourcePostType::NAME,
			self::FIELD,
			array(
				'get_callback' => static fn( array $source ): int => Feeds::newsroom_of( (int) $source['id'] ),
				'schema'       => array(
					'description' => __( 'Newsroom of the source.', 'autonewshost' ),
					'type'        => 'integer',
					'minimum'     => 1,
				),
			)
		);
	}

	/**
	 * Refuses a request without a usable newsroom or with an address another source has.
	 *
	 * @param \stdClass|\WP_Error $prepared Post to write.
	 * @param \WP_REST_Request    $request  Request.
	 * @return \stdClass|\WP_Error
	 */
	public static function check( $prepared, $request ) {
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}
		$id      = (int) ( $prepared->ID ?? 0 );
		$current = $id ? Feeds::newsroom_of( $id ) : 0;
		$chosen  = (int) $request[ self::FIELD ];
		$error   = null;
		if ( ! $current ) {
			$newsroom = Assignment::for_new( Actor::current(), $chosen );
			$error    = is_wp_error( $newsroom ) ? $newsroom : null;
		} elseif ( $chosen && $chosen !== $current && ( ! Assignment::may( Actor::current(), $current ) || ! Assignment::may( Actor::current(), $chosen ) || ! Feeds::pick( $chosen ) ) ) {
			$error = new \WP_Error( 'anh_forbidden', __( 'You do not manage this newsroom.', 'autonewshost' ) );
		}
		$url = $request['meta'][ Feeds::URL_META ] ?? '';
		if ( ! $error && is_string( $url ) ) {
			$error = Feeds::taken( $url, $id );
		}
		if ( ! $error ) {
			return $prepared;
		}
		$status = array(
			'anh_forbidden'  => 403,
			Feeds::DUPLICATE => 409,
		)[ $error->get_error_code() ] ?? 400;
		return new \WP_Error( $error->get_error_code(), $error->get_error_message(), array( 'status' => $status ) );
	}

	/**
	 * Puts the source into its newsroom.
	 *
	 * @param \WP_Post         $post    Source.
	 * @param \WP_REST_Request $request Request.
	 */
	public static function store( $post, $request ): void {
		$chosen = (int) $request[ self::FIELD ];
		if ( ! Feeds::newsroom_of( $post->ID ) ) {
			Feeds::save( $post->ID, Feeds::pick( $chosen ), (string) get_post_meta( $post->ID, Feeds::URL_META, true ) );
		} elseif ( $chosen ) {
			Assignment::move( Actor::current(), array( $post->ID ), $chosen );
		}
	}
}
