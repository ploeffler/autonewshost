<?php
/**
 * Public, read-only route of the page "Shows".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

defined( 'ABSPATH' ) || exit;

/**
 * Answers with the HTML the page itself shows, so it cannot tell more than the page.
 */
final class Api {

	public const BASE = 'autonewshost/v1';
	public const PATH = '/public/sendungen';

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$locale = array(
			'type'    => 'string',
			'default' => '',
			'pattern' => '^[A-Za-z_0-9]{0,20}$',
		);
		$id     = array(
			'type'    => 'integer',
			'default' => 0,
			'minimum' => 0,
		);
		register_rest_route(
			self::BASE,
			self::PATH,
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'index' ),
				'args'                => array(
					'newsroom' => $id,
					'show'     => $id,
					'limit'    => array(
						'type'    => 'integer',
						'default' => 10,
						'minimum' => 1,
						'maximum' => Playlist::MAX,
					),
					'reels'    => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'lang'     => array(
						'type'    => 'string',
						'default' => '',
						'pattern' => '^[a-z0-9_-]{0,12}$',
					),
					'locale'   => $locale,
				),
			)
		);
		register_rest_route(
			self::BASE,
			self::PATH . '/(?P<key>[er][0-9-]+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'item' ),
				'args'                => array(
					'uid'    => array(
						'type'    => 'string',
						'default' => 'anh-broadcasts',
						'pattern' => '^[a-z0-9-]{1,40}$',
					),
					'locale' => $locale,
				),
			)
		);
	}

	/**
	 * Playlist and news.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function index( \WP_REST_Request $request ): \WP_REST_Response {
		$settings = Playlist::settings( $request->get_params() );
		if ( '' !== $settings['lang'] ) {
			do_action( 'wpml_switch_language', $settings['lang'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- hook of WPML.
		}
		return self::answer(
			$request,
			static function () use ( $settings ): array {
				$entries = Playlist::entries( $settings );
				return array(
					'keys' => array_column( $entries, 'key' ),
				) + Broadcasts::parts( $entries );
			}
		);
	}

	/**
	 * Title and player of one entry.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function item( \WP_REST_Request $request ) {
		$entry = Playlist::find( (string) $request['key'] );
		if ( ! $entry ) {
			return new \WP_Error( 'anh_not_found', __( 'This episode is currently not available.', 'autonewshost' ), array( 'status' => 404 ) );
		}
		return self::answer(
			$request,
			static fn(): array => array(
				'key'   => $entry['key'],
				'title' => $entry['title'],
				'html'  => Broadcasts::stage( $entry, (string) $request['uid'] ),
			)
		);
	}

	/**
	 * Builds an answer in the language of the page. It may be cached for a moment.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param callable         $build   Returns the data.
	 */
	private static function answer( \WP_REST_Request $request, callable $build ): \WP_REST_Response {
		$locale   = (string) $request['locale'];
		$switched = '' !== $locale && determine_locale() !== $locale && switch_to_locale( $locale );
		$response = new \WP_REST_Response( $build() );
		if ( $switched ) {
			restore_previous_locale();
		}
		$response->header( 'Cache-Control', is_user_logged_in() ? 'private, no-store' : 'public, max-age=' . Playlist::TTL );
		return $response;
	}
}
